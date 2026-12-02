@extends('layouts.layout')

@section('title', 'All Categories | YuktiOne')
@section('meta_description', 'Browse YuktiOne categories for tools, experts, and programmes across wellbeing, career, finance, and more.')
@section('body_class', 'yk-categories-page')

@section('content')
<main class="yk-cat-hub" id="categories">
    <header class="yk-cat-hub__hero">
        <div class="yk-cat-hub__wrap">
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

            @if (empty($categories))
                <div class="yk-cat-hub__empty" role="status">
                    <h3>No categories found</h3>
                    <p>Try another search, or <a href="{{ route('categories.index') }}">browse all categories</a>.</p>
                </div>
            @else
                <ul class="yk-cat-hub__grid yk-cat-hub__grid--home">
                    @foreach ($categories as $category)
                        @php
                            $label = (string) ($category['label'] ?? '');
                            $blurb = trim((string) ($category['blurb'] ?? $category['tagline'] ?? ''));
                            $showBlurb = $blurb !== '' && strcasecmp($blurb, $label) !== 0;
                            $initial = mb_strtoupper(mb_substr($label !== '' ? $label : 'Y', 0, 1));
                            $hasImage = ! empty($category['image_url']);
                            $tone = $category['photo_tone'] ?? 'magenta';
                        @endphp
                        <li>
                            <a
                                class="yk-home-cats__card yk-home-cats__card--photo yk-home-cats__card--{{ $tone }} yk-cat-hub__card-home{{ $hasImage ? '' : ' yk-cat-hub__card-home--no-image' }}"
                                href="{{ $category['url'] }}"
                            >
                                <span class="yk-home-cats__media" data-tone="{{ $tone }}">
                                    @if ($hasImage)
                                        <img
                                            src="{{ $category['image_url'] }}"
                                            alt=""
                                            loading="lazy"
                                            decoding="async"
                                            onerror="this.closest('.yk-cat-hub__card-home')?.classList.add('yk-cat-hub__card-home--no-image'); this.remove();"
                                        >
                                    @else
                                        <span class="yk-cat-hub__media-fallback" aria-hidden="true">{{ $initial }}</span>
                                    @endif
                                </span>
                                <span class="yk-home-cats__label">{{ $label }}</span>
                                @if ($showBlurb)
                                    <span class="yk-home-cats__blurb">{{ $blurb }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</main>
@endsection
