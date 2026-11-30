<?php

namespace Tests\Feature;

use App\Models\BlogNews;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class GoTymeRetreatArticleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Page::query()->forceCreate([
            'id' => 15, 'site' => Page::SITE_MAIN, 'page_name' => 'Blog & News',
            'slug' => 'blog-news', 'title' => 'Blog & News', 'is_active' => true,
        ]);
    }

    public function test_article_has_local_photography_seo_and_canonical_discovery(): void
    {
        $blog = BlogNews::where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->firstOrFail();
        $response = $this->get($blog->publicUrl())->assertOk();
        $html = $response->getContent();
        $response->assertSee('<title>Wellness Group Retreat in Bali | Nandini Jungle</title>', false)
            ->assertSee('<link rel="canonical" href="https://nandinibali.com/blog/wellness-group-retreat-bali-2026">', false)
            ->assertSee('https://nandinibali.com/images/go-tyme-images/optimized/08615-1600.webp', false)
            ->assertSee('data-retreat-lightbox', false)
            ->assertSee('data-gtm-section="hero"', false)
            ->assertSee('data-gtm-section="article_intro"', false)
            ->assertSee('Share this article')
            ->assertDontSee('The Nandini Journal · Group Retreats')
            ->assertSee('Wellness Group Retreat')
            ->assertDontSee('Go Tyme')
            ->assertDontSee('noindex');
        $this->assertSame(1, preg_match_all('/<h1\b/', $html));
        $this->assertSame(90, preg_match_all('/data-retreat-photo\s/', $html));
        preg_match_all('/<a[^>]*data-retreat-photo\s[^>]*>(.*?)<\/a>/s', $html, $photos);
        $this->assertSame(89, substr_count(implode('', $photos[1]), 'loading="lazy"'));

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $match);
        $schema = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('BlogPosting', $schema['@type']);
        $this->assertSame($blog->published_at->toDateString(), $schema['datePublished']);
        $this->assertNotSame('2026-10-04', $schema['datePublished']);

        $this->get(route('blog.index'))->assertOk()
            ->assertSee($blog->publicUrl(), false)
            ->assertSee('/images/go-tyme-images/optimized/08615-960.webp', false)
            ->assertDontSee('/storage//images/go-tyme-images');
        $this->get(route('blog.show', $blog->slug))->assertRedirect($blog->publicUrl())->assertStatus(301);
        $this->assertSame('http://nandinibali.test/blog/wellness-group-retreat-bali-2026', $blog->publicUrl());

        // Former Go Tyme addresses keep working for existing links and search results.
        foreach (['/blog/go-tyme-group-retreat-bali-2026', '/blog-news/go-tyme-group-retreat-bali-2026'] as $old) {
            $this->get('http://nandinibali.test'.$old)->assertStatus(301)->assertRedirect($blog->publicUrl());
        }
        $this->get(route('sitemap'))->assertOk()->assertSee($blog->publicUrl(), false);
    }

    public function test_drafts_and_scheduled_articles_stay_private_but_signed_previews_work(): void
    {
        $blog = BlogNews::where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->firstOrFail();
        foreach ([['is_active' => false], ['is_active' => true, 'published_at' => today()->addDay()]] as $state) {
            $blog->update($state);
            $this->get($blog->publicUrl())->assertRedirect(route('blog.index'));
            $this->get(route('blog.index'))->assertDontSee($blog->title);
            $this->get(route('sitemap'))->assertDontSee($blog->publicUrl(), false);
        }
        $this->get(route('blog.preview', $blog->slug))->assertForbidden();
        $this->get(URL::signedRoute('blog.preview', $blog->slug))->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee($blog->title);
    }

    public function test_existing_articles_keep_their_template_and_related_article_links(): void
    {
        $blog = BlogNews::create([
            'type' => 'blog', 'title' => 'An Existing Journal Story',
            'slug' => 'existing-journal-story', 'description' => '<p>Existing editorial content.</p>',
            'is_active' => true,
        ]);
        $retreat = BlogNews::where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->firstOrFail();
        $this->get($blog->publicUrl())->assertOk()
            ->assertSee('Existing editorial content.')
            ->assertSee('https://nandinibali.com/blog-news/existing-journal-story', false)
            ->assertSee($retreat->publicUrl(), false)
            ->assertDontSee('/storage//images/go-tyme-images');
    }

    public function test_all_selected_assets_exist_and_migration_preserves_editorial_changes(): void
    {
        $dimensions = require database_path('content/go-tyme-image-dimensions.php');
        $this->assertCount(90, $dimensions);
        foreach ($dimensions as $id => $photo) {
            $this->assertFileExists(public_path('images/go-tyme-images/'.$photo['file']));
            foreach ([480, 960] as $width) {
                $path = public_path('images/go-tyme-images/optimized/'.$id.'-'.$width.'.webp');
                $this->assertFileExists($path);
                $size = getimagesize($path);
                $this->assertEqualsWithDelta($photo['width'] / $photo['height'], $size[0] / $size[1], .01);
            }
        }
        $content = require database_path('content/go-tyme-retreat.php');
        foreach (array_merge([$content['hero']], array_column($content['sections'], 'featured')) as $id) {
            $this->assertFileExists(public_path('images/go-tyme-images/optimized/'.$id.'-1600.webp'));
        }
        $blog = BlogNews::where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->firstOrFail();
        $blog->update(['is_active' => false, 'title' => 'Editorial review']);
        $migration = require database_path('migrations/2026_11_02_000001_create_go_tyme_retreat_article.php');
        $migration->up();
        $this->assertSame('Editorial review', $blog->fresh()->title);
        $this->assertFalse($blog->fresh()->is_active);
        $this->assertSame(89, $blog->sections()->withCount('images')->get()->sum('images_count'));
    }

    public function test_images_replaced_in_the_admin_load_from_storage_and_the_card_shows_no_date(): void
    {
        // As on the live site: card and hero images re-uploaded through the admin.
        $blog = BlogNews::where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->firstOrFail();
        $blog->update(['card_image' => 'blog-news/cards/new-card.webp', 'hero_image' => 'blog-news/hero/new-hero.webp']);

        $list = $this->get(route('blog.index'))->assertOk();
        $list->assertSee('src="http://nandinibali.test/storage/blog-news/cards/new-card.webp"', false)
            ->assertDontSee('nandinibali.test/blog-news/cards/', false)
            ->assertDontSee($blog->published_at->format('j F Y'));

        $this->get($blog->publicUrl())->assertOk()
            ->assertSee('<meta property="og:image" content="https://nandinibali.com/storage/blog-news/hero/new-hero.webp">', false)
            ->assertDontSee('· '.$blog->published_at->format('j F Y'), false)
            ->assertSee('"datePublished":"'.$blog->published_at->toDateString().'"', false);

        // Other articles keep their visible date.
        $other = BlogNews::query()->create([
            'type' => 'blog', 'slug' => 'other-article', 'title' => 'Other article',
            'is_active' => true, 'published_at' => '2026-10-01',
        ]);
        $this->get($other->publicUrl())->assertOk()->assertSee('· 1 October 2026', false);

        $this->assertSame('http://nandinibali.test/images/go-tyme-images/a.webp', BlogNews::imageUrl('/images/go-tyme-images/a.webp'));
        $this->assertSame('https://nandinibali.com/storage/blog-news/a.webp', BlogNews::imageUrl('blog-news/a.webp', 'https://nandinibali.com'));
        $this->assertSame('https://cdn.example.com/a.webp', BlogNews::imageUrl('https://cdn.example.com/a.webp'));
        $this->assertNull(BlogNews::imageUrl(null));
    }

    public function test_wellness_rename_restores_a_missing_published_date_so_the_article_lists_on_page_one(): void
    {
        $blog = BlogNews::where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->firstOrFail();
        // State before the rename, as on the live site.
        $blog->update([
            'slug' => BlogNews::LEGACY_GO_TYME_SLUG,
            'published_at' => null,
            'title' => 'Six Days: Go Tyme Group at Nandini',
        ]);
        $photo = $blog->sections()->orderBy('sort_order')->first()->images()->orderBy('sort_order')->first();
        $photo->update(['image_alt' => 'Go Tyme Group on the deck']);

        $migration = require database_path('migrations/2026_12_01_000001_rename_go_tyme_retreat_to_wellness.php');
        $migration->up();
        $migration->up(); // safe to rerun

        $blog->refresh();
        $photo->refresh();
        $this->assertSame('Six Days: Wellness Group at Nandini', $blog->title);
        $this->assertSame($blog->created_at->toDateString(), $blog->published_at->toDateString());
        $this->assertSame('Wellness Group on the deck', $photo->image_alt);
        $this->assertStringContainsString('/go-tyme-images/', $photo->image);
        $this->assertSame(BlogNews::WELLNESS_RETREAT_SLUG, $blog->slug);

        // Ten older posts fill page one; the restored date must keep this article on it.
        foreach (range(1, 10) as $i) {
            BlogNews::query()->create([
                'type' => 'blog', 'slug' => 'older-post-'.$i, 'title' => 'Older post '.$i,
                'is_active' => true, 'published_at' => $blog->published_at->copy()->subDays($i),
            ]);
        }

        $this->get(route('blog.index'))->assertOk()->assertSee($blog->publicUrl(), false);
    }
}
