<?php

namespace Tests\Feature;

use App\Models\BlogNews;
use App\Models\Offer;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.disable_festive_feature' => false]);
    }

    public function test_sitemap_includes_public_static_pages_and_published_content(): void
    {
        $baseUrl = 'https://'.config('domains.main');

        Page::create([
            'title' => 'Private Jungle Dining',
            'slug' => 'private-jungle-dining',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Page::create([
            'title' => 'Hidden Page',
            'slug' => 'hidden-page',
            'is_active' => false,
            'sort_order' => 2,
        ]);

        Page::create([
            'title' => 'Public Page Excluded From Search',
            'slug' => 'excluded-public-page',
            'is_active' => true,
            'include_in_sitemap' => false,
            'sort_order' => 3,
        ]);

        Offer::create([
            'title' => 'Summer Escape',
            'slug' => 'summer-escape',
            'is_active' => true,
            'valid_start_date' => now()->subDay(),
            'valid_end_date' => now()->addDay(),
            'sort_order' => 1,
        ]);

        Offer::create([
            'title' => 'Expired Escape',
            'slug' => 'expired-escape',
            'is_active' => true,
            'valid_start_date' => now()->subDays(10),
            'valid_end_date' => now()->subDay(),
            'sort_order' => 2,
        ]);

        BlogNews::create([
            'type' => 'blog',
            'title' => 'A Day in the Jungle',
            'slug' => 'a-day-in-the-jungle',
            'is_active' => true,
            'published_at' => now()->subDay(),
            'sort_order' => 1,
        ]);

        BlogNews::create([
            'type' => 'blog',
            'title' => 'Future Story',
            'slug' => 'future-story',
            'is_active' => true,
            'published_at' => now()->addDay(),
            'sort_order' => 2,
        ]);

        $response = $this->get($baseUrl.'/sitemap.xml');

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml');

        $response->assertSee('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', false);
        $response->assertSee($baseUrl, false);
        $response->assertSee($baseUrl.'/private-jungle-dining', false);
        $response->assertSee($baseUrl.'/offer/summer-escape', false);
        $response->assertSee($baseUrl.'/blog-news/a-day-in-the-jungle', false);
        $response->assertSee($baseUrl.'/guest-reviews', false);
        $response->assertSee($baseUrl.'/festive-season', false);
        $response->assertSee($baseUrl.'/festive-season/christmas-dinner', false);
        $response->assertSee($baseUrl.'/festive-season/new-year-dinner', false);
        $response->assertSee($baseUrl.'/dining', false);
        $response->assertSee($baseUrl.'/jungle-spa-ubud', false);

        $response->assertDontSee('hidden-page', false);
        $response->assertDontSee('excluded-public-page', false);
        $response->assertDontSee('expired-escape', false);
        $response->assertDontSee('future-story', false);
        $response->assertDontSee('<loc>'.$baseUrl.'/events-entertainment</loc>', false);
        $response->assertDontSee($baseUrl.'/sign-in', false);
        $response->assertDontSee($baseUrl.'/membership/join', false);
        $response->assertDontSee('https://'.config('domains.dining').'/', false);
    }
}
