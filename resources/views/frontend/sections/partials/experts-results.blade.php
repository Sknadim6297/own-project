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

    $filtering = ($filters['q'] ?? '') !== ''
        || ($filters['category'] ?? '') !== ''
        || ($filters['specialization'] ?? '') !== ''
        || ($filters['service'] ?? '') !== ''
        || ($filters['experience'] ?? '') !== ''
        || ($filters['price'] ?? []) !== []
        || ($filters['rating'] ?? []) !== []
        || ($filters['availability'] ?? []) !== [];
    $clearFiltersUrl = $link([], ['q', 'category', 'specialization', 'service', 'sub_service', 'experience', 'price', 'rating', 'availability', 'sort']);
    $specializationLabel = $categories[$filters['specialization'] ?? '']['label']
        ?? $categories[$filters['category'] ?? '']['label']
        ?? (\App\Services\ExploreCatalog::CATEGORIES[$filters['category'] ?? '']['label'] ?? null)
        ?? 'category';
    $searching = ($filters['q'] ?? '') !== '';
@endphp

@if ($filtering)
    <div class="yk-pro__toolbar">
        <div class="yk-pro__count" aria-live="polite">
            <span class="yk-pro__count-num">{{ number_format($items->total()) }}</span>
            <span class="yk-pro__count-label">{{ $items->total() === 1 ? 'Expert' : 'Experts' }} found</span>
            <span class="yk-pro__count-hint">· {{ $searching ? 'Matching your search' : 'Showing filtered results' }}</span>
        </div>
        <a class="yk-pro__clear" href="{{ $clearFiltersUrl }}" data-experts-clear-filters>Clear filters</a>
    </div>
@endif
@if ($items->isEmpty())
    <div class="yk-experts__empty" role="status">
        <div class="yk-experts__empty-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0"/><path d="M16 8h5M18.5 5.5v5"/></svg>
        </div>
        @if ($searching)
            <h2>No matching results found</h2>
            <p>No accepted experts match that name prefix. Try fewer characters or clear the search.</p>
            <div class="yk-experts__empty-actions">
                <button type="button" class="yk-xcard__btn yk-xcard__btn--solid" data-experts-clear-search>Clear search</button>
                @if (($filters['category'] ?? '') !== '' || ($filters['specialization'] ?? '') !== '')
                    <a class="yk-xcard__btn yk-xcard__btn--ghost" href="{{ $link([], ['experience', 'q', 'service', 'sub_service', 'price', 'rating', 'availability']) }}">Keep {{ $specializationLabel }}</a>
                @endif
            </div>
        @elseif ($filtering)
            <h2>No matching experts</h2>
            <p>No accepted experts currently match these filters. Try another category or clear filters to browse everyone.</p>
            <div class="yk-experts__empty-actions">
                <a class="yk-xcard__btn yk-xcard__btn--solid" href="{{ $clearFiltersUrl }}">View all experts</a>
                @if (($filters['category'] ?? '') !== '' || ($filters['specialization'] ?? '') !== '')
                    <a class="yk-xcard__btn yk-xcard__btn--ghost" href="{{ $link([], ['experience', 'q', 'service', 'sub_service', 'price', 'rating', 'availability']) }}">Keep {{ $specializationLabel }}</a>
                @endif
            </div>
        @else
            <h2>No experts listed yet</h2>
            <p>When professionals are accepted and active, they will appear here.</p>
        @endif
    </div>
@else
    <ul class="yk-pro__grid">
        @foreach ($items as $card)
            <li>@include('frontend.sections.partials.pro-expert-card', ['expert' => $card])</li>
        @endforeach
    </ul>

    <div class="yk-pagination-wrap">
        {{ $items->appends(request()->query())->links('pagination.yuktione', [
            'ariaLabel' => 'Expert pages',
            'linkAttributes' => ['data-experts-page' => true],
        ]) }}
    </div>
@endif
