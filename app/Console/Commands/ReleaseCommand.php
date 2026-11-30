<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

class ReleaseCommand extends Command
{
    protected $signature = 'release
        {--skip-build : Use the existing public/build instead of running "npm run build"}
        {--without-vendor : Leave vendor/ out (smaller upload when no Composer package changed)}
        {--output= : Path of the zip to create (default: releases/<name>.zip)}';

    protected $description = 'Package a production-ready zip for uploading to shared hosting';

    /**
     * Project paths that the live application needs. Everything else
     * (.env, .git, node_modules, tests, docs, database backups/imports, ...)
     * is left out because it is not listed here.
     */
    public const INCLUDE = [
        'app',
        'bootstrap',
        'config',
        'database/content',
        'database/factories',
        'database/migrations',
        'database/seeders',
        'public',
        'resources/views',
        'routes',
        'storage',
        'artisan',
        'composer.json',
        'composer.lock',
    ];

    /**
     * Paths inside INCLUDE that are skipped whatever their type. Matched by path because
     * a symlink whose target PHP cannot resolve looks like a plain (unreadable) file.
     */
    public const SKIP_PATHS = [
        '#^public/(storage|public)$#',           // storage symlinks; the server keeps its own
    ];

    /** Files inside INCLUDE that are never packaged. */
    public const SKIP_FILES = [
        '#^bootstrap/cache/(?!\.gitignore$)#',   // local manifests reference dev-only packages
        '#^storage/(?!(.+/)?\.gitignore$)#',     // keep only the folder skeleton: no uploads, logs, sessions
        '#^public/hot$#',                        // Vite dev-server marker would break asset URLs
        '#(^|/)(\.DS_Store|Thumbs\.db)$#i',
        '#\.(log|bak|tmp)$#i',
    ];

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->components->error('The PHP zip extension is required.');

            return self::FAILURE;
        }

        $root = base_path();
        $commit = $this->git('rev-parse --short HEAD') ?: 'nogit';
        $output = $this->option('output')
            ?: $root.'/releases/'.basename($root).'-'.now()->format('Ymd-His').'-'.$commit.'.zip';

        if (filled($this->git('status --porcelain --untracked-files=no'))) {
            $this->components->warn('You have uncommitted changes. They WILL be included in this release.');
        }

        if (! $this->option('skip-build')) {
            $this->components->task('Building front-end assets (npm run build)', fn () => $this->runOrFail('npm run build', $root, 600));
        }

        if (! File::exists($root.'/public/build/manifest.json')) {
            $this->components->error('public/build/manifest.json is missing. Run "npm run build" first.');

            return self::FAILURE;
        }

        $staging = sys_get_temp_dir().DIRECTORY_SEPARATOR.'release-'.Str::random(10);
        $vendor = null;
        $count = 0;

        try {
            if (! $this->option('without-vendor')) {
                $this->components->task('Preparing production vendor (dev packages removed)', fn () => $this->buildVendor($root, $staging));
                $vendor = $staging.'/vendor';
            }

            $this->components->task('Creating zip', function () use ($root, $vendor, $output, &$count) {
                $count = $this->createZip($root, $vendor, $output);
            });
        } finally {
            File::deleteDirectory($staging);
        }

        // Only after the new zip succeeded, and only zips this command named itself.
        if (! $this->option('output')) {
            $removed = $this->removeOldReleases(dirname($output), basename($root), basename($output));

            if ($removed !== []) {
                $this->components->info('Removed old release zip(s): '.implode(', ', $removed));
            }
        }

        $this->newLine();
        $this->components->twoColumnDetail('Release', $output);
        $this->components->twoColumnDetail('Files', number_format($count));
        $this->components->twoColumnDetail('Size', Number::fileSize(filesize($output), 1));
        $this->components->twoColumnDetail('Vendor', $this->option('without-vendor') ? '<fg=yellow>not included</>' : 'production (--no-dev)');
        $this->newLine();

        $this->components->bulletList([
            'Not included: .env, uploads in storage/app/public, logs, tests, docs, node_modules, database backups/imports.',
            'On the server, rename the old vendor/ to vendor_old/ before extracting, so removed packages do not linger.',
            'Extract into the Laravel folder. If your domain uses public_html, copy public/ changes there as well.',
            'Then run: php artisan optimize:clear, php artisan migrate:status (migrate --force if needed), php artisan optimize',
        ]);

        return self::SUCCESS;
    }

    /**
     * Every project file that belongs in the release, as relative path => absolute path.
     *
     * @return array<string, string>
     */
    public function projectFiles(string $root): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $files = [];

        foreach (self::INCLUDE as $path) {
            $absolute = $root.'/'.$path;

            if (is_file($absolute)) {
                $files[$path] = $absolute;

                continue;
            }

            if (! is_dir($absolute)) {
                continue;
            }

            $directory = new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS);
            $filter = new RecursiveCallbackFilterIterator($directory, function (SplFileInfo $file) use ($root) {
                $relative = $this->relative($root, $file->getPathname());

                if ($file->isLink() || $this->matches(self::SKIP_PATHS, $relative)) {
                    return false;
                }

                return $file->isDir() || ! $this->matches(self::SKIP_FILES, $relative);
            });

            foreach (new RecursiveIteratorIterator($filter) as $file) {
                $files[$this->relative($root, $file->getPathname())] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * Builds a production vendor/ from the local one instead of running "composer install --no-dev",
     * which needs no network and avoids re-extracting every package (very slow on Windows).
     */
    private function buildVendor(string $root, string $staging): void
    {
        $lock = json_decode(File::get($root.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
        $installedPath = $root.'/vendor/composer/installed.json';
        $installed = json_decode(File::get($installedPath), true, flags: JSON_THROW_ON_ERROR);

        // The local vendor/ must be exactly what composer.lock describes.
        $locked = array_column(array_merge($lock['packages'], $lock['packages-dev']), 'version', 'name');
        $present = array_column($installed['packages'], 'version', 'name');
        ksort($locked);
        ksort($present);

        if ($locked !== $present) {
            throw new RuntimeException('vendor/ does not match composer.lock. Run "composer install" first.');
        }

        $devPackages = array_column($lock['packages-dev'], 'name');

        foreach (File::directories($root.'/vendor') as $vendorDir) {
            foreach (File::directories($vendorDir) as $packageDir) {
                $name = basename($vendorDir).'/'.basename($packageDir);

                if (! in_array($name, $devPackages, true)) {
                    File::copyDirectory($packageDir, $staging.'/vendor/'.$name);
                }
            }

            // Loose files such as vendor/composer/ClassLoader.php; vendor/bin only holds CLI shims.
            if (basename($vendorDir) !== 'bin') {
                foreach (File::files($vendorDir) as $file) {
                    File::ensureDirectoryExists($staging.'/vendor/'.basename($vendorDir));
                    File::copy($file->getPathname(), $staging.'/vendor/'.basename($vendorDir).'/'.$file->getFilename());
                }
            }
        }

        File::copy($root.'/vendor/autoload.php', $staging.'/vendor/autoload.php');

        // Laravel's package discovery reads installed.json, so dev packages must be gone from it too.
        $installed['packages'] = array_values(array_filter(
            $installed['packages'],
            fn (array $package) => ! in_array($package['name'], $devPackages, true),
        ));
        $installed['dev'] = false;
        $installed['dev-package-names'] = [];
        File::put($staging.'/vendor/composer/installed.json', json_encode($installed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // Same for Composer\InstalledVersions, which dump-autoload does not regenerate.
        $versions = require $root.'/vendor/composer/installed.php';
        $versions['root']['dev'] = false;
        $versions['versions'] = array_filter($versions['versions'], fn (array $package) => ! ($package['dev_requirement'] ?? false));
        // require resolved __DIR__ to this machine's path; turn it back into __DIR__ for the server.
        $localDir = substr(var_export(realpath($root.'/vendor/composer'), true), 0, -1);
        $php = str_replace($localDir, "__DIR__ . '", var_export($versions, true));

        if (str_contains($php, $localDir)) {
            throw new RuntimeException('Could not make vendor/composer/installed.php portable.');
        }

        File::put($staging.'/vendor/composer/installed.php', '<?php return '.$php.";\n");

        File::copy($root.'/composer.json', $staging.'/composer.json');
        File::copy($root.'/composer.lock', $staging.'/composer.lock');

        // Autoloaded project code lets Composer build a complete optimized classmap.
        foreach (['app', 'database/factories', 'database/seeders'] as $path) {
            File::copyDirectory($root.'/'.$path, $staging.'/'.$path);
        }

        $this->runOrFail('composer dump-autoload --no-dev --optimize --no-scripts --no-interaction', $staging, 600);

        if (File::exists($staging.'/vendor/composer/installed.php')
            && Str::contains(File::get($staging.'/vendor/composer/installed.php'), "'phpunit/phpunit'")) {
            throw new RuntimeException('Dev packages are still registered in vendor/composer/installed.php.');
        }
    }

    private function createZip(string $root, ?string $vendor, string $output): int
    {
        File::ensureDirectoryExists(dirname($output));
        File::delete($output);

        $files = $this->projectFiles($root);

        if ($vendor !== null) {
            foreach (File::allFiles($vendor, true) as $file) {
                $files['vendor/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getPathname();
            }
        }

        // ZipArchive reads files only on close(), so check up front instead of failing minutes later.
        $unreadable = array_keys(array_filter($files, fn (string $path) => ! is_readable($path) || is_dir($path)));

        if ($unreadable !== []) {
            throw new RuntimeException("Cannot read these files:\n  ".implode("\n  ", array_slice($unreadable, 0, 20)));
        }

        $zip = new ZipArchive;

        if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot create {$output}");
        }

        foreach ($files as $relative => $absolute) {
            $zip->addFile($absolute, $relative);
        }

        if (! $zip->close()) {
            throw new RuntimeException("Failed writing {$output}: ".$zip->getStatusString());
        }

        return count($files);
    }

    /**
     * Deletes earlier "<project>-<date>-<time>-<commit>.zip" files, keeping $keep.
     *
     * @return list<string> the deleted file names
     */
    public function removeOldReleases(string $directory, string $project, string $keep): array
    {
        $pattern = '/^'.preg_quote($project, '/').'-\d{8}-\d{6}-[\w]+\.zip$/';
        $deleted = [];

        foreach (File::files($directory) as $file) {
            if ($file->getFilename() !== $keep && preg_match($pattern, $file->getFilename())) {
                File::delete($file->getPathname());
                $deleted[] = $file->getFilename();
            }
        }

        return $deleted;
    }

    private function runOrFail(string $command, string $path, int $timeout): void
    {
        $result = Process::path($path)->timeout($timeout)->run($command);

        if ($result->failed()) {
            throw new RuntimeException("\"{$command}\" failed:\n".trim($result->errorOutput() ?: $result->output()));
        }
    }

    private function git(string $arguments): string
    {
        $result = Process::path(base_path())->run('git '.$arguments);

        return $result->successful() ? trim($result->output()) : '';
    }

    private function relative(string $root, string $path): string
    {
        return ltrim(Str::after(str_replace('\\', '/', $path), $root), '/');
    }

    private function matches(array $patterns, string $path): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }
}
