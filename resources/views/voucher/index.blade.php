@push('meta')
@php
    $metaTitle = $landingPage?->meta_title ?: $landingPage?->title ?: 'Nandini Jungle Vouchers';
    $metaDescription = $landingPage?->meta_description ?: $landingPage?->excerpt ?: 'Purchase elegant Nandini Jungle by Hanging Gardens vouchers for yourself or someone special.';
    $heroImagePath = $landingPage?->hero_image ?: $landingPage?->hero_mobile_image;
    $heroImageUrl = $heroImagePath ? Storage::disk('public')->url($heroImagePath) : null;
@endphp
<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">
<link rel="canonical" href="{{ route('voucher.index') }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ route('voucher.index') }}">
<meta property="og:site_name" content="Nandini Jungle by Hanging Gardens">
@if ($heroImageUrl)
<meta property="og:image" content="{{ $heroImageUrl }}">
<meta name="twitter:image" content="{{ $heroImageUrl }}">
@endif
<meta name="twitter:card" content="summary_large_image">
@endpush

<x-layouts.app>
    @if ($landingPage)
        <x-heroes.image-hero :page="$landingPage" />
        <x-sections.page-description :page="$landingPage" />
    @else
        <section class="bg-white px-6 py-14 text-center md:py-20" data-gtm-section="introduction">
            <div class="mx-auto max-w-3xl">
                <h1 class="text-xl font-medium uppercase text-slate-700 sm:text-2xl">Gift Voucher</h1>
                <p class="mt-4 text-sm leading-7 text-slate-600">Choose a refined voucher for yourself or someone special.</p>
            </div>
        </section>
    @endif

    <section id="featured-vouchers" class="bg-[#F7F7F7] px-6 py-14 md:py-20" data-gtm-section="offers">
        <div class="mx-auto max-w-6xl">
            <h2 class="text-center text-xl uppercase text-slate-700 sm:text-2xl">Most Popular</h2>
            @if ($featuredVouchers->isEmpty())
                <p class="mt-8 text-center text-sm text-slate-600">Voucher sales will open soon.</p>
            @else
                <div class="item-carousel-wrap relative mx-auto mt-9 px-0 lg:px-16">
                    <div class="itemcarousel-slick">
                        @foreach ($featuredVouchers as $voucher)
                            <div class="flex h-full px-3">
                                @include('voucher.partials.card', ['voucher' => $voucher])
                            </div>
                        @endforeach
                    </div>

                    <button type="button" class="itemcarousel-prev fold-carousel-arrow fold-image-carousel-arrow home-mobile-image-arrow absolute left-2 top-1/2 z-10 flex h-10 w-10 -translate-y-1/2 items-center justify-center bg-[#A88444] text-white transition hover:bg-[#B8945B] md:h-12 md:w-12 lg:left-0" aria-label="Previous voucher">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor" class="h-4 w-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"></path>
                        </svg>
                    </button>

                    <button type="button" class="itemcarousel-next fold-carousel-arrow fold-image-carousel-arrow home-mobile-image-arrow absolute right-2 top-1/2 z-10 flex h-10 w-10 -translate-y-1/2 items-center justify-center bg-[#A88444] text-white transition hover:bg-[#B8945B] md:h-12 md:w-12 lg:right-0" aria-label="Next voucher">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor" class="h-4 w-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"></path>
                        </svg>
                    </button>
                </div>
            @endif
        </div>
    </section>

    <section class="bg-white px-6 py-14 md:py-20" data-gtm-section="gift_vouchers">
        <div class="mx-auto max-w-6xl" x-data="voucherFilters(9)">
            <h2 class="text-center text-xl uppercase text-slate-700 sm:text-2xl">All Experiences</h2>

            @if ($allVouchers->isEmpty())
                <p class="mt-8 text-center text-sm text-slate-600">Voucher experiences will be available soon.</p>
            @else
                @php
                    $categories = $allVouchers->pluck('category')->filter()->unique('id')->sortBy([['sort_order', 'asc'], ['name', 'asc']]);
                    $categoryCounts = $allVouchers->countBy('voucher_category_id');
                    $tabClass = 'whitespace-nowrap border-b-2 py-3 text-[11px] font-medium uppercase tracking-[0.06em] transition sm:text-xs';
                    $countClass = 'ml-1 text-[10px] font-normal text-slate-400';
                @endphp

                <div x-cloak class="mt-9">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <input type="search" x-model="query" aria-label="Search vouchers" placeholder="Search vouchers..." class="w-full border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-700 focus:border-[#A88444] focus:outline-none sm:max-w-xs">

                        <label class="flex items-center gap-3 text-xs uppercase tracking-[0.08em] text-slate-500">
                            <span class="shrink-0">Sort by</span>
                            <select x-model="sort" class="w-full border border-slate-300 bg-white px-3 py-2.5 text-sm normal-case tracking-normal text-slate-700 focus:border-[#A88444] focus:outline-none sm:w-auto">
                                <option value="price-asc">Price: Low to High</option>
                                <option value="price-desc">Price: High to Low</option>
                                <option value="name-asc">Name: A to Z</option>
                                <option value="name-desc">Name: Z to A</option>
                            </select>
                        </label>
                    </div>

                    @if ($categories->count() > 1)
                        {{-- One line at every width: the row scrolls sideways when the screen is too narrow. --}}
                        <div class="mt-7 overflow-x-auto border-b border-slate-200 [scrollbar-width:thin]">
                            <div class="mx-auto flex w-max gap-7" role="group" aria-label="Filter by category">
                                <button type="button" x-on:click="category = ''" :aria-pressed="category === ''" :class="category === '' ? 'border-[#A88444] text-[#A88444]' : 'border-transparent text-slate-500 hover:text-[#A88444]'" class="{{ $tabClass }}">
                                    All <span class="{{ $countClass }}">{{ $allVouchers->count() }}</span>
                                </button>
                                @foreach ($categories as $category)
                                    <button type="button" x-on:click="category = '{{ $category->id }}'" :aria-pressed="category === '{{ $category->id }}'" :class="category === '{{ $category->id }}' ? 'border-[#A88444] text-[#A88444]' : 'border-transparent text-slate-500 hover:text-[#A88444]'" class="{{ $tabClass }}">
                                        {{ $category->name }} <span class="{{ $countClass }}">{{ $categoryCounts[$category->id] }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div x-cloak x-ref="grid" class="mt-9 grid gap-7 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($allVouchers as $voucher)
                        <div class="flex h-full" data-title="{{ $voucher->title }}" data-search="{{ $voucher->title }} {{ strip_tags((string) $voucher->excerpt) }} {{ $voucher->category?->name }}" data-category="{{ $voucher->voucher_category_id }}" data-price="{{ $voucher->discounted_price }}">
                            @include('voucher.partials.card', ['voucher' => $voucher])
                        </div>
                    @endforeach
                </div>

                <div x-cloak x-show="matchCount === 0" class="mt-9 text-center" role="status">
                    <p class="text-sm text-slate-600">No vouchers match your search.</p>
                    <button type="button" x-on:click="clearFilters()" class="mt-5 inline-flex items-center justify-center border border-slate-900 px-7 py-3 text-xs font-semibold uppercase tracking-[0.08em] text-slate-700 transition hover:border-[#B8945B] hover:bg-[#B8945B] hover:text-white">
                        Clear Filters
                    </button>
                </div>

                <div x-cloak x-show="visibleCount < matchCount" class="mt-14 flex justify-center">
                    <button type="button" x-on:click="showMore()" class="inline-flex items-center justify-center border border-slate-900 px-7 py-3 text-xs font-semibold uppercase tracking-[0.08em] text-slate-700 transition hover:border-[#B8945B] hover:bg-[#B8945B] hover:text-white sm:text-sm">
                        Show More
                    </button>
                </div>
            @endif
        </div>
    </section>
</x-layouts.app>
