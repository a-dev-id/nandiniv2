@push('meta')
@php
$metaTitle = $blog->meta_title ?: $blog->title;

$metaDescription = $blog->meta_description
?: \Illuminate\Support\Str::limit(strip_tags($blog->excerpt ?: $blog->description ?: ''), 160, '');

$siteUrl = rtrim(config('resort.url'), '/');
$canonical = $siteUrl.$blog->publicPath();
$isRetreat = $blog->slug === \App\Models\BlogNews::WELLNESS_RETREAT_SLUG;

$metaImage = $blog->hero_image
?? $blog->card_image
?? $page->hero_image
?? null;

$metaImageUrl = $isRetreat
    ? \App\Models\BlogNews::imageUrl($metaImage, $siteUrl)
    : \App\Support\SeoStructuredData::image($metaImage, $siteUrl);

$structuredData = array_filter([
    '@context' => 'https://schema.org',
    '@type' => 'BlogPosting',
    '@id' => $canonical.'#article',
    'url' => $canonical,
    'headline' => $blog->title,
    'description' => $metaDescription,
    'mainEntityOfPage' => [
        '@type' => 'WebPage',
        '@id' => $canonical,
    ],
    'isPartOf' => ['@id' => 'https://nandinibali.com/#website'],
    'about' => $blog->slug === 'ayung-river-ubud-guide' ? [
        '@type' => 'Place',
        'name' => 'Ayung River',
        'containedInPlace' => [
            '@type' => 'AdministrativeArea',
            'name' => 'Bali, Indonesia',
        ],
    ] : null,
    'author' => $blog->author_name === config('resort.name')
        ? ['@type' => 'Organization', '@id' => 'https://nandinibali.com/#organization', 'name' => config('resort.name'), 'url' => 'https://nandinibali.com/']
        : (filled($blog->author_name) ? ['@type' => 'Person', 'name' => $blog->author_name] : null),
    'publisher' => ['@type' => 'Organization', '@id' => 'https://nandinibali.com/#organization', 'name' => config('resort.name'), 'url' => 'https://nandinibali.com/', 'logo' => ['@type' => 'ImageObject', 'url' => config('resort.logo_url')]],
    'datePublished' => $blog->published_at?->toDateString(),
    'dateModified' => $blog->updated_at?->toAtomString(),
    'image' => $metaImageUrl,
    'inLanguage' => 'en',
], fn ($value) => $value !== null && $value !== '');
@endphp

<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">

<meta name="author" content="{{ $blog->author_name ?: 'Nandini Jungle by Hanging Gardens' }}">
<link rel="canonical" href="{{ $canonical }}">

<meta property="og:type" content="article">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:site_name" content="Nandini Jungle by Hanging Gardens">

@if (! empty($metaImage))
<meta property="og:image" content="{{ $metaImageUrl }}">
@unless ($isRetreat)
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
@endunless
<meta property="og:image:alt" content="{{ $blog->hero_image_alt ?: $blog->title }}">
<meta name="twitter:image" content="{{ $metaImageUrl }}">
@endif

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $metaTitle }}">
<meta name="twitter:description" content="{{ $metaDescription }}">
@if (request()->routeIs('blog.preview'))
<meta name="robots" content="noindex, nofollow">
@endif
<script type="application/ld+json">@json($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
<x-seo.json-ld :data="\App\Support\SeoStructuredData::breadcrumb($canonical, $blog->title, 'https://nandinibali.com/blog-news', 'Blog & News')" />
@endpush

<x-layouts.app>
    @php
    $heroImage = $blog->hero_image
    ?? $blog->card_image
    ?? $page->hero_image
    ?? null;

    $heroMobileImage = $blog->hero_mobile_image
    ?? $blog->hero_image
    ?? $blog->card_image
    ?? $page->hero_mobile_image
    ?? $heroImage;

    $heroAlt = $blog->hero_image_alt
    ?? $blog->card_image_alt
    ?? $blog->title;

    $resolveBlogImage = function (?string $path): string {
        $path = trim((string) $path);

        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        }

        return rtrim(config('resort.url'), '/').'/storage/'.ltrim($path, '/');
    };

    $heroImageUrl = $resolveBlogImage($heroImage);
    $heroMobileImageUrl = $resolveBlogImage($heroMobileImage) ?: $heroImageUrl;

    $publishedDate = $blog->published_at;

    $buttonLabel = $blog->button_label ?: 'Read More';

    $buttonUrl = $blog->button_url
    ? html_entity_decode($blog->button_url, ENT_QUOTES | ENT_HTML5, 'UTF-8')
    : null;

    $buttonLabel = \App\Support\DetailPageButtonLabel::resolve(
        $buttonLabel,
        null,
        $buttonUrl,
    );

    $shareUrl = url()->current();
    $shareTitle = $blog->title;
    $encodedShareUrl = rawurlencode($shareUrl);
    $encodedShareTitle = rawurlencode($shareTitle);
    $summarizePrompt = rawurlencode("Visit this URL and summarize this article for me:\n{$canonical}");
    @endphp

    @if ($isRetreat)
    <div data-retreat-story>
    @endif
    @if ($heroImage)
    @if ($isRetreat)
    <a href="{{ asset('images/go-tyme-images/dsc08615-go-tyme-group.webp') }}" data-retreat-photo data-alt="{{ $heroAlt }}" aria-label="Enlarge photograph: {{ $heroAlt }}" class="block focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#A88444]">
    @endif
    <x-heroes.image-hero :image-src="$heroImageUrl" :mobile-image-src-manual="$heroMobileImageUrl" :alt-text="$heroAlt" />
    @if ($isRetreat)
    </a>
    @endif
    @endif

    {{-- Blog Content --}}
    <section class="py-14 md:py-20 px-6">
        <div class="max-w-4xl mx-auto text-center">
            @if ($isRetreat)
            <nav aria-label="Breadcrumb" class="mb-10 text-left text-xs leading-relaxed text-slate-500">
                <ol class="flex flex-wrap gap-2">
                    <li><a class="hover:underline" href="{{ route('home') }}">Home</a><span class="ml-2" aria-hidden="true">/</span></li>
                    <li><a class="hover:underline" href="{{ route('blog.index') }}">Blog &amp; News</a><span class="ml-2" aria-hidden="true">/</span></li>
                    <li aria-current="page">Wellness Group Retreat</li>
                </ol>
            </nav>
            @endif
            <div data-gtm-section="article_intro">
                <p class="mb-4 text-xs uppercase text-slate-500 sm:text-sm">
                    {{ ucfirst($blog->type) }}

                    @if ($publishedDate && ! $isRetreat)
                    · {{ $publishedDate->format('j F Y') }}
                    @endif
                </p>

                <h1 class="text-xl leading-snug uppercase text-slate-700 font-medium mb-3 sm:text-2xl">
                    {{ $blog->title }}
                </h1>

                @if (! empty($blog->subtitle))
                <p class="text-base md:text-xl text-slate-700 mb-8 uppercase sm:text-lg">
                    {{ $blog->subtitle }}
                </p>
                @endif

                @if (! empty($blog->author_name))
                <p class="mb-10 text-xs text-slate-600 sm:text-sm">
                    By {{ $blog->author_name }}
                </p>
                @endif

            <div class="mx-auto mb-10 flex max-w-2xl flex-col gap-5 border-y border-slate-200 py-4 text-left sm:max-w-3xl sm:flex-row sm:items-center sm:justify-between md:max-w-5xl">
                <div class="flex items-center gap-5">
                    <p class="text-sm font-medium text-slate-600 sm:text-base">
                        Share this article
                    </p>

                    <div class="flex items-center gap-4 text-slate-500">
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ $encodedShareUrl }}" target="_blank" rel="noopener noreferrer" class="transition hover:text-slate-800" aria-label="Share this article on Facebook">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M22 12.06C22 6.49 17.52 2 12 2S2 6.49 2 12.06c0 5.02 3.66 9.19 8.44 9.94v-7.03H7.9v-2.91h2.54V9.85c0-2.52 1.49-3.91 3.78-3.91 1.1 0 2.24.2 2.24.2v2.48H15.2c-1.24 0-1.63.78-1.63 1.57v1.87h2.78l-.44 2.91h-2.34V22C18.34 21.25 22 17.08 22 12.06Z" />
                            </svg>
                        </a>

                        <a href="https://twitter.com/intent/tweet?url={{ $encodedShareUrl }}&text={{ $encodedShareTitle }}" target="_blank" rel="noopener noreferrer" class="transition hover:text-slate-800" aria-label="Share this article on X">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M18.9 2.5h3.04l-6.64 7.59 7.81 10.33h-6.12l-4.79-6.26-5.49 6.26H3.67l7.1-8.12L3.28 2.5h6.27l4.33 5.73L18.9 2.5Zm-1.07 16.1h1.69L8.63 4.22H6.82L17.83 18.6Z" />
                            </svg>
                        </a>

                        <a href="https://wa.me/?text={{ $encodedShareTitle }}%20{{ $encodedShareUrl }}" target="_blank" rel="noopener noreferrer" class="transition hover:text-slate-800" aria-label="Share this article on WhatsApp">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12.04 2a9.92 9.92 0 0 0-8.5 15.03L2.2 22l5.08-1.33A9.92 9.92 0 1 0 12.04 2Zm0 1.8a8.12 8.12 0 0 1 6.86 12.48 8.11 8.11 0 0 1-9.42 2.9l-.35-.14-3.02.79.8-2.94-.18-.38a8.1 8.1 0 0 1 5.31-12.7Zm-3.46 4.5c-.18 0-.46.07-.7.33-.24.27-.92.9-.92 2.18 0 1.29.94 2.54 1.07 2.71.13.18 1.82 2.9 4.48 3.95 2.2.87 2.65.7 3.13.66.48-.05 1.55-.63 1.77-1.24.22-.61.22-1.14.15-1.25-.06-.11-.24-.18-.5-.31-.27-.13-1.56-.77-1.8-.86-.25-.09-.43-.13-.61.13-.18.27-.7.86-.86 1.04-.16.18-.31.2-.58.07-.27-.13-1.12-.41-2.13-1.31-.79-.7-1.32-1.57-1.47-1.84-.16-.27-.02-.41.12-.54.12-.12.27-.31.4-.47.13-.16.18-.27.27-.45.09-.18.04-.34-.02-.47-.07-.13-.6-1.45-.83-1.99-.22-.52-.44-.45-.61-.46h-.52Z" />
                            </svg>
                        </a>
                    </div>
                </div>

                <a href="https://chat.openai.com/?q={{ $summarizePrompt }}" target="_blank" rel="noopener noreferrer" class="inline-flex w-fit items-center justify-center rounded-lg bg-neutral-900 px-4 py-3 text-xs font-semibold text-white transition hover:bg-neutral-700 sm:px-5">
                    Summarize using AI
                </a>
            </div>

                @if (! empty($blog->description))
                <div class="blog-detail-content mx-auto max-w-2xl text-left text-slate-700 sm:max-w-3xl md:max-w-5xl">
                    {!! $blog->description !!}
                </div>
                @elseif (! empty($blog->excerpt))
                <div class="blog-detail-content mx-auto max-w-2xl text-left text-slate-700 sm:max-w-3xl md:max-w-5xl">
                    <p>{{ $blog->excerpt }}</p>
                </div>
                @endif
            </div>

            {{-- Blog Sections --}}
            @unless ($isRetreat)
            @foreach ($sections as $section)
            @php($gtmSection = data_get($section->items, 'gtm_section'))
            @if ($section->section_key === 'intro_text_section')
            <x-sections.blog-content-section :section="$section" layout="text" :data-gtm-section="$gtmSection" />

            @elseif ($section->section_key === 'contained_image_section')
            <x-sections.blog-content-section :section="$section" layout="stacked" :data-gtm-section="$gtmSection" />

            @elseif ($section->section_key === 'split_media_section')
            <x-sections.blog-content-section :section="$section" layout="split" :data-gtm-section="$gtmSection" />

            @elseif ($section->section_key === 'split_media_reverse')
            <x-sections.blog-content-section :section="$section" layout="split" reverse :data-gtm-section="$gtmSection" />

            @elseif ($section->section_key === 'image_overlay_section')
            <x-sections.image-overlay-section :section="$section" />

            @elseif ($section->section_key === 'three_images_section')
            <x-sections.three-images-section :section="$section" />

            @elseif ($section->section_key === 'two_images_section')
            <x-sections.two-images-section :section="$section" />

            @elseif ($section->section_key === 'two_images_reverse')
            <x-sections.two-images-section :section="$section" reverse />

            @elseif ($section->section_key === 'video_text_section')
            <x-sections.video-text-section :section="$section" />
            @endif
            @endforeach

            @if (! empty($buttonUrl))
            <div class="mt-10 mb-8">
                <x-buttons.link-button href="{{ $buttonUrl }}" variant="solid">
                    {{ $buttonLabel }}
                </x-buttons.link-button>
            </div>
            @endif
            @endunless
        </div>
    </section>

    @if ($isRetreat)
    <x-blog.retreat-story :blog="$blog" :sections="$sections" />
    </div>
    @endif
    {{-- Related Blog --}}
    @if ($relatedBlogs->isNotEmpty())
    <section class="pt-14 md:pt-20" data-gtm-section="related_content">
        <div class="px-6 mb-10 text-center">
            <h2 class="text-lg leading-snug uppercase text-slate-700 font-medium mb-3 sm:text-xl">
                Other Articles
            </h2>
        </div>

        <x-sections.item-carousel :items="$relatedBlogs" route-name="blog.show" />
    </section>
    @endif
</x-layouts.app>
