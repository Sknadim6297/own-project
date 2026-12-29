@extends('layouts.layout')

@section('title', 'All Categories | YuktiOne')
@section('meta_description', 'Browse YuktiOne categories for tools, experts, and programmes across wellbeing, career, finance, and more.')
@section('body_class', 'yk-categories-page')

@section('content')
<main class="yk-cat-hub" id="categories">
    <header class="yk-cat-hub__hero" aria-labelledby="yk-cat-head-title">
        <div class="yk-cat-hub__banner">
            {{-- Original lotus + ribbon PNG (full width, transparent bg) — same approach as Tools hero. --}}
            <div class="yk-cat-hub__art" aria-hidden="true">
                <img
                    class="yk-cat-hub__art-img"
                    src="{{ asset('frontend/assets/img/yuktione-categories-hero-lotus.png') }}?v=2172"
                    alt=""
                    width="2172"
                    height="724"
                    loading="eager"
                    decoding="async"
                >
            </div>

            <div class="yk-cat-hub__wrap yk-cat-hub__hero-inner">
                <a class="yk-cat-head__back" href="{{ route('home') }}">
                    <span class="yk-cat-head__back-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M19 12H5"/>
                            <path d="m12 19-7-7 7-7"/>
                        </svg>
                    </span>
                    <span>Home</span>
                </a>

                <div class="yk-cat-hub__head">
                    <div class="yk-cat-hub__head-copy">
                        <h1 id="yk-cat-head-title" class="yk-cat-hub__title">All <span>Categories</span></h1>
                        <p class="yk-cat-hub__lead">Find tools, experts{{ config('yuktione.programmes_enabled') ? ', and programmes' : '' }} organised around what matters most to you.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="yk-cat-hub__wrap yk-cat-hub__hero-search">
            <form class="yk-cat-hub__search" action="{{ route('categories.index') }}" method="get" role="search">
                <label class="visually-hidden" for="category-search">Search categories</label>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/></svg>
                <input id="category-search" type="search" name="q" value="{{ $q }}" placeholder="Search categories..." autocomplete="off">
                <button type="submit">Search</button>
            </form>
        </div>
    </header>

    <section class="yk-cat-hub__grid-wrap" aria-labelledby="yk-cat-hub-grid-title">
        <div class="yk-cat-hub__wrap">
            <h2 class="visually-hidden" id="yk-cat-hub-grid-title">Category list</h2>

            <svg class="yk-cat-card__clip-defs" width="0" height="0" aria-hidden="true" focusable="false">
                <defs>
                    <clipPath id="yk-cat-wave-clip" clipPathUnits="objectBoundingBox">
                        <path d="M 0 0 H 1 V .709
                            C .966 .713 .932 .724 .9 .732
                            C .866 .748 .833 .766 .8 .780
                            C .766 .794 .733 .817 .7 .832
                            C .667 .848 .633 .862 .6 .873
                            C .567 .884 .533 .894 .5 .900
                            C .467 .906 .433 .911 .4 .913
                            C .367 .915 .333 .915 .3 .914
                            C .267 .913 .233 .908 .2 .902
                            C .167 .895 .133 .885 .1 .875
                            C .073 .866 .047 .855 .02 .846
                            C .013 .844 .006 .842 0 .840 V 0 Z"/>
                    </clipPath>
                </defs>
            </svg>

            @if (empty($categories))
                <div class="yk-cat-hub__empty" role="status">
                    <h3>No categories found</h3>
                    <p>Try another search, or <a href="{{ route('categories.index') }}">browse all categories</a>.</p>
                </div>
            @else
                <ul class="yk-cat-hub__grid yk-cat-hub__grid--wave">
                    @foreach ($categories as $category)
                        @php
                            $label = (string) ($category['label'] ?? '');
                            $blurb = trim((string) ($category['blurb'] ?? $category['tagline'] ?? ''));
                            $showBlurb = $blurb !== '' && strcasecmp($blurb, $label) !== 0;
                            $hasImage = ! empty($category['image_url']);
                            $icon = (string) ($category['icon'] ?? 'career');
                            $tone = $category['photo_tone'] ?? 'magenta';
                        @endphp
                        <li class="yk-cat-hub__item">
                            <a
                                class="yk-cat-card yk-cat-card--{{ $tone }}{{ $hasImage ? '' : ' yk-cat-card--no-image' }}"
                                href="{{ $category['url'] }}"
                            >
                                <span class="yk-cat-card__glow" aria-hidden="true"></span>

                                <span class="yk-cat-card__top">
                                    <span class="yk-cat-card__icon category-icon-circle" aria-hidden="true">
                                        @include('frontend.partials.category-glyph', [
                                            'icon' => $icon,
                                            'categorySlug' => $category['slug'] ?? null,
                                        ])
                                    </span>
                                </span>

                                <span class="yk-cat-card__body">
                                    <span class="yk-cat-card__copy">
                                        <span class="yk-cat-card__title">{{ $label }}</span>
                                        @if ($showBlurb)
                                            <span class="yk-cat-card__blurb">{{ $blurb }}</span>
                                        @endif
                                    </span>
                                </span>

                                <span class="yk-cat-card__visual" aria-hidden="true">
                                    @if ($hasImage)
                                        <img
                                            class="yk-cat-card__photo"
                                            src="{{ $category['image_url'] }}"
                                            alt=""
                                            loading="lazy"
                                            decoding="async"
                                            onerror="this.closest('.yk-cat-card')?.classList.add('yk-cat-card--no-image'); this.remove();"
                                        >
                                    @endif
                                    <span class="yk-cat-card__mark">
                                        @include('frontend.partials.category-glyph', [
                                            'icon' => $icon,
                                            'categorySlug' => $category['slug'] ?? null,
                                        ])
                                    </span>
                                </span>

                                <span class="yk-cat-card__shelf" aria-hidden="true">
                                    <img
                                        class="yk-cat-card__wave"
                                        src="{{ asset('frontend/assets/img/yuktione-card-wave.png') }}?v=2172"
                                        alt=""
                                        width="2172"
                                        height="724"
                                        loading="lazy"
                                        decoding="async"
                                    >
                                </span>

                                <span class="yk-cat-card__go" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" focusable="false">
                                        <path d="M9 6l6 6-6 6"/>
                                    </svg>
                                </span>
                            </a>
                            @if (! empty($category['subcategories']))
                                <div class="yk-cat-hub__subs" aria-label="{{ $label }} services">
                                    @foreach ($category['subcategories'] as $sub)
                                        <a href="{{ $sub['url'] }}">{{ $sub['name'] }}</a>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</main>
@endsection
