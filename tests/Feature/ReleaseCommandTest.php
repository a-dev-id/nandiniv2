<?php

namespace Tests\Feature;

use App\Console\Commands\ReleaseCommand;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ReleaseCommandTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/release-test-'.uniqid();

        foreach ([
            'artisan', 'composer.json', 'composer.lock', '.env', '.env.example', 'README.md', 'package.json', 'phpunit.xml',
            'app/Models/User.php',
            'bootstrap/app.php', 'bootstrap/cache/.gitignore', 'bootstrap/cache/packages.php', 'bootstrap/cache/filament/panels/admin.php',
            'config/app.php',
            'database/migrations/2026_01_01_000000_create_table.php', 'database/content/article.md',
            'database/backups/guests.sql', 'database/imports/members.csv', 'database/database.sqlite',
            'public/index.php', 'public/.htaccess', 'public/build/manifest.json', 'public/hot', 'public/images/hero.webp',
            // On Windows an unresolvable storage symlink looks like a plain file.
            'public/storage', 'public/public/storage/upload.jpg',
            'resources/views/welcome.blade.php', 'resources/css/app.css',
            'routes/web.php',
            'storage/app/.gitignore', 'storage/app/public/.gitignore', 'storage/app/public/vouchers/photo.jpg',
            'storage/logs/.gitignore', 'storage/logs/laravel.log', 'storage/framework/sessions/abc',
            'tests/TestCase.php', 'node_modules/vite/index.js', 'vendor/autoload.php', 'docs/notes.md', 'tmp/scratch.txt',
        ] as $file) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$file));
            File::put($this->root.'/'.$file, 'x');
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_release_contains_only_runtime_files(): void
    {
        $files = array_keys((new ReleaseCommand)->projectFiles($this->root));

        $this->assertSame([
            'app/Models/User.php',
            'artisan',
            'bootstrap/app.php',
            'bootstrap/cache/.gitignore',
            'composer.json',
            'composer.lock',
            'config/app.php',
            'database/content/article.md',
            'database/migrations/2026_01_01_000000_create_table.php',
            'public/.htaccess',
            'public/build/manifest.json',
            'public/images/hero.webp',
            'public/index.php',
            'resources/views/welcome.blade.php',
            'routes/web.php',
            'storage/app/.gitignore',
            'storage/app/public/.gitignore',
            'storage/logs/.gitignore',
        ], $files);
    }
}
