@extends('layouts.layout')

@section('title', 'Experts | YuktiOne')
@section('meta_description', 'Browse accepted professionals on YuktiOne and book a consultation that fits your goals.')
@section('body_class', 'yk-category-page yk-tools-page')

@php
    $base = request()->except('page', 'partial');
    $link = function (array $set = [], array $forget = []) use ($base) {
        $params = $base;
        foreach ($forget as $key) {
            unset($params[$key]);
        }
        foreach ($set as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }

        return route('professionals', $params);
    };

    $activeSlug = (string) (($filters['category'] ?? '') ?: ($filters['specialization'] ?? ''));
    $activeCategory = $activeSlug !== '' ? ($categories[$activeSlug] ?? null) : null;
    $activeSpecialization = ($filters['specialization'] ?? '') !== ''
        ? (($specializations ?? [])[$filters['specialization']] ?? null)
        : null;
    $categoryLabel = $activeCategory['label']
        ?? $activeSpecialization['label']
        ?? (\App\Services\ExploreCatalog::CATEGORIES[$filters['category'] ?? '']['label'] ?? null)
        ?? null;
    $heroLead = $categoryLabel
        ? 'Verified '.$categoryLabel.' professionals — compare profiles and book a session that fits you.'
        : 'Find verified professionals across career, wellness, lifestyle and more — then open a profile to book.';
    $hasCategoryFilter = ($filters['specialization'] ?? '') !== '' || ($filters['category'] ?? '') !== '';
    $allExpertsCount = (int) ($stats['experts'] ?? 0);
    if ($allExpertsCount <= 0) {
        $allExpertsCount = (int) ($items->total() ?? 0);
    }
    $selectedCategoryLabel = $categoryLabel ?: 'All';
    $expertsCatDialogId = 'experts-cat-dialog';
@endphp

@section('content')
<main class="yk-cat-detail yk-experts" id="experts" data-experts data-experts-endpoint="{{ route('professionals') }}">
    <header class="yk-tools-hero" aria-labelledby="yk-tools-hero-title">
        {{-- Same lotus + ribbon PNG as /tools so catalogue heroes stay in sync. --}}
        <div class="yk-tools-hero__art" aria-hidden="true">
            <img
                class="yk-tools-hero__art-img"
                src="{{ asset('frontend/assets/img/yuktione-tools-hero-lotus.png') }}?v=2172"
                alt=""
                width="2172"
                height="724"
                loading="eager"
                decoding="async"
            >
        </div>

        <div class="yk-cat-detail__wrap yk-tools-hero__wrap">
            <a class="yk-tools-hero__back" href="{{ route('categories.index') }}">
                <span class="yk-tools-hero__back-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M19 12H5"/>
                        <path d="m12 19-7-7 7-7"/>
                    </svg>
                </span>
                <span>All Categories</span>
            </a>

            <div class="yk-tools-hero__copy">
                <p class="yk-tools-hero__eyebrow">Yukti Experts</p>
                <h1 id="yk-tools-hero-title" class="yk-tools-hero__title">
                    @if ($categoryLabel)
                        {{ $categoryLabel }}
                    @else
                        Experts for a <span>Better You</span>
                    @endif
                </h1>
                <p class="yk-tools-hero__lead">
                    {{ $heroLead }}
                </p>
            </div>
        </div>
    </header>

    <section class="yk-cat-detail__tabs-wrap" aria-label="Experts catalogue">
        <div class="yk-cat-detail__wrap" data-experts-filters>
            <div class="yk-experts-filterbar" data-experts-filterbar>
                <div class="yk-tools-cat yk-experts-filterbar__cats" data-tools-cat>
                    <button
                        type="button"
                        class="yk-experts-filterbar__trigger"
                        data-tools-cat-open
                        aria-haspopup="dialog"
                        aria-expanded="false"
                        aria-controls="{{ $expertsCatDialogId }}"
                    >
                        <span class="yk-experts-filterbar__trigger-label">Categories</span>
                        <span class="yk-experts-filterbar__chevron" aria-hidden="true">
                            <svg viewBox="0 0 20 20" width="14" height="14" focusable="false"><path d="M5.2 7.4 10 12.2l4.8-4.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <span class="yk-experts-filterbar__selected" data-tools-cat-selected>{{ $selectedCategoryLabel }}</span>
                    </button>

                    <div class="yk-tools-cat__backdrop" data-tools-cat-backdrop hidden></div>

                    <div
                        id="{{ $expertsCatDialogId }}"
                        class="yk-tools-cat__dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="{{ $expertsCatDialogId }}-title"
                        data-tools-cat-dialog
                        hidden
                    >
                        <div class="yk-tools-cat__panel">
                            <div class="yk-tools-cat__head">
                                <h2 id="{{ $expertsCatDialogId }}-title" class="yk-tools-cat__title">Categories</h2>
                                <button type="button" class="yk-tools-cat__close" data-tools-cat-close aria-label="Close categories">
                                    <svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M6.4 6.4 17.6 17.6M17.6 6.4 6.4 17.6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
                                </button>
                            </div>
                            <p class="yk-tools-cat__hint">Choose a category to filter experts. The list updates when you select one.</p>
                            <ul class="yk-tools-cat__list" role="listbox" aria-label="Expert categories">
                                <li>
                                    <a
                                        href="{{ $link([], ['category', 'specialization', 'service', 'sub_service']) }}"
                                        class="yk-tools-cat__option{{ ! $hasCategoryFilter ? ' is-active' : '' }}"
                                        role="option"
                                        aria-selected="{{ ! $hasCategoryFilter ? 'true' : 'false' }}"
                                        data-tools-cat-option
                                    >
                                        <span class="yk-tools-cat__option-label">All</span>
                                        <span class="yk-tools-cat__option-count">{{ $allExpertsCount }}</span>
                                    </a>
                                </li>
                                @foreach ($categories as $slug => $category)
                                    @php $isActive = ($filters['category'] ?? '') === $slug; @endphp
                                    <li>
                                        <a
                                            href="{{ $link(['category' => $slug], ['specialization', 'service', 'sub_service']) }}"
                                            class="yk-tools-cat__option is-{{ $category['tone'] ?? 'lilac' }}{{ $isActive ? ' is-active' : '' }}"
                                            role="option"
                                            aria-selected="{{ $isActive ? 'true' : 'false' }}"
                                            data-tools-cat-option
                                        >
                                            <span class="yk-tools-cat__option-label">{{ $category['label'] }}</span>
                                            <span class="yk-tools-cat__option-count">{{ $category['count'] ?? 0 }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="yk-pro__cats yk-experts-filterbar__rail" data-pro-cats>
                    <button type="button" class="yk-pro__cats-nav yk-pro__cats-nav--prev" data-pro-cats-prev aria-label="Previous categories" disabled>
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 6 9 12l6 6"/></svg>
                    </button>
                    <div class="yk-pro__cats-scroll" data-pro-cats-scroll role="list" aria-label="Browse expert categories">
                        @foreach ($categories as $slug => $category)
                            @php $isActive = ($filters['category'] ?? '') === $slug; @endphp
                            <a
                                href="{{ $link(['category' => $slug], ['specialization', 'service', 'sub_service']) }}"
                                class="yk-pro__pill{{ $isActive ? ' is-active' : '' }}"
                                role="listitem"
                                aria-current="{{ $isActive ? 'true' : 'false' }}"
                            >{{ $category['label'] }}</a>
                        @endforeach
                    </div>
                    <button type="button" class="yk-pro__cats-nav yk-pro__cats-nav--next" data-pro-cats-next aria-label="Next categories" disabled>
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg>
                    </button>
                </div>

                @if (! empty($catalogue_subs))
                    <div class="yk-pro__cats yk-experts-filterbar__rail yk-experts-filterbar__rail--secondary" data-pro-specs>
                        <div class="yk-pro__cats-scroll" role="list" aria-label="Browse subcategories">
                            <a
                                href="{{ $link([], ['sub_service', 'specialization', 'service']) }}"
                                class="yk-pro__pill yk-pro__pill--ghost{{ ($filters['sub_service'] ?? '') === '' ? ' is-active' : '' }}"
                                role="listitem"
                            >All</a>
                            @foreach ($catalogue_subs as $sub)
                                @php $isActive = ($filters['sub_service'] ?? '') === ($sub['slug'] ?? ''); @endphp
                                <a
                                    href="{{ $link(['sub_service' => $sub['slug']], ['specialization', 'service']) }}"
                                    class="yk-pro__pill yk-pro__pill--ghost{{ $isActive ? ' is-active' : '' }}"
                                    role="listitem"
                                    aria-current="{{ $isActive ? 'true' : 'false' }}"
                                >{{ $sub['name'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <section class="yk-catalog-panel yk-experts__filters" aria-label="Search and filters">
                <div class="yk-catalog-toolbar yk-catalog-toolbar--experts">
                    <form class="yk-catalog-toolbar yk-catalog-toolbar--form yk-catalog-toolbar--grow" action="{{ route('professionals') }}" method="get" role="search" data-experts-search>
                        @foreach (['service', 'sub_service'] as $keep)
                            @if (! empty($filters[$keep]))
                                <input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] }}">
                            @endif
                        @endforeach
                        @foreach ($filters['price'] ?? [] as $price)
                            <input type="hidden" name="price[]" value="{{ $price }}">
                        @endforeach
                        @foreach ($filters['rating'] ?? [] as $rating)
                            <input type="hidden" name="rating[]" value="{{ $rating }}">
                        @endforeach
                        @foreach ($filters['availability'] ?? [] as $availability)
                            <input type="hidden" name="availability[]" value="{{ $availability }}">
                        @endforeach
                        @if (($filters['category'] ?? '') !== '')
                            <input type="hidden" name="category" value="{{ $filters['category'] }}">
                        @endif
                        @if (($filters['specialization'] ?? '') !== '')
                            <input type="hidden" name="specialization" value="{{ $filters['specialization'] }}">
                        @endif

                        <div class="yk-catalog-toolbar__actions yk-catalog-toolbar__actions--grow">
                            <div class="yk-catalog-search">
                                <label class="visually-hidden" for="experts-search">Search experts by name</label>
                                <span class="yk-catalog-search__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" focusable="false"><circle cx="11" cy="11" r="6.5"/><path d="m16.2 16.2 4.3 4.3"/></svg>
                                </span>
                                <input
                                    id="experts-search"
                                    type="search"
                                    name="q"
                                    value="{{ $filters['q'] ?? '' }}"
                                    placeholder="Search experts by name…"
                                    autocomplete="off"
                                    maxlength="100"
                                    spellcheck="false"
                                    data-experts-q
                                    enterkeyhint="search"
                                >
                                <button type="submit">Search</button>
                            </div>

                            @if (! empty($experienceBuckets))
                                <label class="visually-hidden" for="experts-experience">Experience</label>
                                <select class="yk-catalog-select" id="experts-experience" name="experience" data-experts-auto-submit>
                                    <option value="">Any experience</option>
                                    @foreach ($experienceBuckets as $value => $label)
                                        <option value="{{ $value }}" @selected(($filters['experience'] ?? '') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            @endif

                            <label class="visually-hidden" for="experts-sort">Sort by</label>
                            <select class="yk-catalog-select" id="experts-sort" name="sort" data-experts-auto-submit>
                                @foreach ([
                                    'relevant' => 'Most relevant',
                                    'newest' => 'Newest',
                                    'rating' => 'Highest rated',
                                    'price_asc' => 'Price: low to high',
                                    'price_desc' => 'Price: high to low',
                                ] as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['sort'] ?? 'relevant') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </form>
                </div>
            </section>

            <section class="yk-catalog-panel yk-experts__results" aria-label="Expert results" data-experts-results aria-busy="false">
                @include('frontend.sections.partials.experts-results')
            </section>
        </div>
    </section>
</main>
<script src="{{ asset('frontend/assets/js/yuktione-tools-categories.js') }}?v={{ @filemtime(public_path('frontend/assets/js/yuktione-tools-categories.js')) }}" defer></script>
@endsection
