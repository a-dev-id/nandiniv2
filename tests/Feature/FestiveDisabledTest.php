<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FestiveDisabledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.disable_festive_feature' => true]);
    }

    public function test_festive_pages_redirect_to_the_home_page(): void
    {
        $base = 'https://'.config('domains.main');

        foreach (['/festive-season', '/festive-season/christmas-dinner', '/festive-season/new-year-dinner'] as $path) {
            $this->get($base.$path)
                ->assertStatus(302)
                ->assertRedirect(route('home'));
        }
    }

    public function test_festive_links_are_hidden_from_navigation_and_sitemap(): void
    {
        $this->blade('<x-layouts.navbar /><x-layouts.footer />')
            ->assertDontSee('/festive-season', false);

        $this->get('https://'.config('domains.main').'/sitemap.xml')
            ->assertOk()
            ->assertDontSee('/festive-season', false);
    }
}
