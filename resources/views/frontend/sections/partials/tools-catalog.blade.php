{{--
    Tools catalogue (categories popup, search, home-style tiles, pager).
    Same tool-tile cards as home "Try Our Tools" and /categories/{slug}.
    Expects: $tItems, $tFilters, $tCategories, $tCounts, $tRoute, $tExtra.
--}}
@php
    $tBase = request()->except('page', 'partial');
    $tLink = function (array $set = [], array $forget = []) use ($tBase, $tRoute) {
        $params = $tBase;
        foreach ($forget as $key) {
            unset($params[$key]);
        }
        foreach ($set as $key => $value) {
            if ($value === null || $value === '') {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }

        return route($tRoute, $params);
    };
    $tCategoryActive = (string) ($tFilters['category'] ?? '');
    $tHasCategoryFilter = $tCategoryActive !== '' || ! empty($tFilters['category_any']);
    $tFiltering = ($tFilters['q'] ?? '') !== '' || $tHasCategoryFilter;
    $tClearUrl = $tLink([], ['q', 'category']);
    $tAllCount = $tHasCategoryFilter ? collect($tCounts)->sum() : $tItems->total();
    $tSelectedLabel = 'All';
    if ($tCategoryActive !== '' && isset($tCategories[$tCategoryActive]['label'])) {
        $tSelectedLabel = $tCategories[$tCategoryActive]['label'];
    } elseif (! empty($tFilters['category_any'])) {
        $firstSlug = $tFilters['category_any'][0] ?? '';
        $tSelectedLabel = $tCategories[$firstSlug]['label'] ?? 'Selected';
    }
    $tDialogId = 'tools-cat-dialog-'.substr(md5($tRoute.($tExtra['view'] ?? '')), 0, 8);
@endphp

<div class="yk-experts-filterbar" data-tools-filterbar>
    <div class="yk-tools-cat yk-experts-filterbar__cats" data-tools-cat>
        <button
            type="button"
            class="yk-experts-filterbar__trigger"
            data-tools-cat-open
            aria-haspopup="dialog"
            aria-expanded="false"
            aria-controls="{{ $tDialogId }}"
        >
            <span class="yk-experts-filterbar__trigger-label">Categories</span>
            <span class="yk-experts-filterbar__chevron" aria-hidden="true">
                <svg viewBox="0 0 20 20" width="14" height="14" focusable="false"><path d="M5.2 7.4 10 12.2l4.8-4.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span class="yk-experts-filterbar__selected" data-tools-cat-selected>{{ $tSelectedLabel }}</span>
        </button>

        <div class="yk-tools-cat__backdrop" data-tools-cat-backdrop hidden></div>

        <div
            id="{{ $tDialogId }}"
            class="yk-tools-cat__dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="{{ $tDialogId }}-title"
            data-tools-cat-dialog
            hidden
        >
            <div class="yk-tools-cat__panel">
                <div class="yk-tools-cat__head">
                    <h2 id="{{ $tDialogId }}-title" class="yk-tools-cat__title">Categories</h2>
                    <button type="button" class="yk-tools-cat__close" data-tools-cat-close aria-label="Close categories">
                        <svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M6.4 6.4 17.6 17.6M17.6 6.4 6.4 17.6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <p class="yk-tools-cat__hint">Choose a category to filter tools. The list updates when you select one.</p>
                <ul class="yk-tools-cat__list" role="listbox" aria-label="Tool categories">
                    <li>
                        <a
                            href="{{ $tLink([], ['category']) }}"
                            class="yk-tools-cat__option{{ ! $tHasCategoryFilter ? ' is-active' : '' }}"
                            role="option"
                            aria-selected="{{ ! $tHasCategoryFilter ? 'true' : 'false' }}"
                            data-tools-cat-option
                        >
                            <span class="yk-tools-cat__option-label">All</span>
                            <span class="yk-tools-cat__option-count">{{ $tAllCount }}</span>
                        </a>
                    </li>
                    @foreach ($tCategories as $slug => $category)
                        @php
                            $isActive = $tCategoryActive === $slug || in_array($slug, $tFilters['category_any'] ?? [], true);
                        @endphp
                        <li>
                            <a
                                href="{{ $tLink(['category' => $slug]) }}"
                                class="yk-tools-cat__option is-{{ $category['tone'] }}{{ $isActive ? ' is-active' : '' }}"
                                role="option"
                                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                                data-tools-cat-option
                            >
                                <span class="yk-tools-cat__option-label">{{ $category['label'] }}</span>
                                <span class="yk-tools-cat__option-count">{{ $tCounts[$slug] ?? 0 }}</span>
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
        <div class="yk-pro__cats-scroll" data-pro-cats-scroll role="list" aria-label="Browse tool categories">
            @foreach ($tCategories as $slug => $category)
                @php
                    $isActive = $tCategoryActive === $slug || in_array($slug, $tFilters['category_any'] ?? [], true);
                @endphp
                <a
                    href="{{ $tLink(['category' => $slug]) }}"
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
</div>

<section class="yk-catalog-panel" aria-label="Tool results">
    <div class="yk-catalog-toolbar">
        <p class="yk-catalog-toolbar__count" aria-live="polite">
            Showing {{ $tItems->total() }} {{ $tItems->total() === 1 ? 'tool' : 'tools' }}
            @if ($tFiltering)
                <span>· matching filters</span>
            @endif
        </p>
        <div class="yk-catalog-toolbar__actions">
            @if ($tFiltering)
                <a class="yk-catalog-toolbar__clear" href="{{ $tClearUrl }}">Clear filters</a>
            @endif
            <form class="yk-catalog-search" action="{{ route($tRoute) }}" method="get" role="search">
                @foreach ($tExtra as $extraName => $extraValue)
                    <input type="hidden" name="{{ $extraName }}" value="{{ $extraValue }}">
                @endforeach
                @if ($tFilters['category'] !== '')
                    <input type="hidden" name="category" value="{{ $tFilters['category'] }}">
                @endif
                <label class="visually-hidden" for="tools-search">Search tools</label>
                <span class="yk-catalog-search__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m16.2 16.2 3.3 3.3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </span>
                <input id="tools-search" type="search" name="q" value="{{ $tFilters['q'] }}" placeholder="Search tools…" autocomplete="off" maxlength="100">
                <button type="submit">Search</button>
            </form>
        </div>
    </div>

    @if ($tItems->isEmpty())
        <div class="yk-cat-detail__empty" role="status">
            @if ($tFiltering)
                <h2>No tools match these filters</h2>
                <p>Try another category or search term, or clear filters to browse everything available.</p>
                <a href="{{ $tClearUrl }}">Clear filters</a>
            @else
                <h2>No published tools yet</h2>
                <p>When a tool is ready for everyone, it will appear in this catalogue.</p>
            @endif
        </div>
    @else
        <ul class="yk-tools__tiles yk-tools__tiles--catalog">
            @foreach ($tItems as $tool)
                <li>
                    @include('frontend.sections.partials.tool-tile', [
                        'label' => $tool['name'] ?? '',
                        'url' => $tool['url'] ?? '#',
                        'icon' => $tool['icon'] ?? 'leaf',
                        'slug' => $tool['slug'] ?? '',
                        'category_slug' => $tool['category'] ?? '',
                        'card_image' => $tool['card_image'] ?? null,
                    ])
                </li>
            @endforeach
        </ul>

        @if ($tItems->hasPages())
            <nav class="yk-catalog-pages" aria-label="Tool pages">
                @if ($tItems->onFirstPage())
                    <span aria-disabled="true">Previous</span>
                @else
                    <a href="{{ $tItems->previousPageUrl() }}">Previous</a>
                @endif
                <span>Page {{ $tItems->currentPage() }} of {{ $tItems->lastPage() }}</span>
                @if ($tItems->hasMorePages())
                    <a href="{{ $tItems->nextPageUrl() }}">Next</a>
                @else
                    <span aria-disabled="true">Next</span>
                @endif
            </nav>
        @endif
    @endif
</section>

@once
    @push('scripts')
        <script src="{{ asset('frontend/assets/js/yuktione-tools-categories.js') }}?v={{ @filemtime(public_path('frontend/assets/js/yuktione-tools-categories.js')) }}" defer></script>
    @endpush
@endonce
