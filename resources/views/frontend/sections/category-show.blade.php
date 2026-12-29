@extends('layouts.layout')

@section('title', $category['label'] . ' | YuktiOne')
@section('meta_description', (($category['description'] ?? $category['tagline'] ?? '') !== '' ? ($category['description'] ?? $category['tagline']) : 'Explore tools and experts for '.$category['label'].' on YuktiOne.'))
@section('body_class', 'yk-category-page')

@section('content')
@php
    $expertFilterDefinitions = [
        'mental-wellness' => [
            ['key' => 'therapy', 'label' => 'Counselling', 'terms' => ['therap', 'psycholog', 'counsel']],
            ['key' => 'stress', 'label' => 'Stress & Anxiety', 'terms' => ['stress', 'anxiety', 'anger', 'depression', 'trauma']],
            ['key' => 'relationships', 'label' => 'Relationships', 'terms' => ['relationship', 'family', 'parent', 'marriage', 'attachment']],
            ['key' => 'growth', 'label' => 'Personal Growth', 'terms' => ['personal growth', 'self-esteem', 'self-awareness', 'emotional', 'selfgrowth', 'development']],
        ],
        'career-counselling' => [
            ['key' => 'planning', 'label' => 'Career Planning', 'terms' => ['career', 'planning', 'career coaching']],
            ['key' => 'transition', 'label' => 'Transition', 'terms' => ['transition', 'career change', 'industry switch']],
            ['key' => 'resume', 'label' => 'Resume & Interview', 'terms' => ['resume', 'interview']],
            ['key' => 'growth', 'label' => 'Growth & Skills', 'terms' => ['growth', 'skills', 'leadership', 'development']],
        ],
    ];
    $expertFilters = $expertFilterDefinitions[$category['slug']] ?? [];
    $expertHeading = 'Talk to a '.$category['label'].' Expert';
    $expertLead = $category['slug'] === 'mental-wellness'
        ? 'Get 1:1 personalised guidance for a calmer, stronger you.'
        : 'Get 1:1 personalised guidance from trusted '.$category['label'].' professionals.';
@endphp
<main class="yk-cat-detail" data-category-detail data-category-slug="{{ $category['slug'] }}">
    @include('frontend.sections.partials.category-detail-header', [
        'category' => $category,
        'catalogue_subs' => $catalogue_subs ?? [],
        'tabs' => $tabs,
        'counts' => $counts,
        'tab' => $tab,
    ])

    <section class="yk-cat-detail__tabs-wrap" aria-label="Category sections">
        <div class="yk-cat-detail__wrap">
            @if ($tab === 'tools')
            <div
                id="cat-panel-tools"
                class="yk-cat-detail__panel is-active"
                role="tabpanel"
                aria-labelledby="cat-tab-tools"
                data-cat-panel="tools"
            >
                @if ($tools->isEmpty())
                    <x-category-tab-empty variant="tools" />
                @else
                    <ul class="yk-tools__tiles yk-tools__tiles--catalog">
                        @foreach ($tools as $tool)
                            <li>
                                @include('frontend.sections.partials.tool-tile', [
                                    'label' => $tool['name'] ?? '',
                                    'url' => $tool['url'] ?? '#',
                                    'icon' => $tool['icon'] ?? 'leaf',
                                    'slug' => $tool['slug'] ?? '',
                                    'category_slug' => $category['slug'] ?? '',
                                    'card_image' => $tool['card_image'] ?? null,
                                ])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @elseif ($tab === 'experts')
            <div
                id="cat-panel-experts"
                class="yk-cat-detail__panel is-active"
                role="tabpanel"
                aria-labelledby="cat-tab-experts"
                data-cat-panel="experts"
            >
                @if ($experts->isEmpty())
                    <x-category-tab-empty variant="experts" />
                @else
                    @php $decorMap = \App\Support\ExpertDecoration::assign($experts); @endphp
                    <div class="yk-category-expert-heading">
                        <div>
                            <h2>{{ $expertHeading }}</h2>
                            <p>{{ $expertLead }}</p>
                        </div>
                        <div class="yk-category-expert-filters" role="group" aria-label="Filter {{ $category['label'] }} experts" data-category-expert-filters>
                            <button type="button" class="yk-pro__pill is-active" data-expert-filter="all" aria-pressed="true">All</button>
                            @foreach ($expertFilters as $filter)
                                <button
                                    type="button"
                                    class="yk-pro__pill"
                                    data-expert-filter="{{ $filter['key'] }}"
                                    data-expert-filter-terms="{{ implode('|', $filter['terms']) }}"
                                    aria-pressed="false"
                                >{{ $filter['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                    <ul class="yk-pro__grid yk-category-expert-results" data-category-expert-results>
                        @foreach ($experts as $expert)
                            @php
                                $expertFilterText = \Illuminate\Support\Str::lower(implode(' ', array_filter(array_merge(
                                    [$expert['title'] ?? '', $expert['role'] ?? '', $expert['subtitle'] ?? ''],
                                    $expert['topics'] ?? $expert['chips'] ?? []
                                ))));
                            @endphp
                            <li data-expert-filter-card data-expert-filter-text="{{ $expertFilterText }}">
                                @include('frontend.sections.partials.pro-expert-card', ['expert' => $expert, 'decor' => $decorMap[$expert['id'] ?? null] ?? null])
                            </li>
                        @endforeach
                    </ul>
                    <p class="yk-category-expert-filter-empty" data-expert-filter-empty role="status" hidden>No experts match this filter.</p>
                @endif
            </div>
            @else
            <div
                id="cat-panel-programmes"
                class="yk-cat-detail__panel is-active"
                role="tabpanel"
                aria-labelledby="cat-tab-programmes"
                data-cat-panel="programmes"
            >
                @if (! $programmesEnabled)
                    <x-programmes-unavailable />
                @elseif ($programmes->isEmpty())
                    <x-category-tab-empty variant="programmes" />
                @else
                    <div class="yk-cat-programmes" data-category-programmes>
                        <div class="yk-cat-programmes__toolbar">
                            <div class="yk-cat-programmes__heading">
                                <h2>Programmes in {{ $category['label'] }}</h2>
                                <span class="yk-cat-programmes__count" data-programme-count>{{ $programmes->count() }}</span>
                            </div>
                            <div class="yk-cat-programmes__controls">
                                <label class="yk-cat-programmes__search">
                                    <span class="visually-hidden">Search programmes</span>
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/></svg>
                                    <input type="search" data-programme-search placeholder="Search programmes" autocomplete="off">
                                </label>
                                <div class="yk-cat-programmes__filters" role="group" aria-label="Programme format">
                                    <button type="button" class="yk-cat-programmes__filter is-active" data-programme-mode="all" aria-pressed="true">All</button>
                                    <button type="button" class="yk-cat-programmes__filter" data-programme-mode="online" aria-pressed="false">Online</button>
                                    <button type="button" class="yk-cat-programmes__filter" data-programme-mode="offline" aria-pressed="false">Offline</button>
                                </div>
                                <label class="yk-cat-programmes__sort">
                                    <span class="visually-hidden">Sort programmes</span>
                                    <select data-programme-sort>
                                        <option value="upcoming">Upcoming date</option>
                                        <option value="latest">Latest date</option>
                                        <option value="earliest">Earliest date</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                        <ul class="yk-prog-grid" data-programme-grid>
                            @foreach ($programmes as $programme)
                                <li>
                                    @include('frontend.sections.partials.programme-card', ['card' => $programme])
                                </li>
                            @endforeach
                        </ul>
                        <p class="yk-cat-programmes__filter-empty" data-programme-filter-empty role="status" hidden>No programmes match these filters.</p>
                    </div>
                @endif
            </div>
            @endif
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
(function () {
    var root = document.querySelector('[data-category-detail]');
    if (!root) return;

    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-cat-tab]'));
    var slug = root.getAttribute('data-category-slug') || '';

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            var name = tab.getAttribute('data-cat-tab') || 'experts';
            var url = new URL(window.location.href);
            if (url.searchParams.get('tab') === name) {
                return;
            }
            url.searchParams.set('tab', name);
            window.location.assign(url.toString());
        });
    });

    var filterBar = root.querySelector('[data-category-expert-filters]');
    var expertCards = Array.prototype.slice.call(root.querySelectorAll('[data-expert-filter-card]'));
    var filterEmptyState = root.querySelector('[data-expert-filter-empty]');
    if (filterBar && expertCards.length) {
        filterBar.addEventListener('click', function (event) {
            var button = event.target.closest('[data-expert-filter]');
            if (!button || !filterBar.contains(button)) return;

            var selected = button.getAttribute('data-expert-filter');
            var terms = (button.getAttribute('data-expert-filter-terms') || '')
                .toLowerCase()
                .split('|')
                .filter(Boolean);

            filterBar.querySelectorAll('[data-expert-filter]').forEach(function (filter) {
                var active = filter === button;
                filter.classList.toggle('is-active', active);
                filter.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            var visibleCount = 0;
            expertCards.forEach(function (card) {
                var content = card.getAttribute('data-expert-filter-text') || '';
                var visible = selected === 'all' || terms.some(function (term) {
                    return content.indexOf(term) !== -1;
                });
                card.hidden = !visible;
                if (visible) visibleCount++;
            });
            if (filterEmptyState) filterEmptyState.hidden = visibleCount > 0;
        });
    }

})();
</script>
@endpush
