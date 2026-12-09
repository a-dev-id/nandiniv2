<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Support\HomepageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class UbudPositioningTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_HEADING = 'A Luxury Jungle Resort in Payangan, Greater Ubud, Bali';

    public function test_homepage_migration_replaces_the_old_wording_even_when_the_homepage_is_cached(): void
    {
        Page::query()->whereKey(1)->delete();
        Page::query()->forceCreate([
            'id' => 1,
            'site' => Page::SITE_MAIN,
            'page_name' => 'Home Page',
            'title' => 'Nandini Jungle by Hanging Gardens',
            'slug' => 'home',
            'subtitle' => self::OLD_HEADING,
            'description' => '<p>A luxury jungle resort in Banjar Susut, Desa Buahan, Payangan, within the greater Ubud area of Bali. Dining, and curated cultural and nature-led activities<br><br>Second paragraph.</p>',
            'meta_description' => 'Nandini is a luxury jungle resort in Payangan, Ubud, Bali with private villas.',
            'is_active' => true,
        ]);

        // Warm the homepage cache with the old wording first.
        $this->get('http://nandinibali.test/')->assertOk()->assertSee(self::OLD_HEADING);
        $this->assertTrue(cache()->has(HomepageCache::KEY));

        $migration = require database_path('migrations/2026_12_09_000001_reposition_homepage_intro_to_ubud.php');
        $migration->up();
        $migration->up(); // safe to rerun

        $this->get('http://nandinibali.test/')
            ->assertOk()
            ->assertSee('A Luxury Jungle Resort in Ubud, Bali')
            ->assertSee('Banjar Susut, Desa Buahan, within the greater Ubud area of Bali')
            ->assertSee('nature-led activities.<br><br>Second paragraph.', false)
            ->assertSee('<meta name="description" content="Nandini is a luxury jungle resort in Ubud, Bali with private villas.">', false)
            ->assertDontSee(self::OLD_HEADING)
            ->assertDontSee('Desa Buahan, Payangan, within')
            ->assertDontSee('resort in Payangan')
            ->assertDontSee('Ubud, Ubud')
            // The postal address in the footer is deliberately unchanged.
            ->assertSee('Banjar Susut, Desa Buahan, Payangan, Bali 80571, Indonesia');
    }

    /**
     * "Payangan" may only remain in official address lines and third-party URLs.
     */
    public function test_application_code_mentions_payangan_only_in_addresses_and_external_urls(): void
    {
        $allowed = [
            'tripadvisor.com/Hotel_Review',
            "'locality' => 'Payangan'",
            'Banjar Susut, Desa Buahan, Payangan, Bali 80571, Indonesia',
            'Payangan, Bali 80571,<br>',
            'google.com/maps?q=',
        ];
        $unexpected = [];

        foreach ([app_path(), config_path(), resource_path(), base_path('routes'), public_path('js')] as $directory) {
            if (! File::isDirectory($directory)) {
                continue;
            }

            foreach (File::allFiles($directory) as $file) {
                foreach (explode("\n", $file->getContents()) as $number => $line) {
                    if (stripos($line, 'payangan') !== false && ! str($line)->contains($allowed)) {
                        $unexpected[] = $file->getRelativePathname().':'.($number + 1);
                    }
                }
            }
        }

        $this->assertSame([], $unexpected);
    }
}
