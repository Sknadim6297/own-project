@extends('layouts.layout')

@section('title', 'Food Catalogue | Calorie & Nutrition Tracker | YuktiOne')
@section('meta_description', 'Browse the YuktiOne food catalogue by name, regional alias, category, or preparation.')
@section('body_class', 'yk-nut-body')

@section('content')
@php
    $catalogueReady = ($catalogueCount ?? 0) > 0;
    $mealLabel = \App\Support\Nutrition\NutritionCatalog::MEAL_TYPES[$meal] ?? ($meal ?: 'Meal');
    $fmtMacro = static function ($v) {
        if ($v === null) {
            return '—';
        }

        return rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.') ?: '0';
    };
    $filtersActive = $filtersActive ?? ($q !== '' || filled($category) || filled($state));
@endphp
<main class="yk-nut yk-tools-ds" data-yk-tools-ds data-yk-nut>
    <div class="yk-nut__wrap yk-nut__wrap--wide">
        @include('frontend.sections.partials.tool-back-to-tools')
        <section class="yk-nut__card" aria-labelledby="nut-search-heading">
            <p class="yk-nut__badge">Food Catalogue · {{ $mealLabel }}</p>
            <h1 id="nut-search-heading">Food Catalogue</h1>
            <p class="yk-nut__lead">Search published reference foods by name or regional alias. Values are estimates and vary with preparation and serving size.</p>

            @include('frontend.sections.nutrition.partials.catalogue-gate', [
                'catalogueCount' => $catalogueCount ?? 0,
                'importWorkbooksMissing' => $importWorkbooksMissing ?? false,
            ])

            <form method="get" action="{{ route('tools.nutrition.search') }}" class="yk-nut__search-form" data-nut-search>
                <input type="hidden" name="meal" value="{{ $meal }}">
                <div class="yk-nut__search-grid">
                    <div class="yk-nut__field">
                        <label for="q">Search foods</label>
                        <input id="q" type="search" name="q" value="{{ $q }}" placeholder="e.g. rice, bhat, dal, dahi" maxlength="120" autocomplete="off">
                    </div>
                    <div class="yk-nut__field">
                        <label for="category">Category</label>
                        <select id="category" name="category">
                            <option value="">All categories</option>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}" @selected((string) $category === (string) $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="yk-nut__field">
                        <label for="state">Preparation</label>
                        <select id="state" name="state">
                            <option value="">Any</option>
                            @foreach ($states as $key => $label)
                                <option value="{{ $key }}" @selected($state === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @if ($categories->isNotEmpty())
                    <div class="yk-nut__chips" role="group" aria-label="Category filters">
                        <a class="yk-nut__chip @if (! $category) is-active @endif" href="{{ route('tools.nutrition.search', array_filter(['meal' => $meal, 'q' => $q ?: null, 'state' => $state ?: null])) }}">All</a>
                        @foreach ($categories as $cat)
                            <a class="yk-nut__chip @if ((string) $category === (string) $cat->id) is-active @endif" href="{{ route('tools.nutrition.search', array_filter(['meal' => $meal, 'q' => $q ?: null, 'category' => $cat->id, 'state' => $state ?: null])) }}">{{ $cat->name }}</a>
                        @endforeach
                    </div>
                @endif

                <div class="yk-nut__actions" style="margin-top:0.25rem;">
                    <button class="yk-nut__btn" type="submit">Search</button>
                    @if ($filtersActive)
                        <a class="yk-nut__btn-secondary" href="{{ route('tools.nutrition.search', ['meal' => $meal]) }}">Clear filters</a>
                    @endif
                    <a class="yk-nut__btn-secondary" href="{{ route('tools.nutrition') }}">Dashboard</a>
                </div>
            </form>

            @if ($catalogueReady)
                <p class="yk-nut__meta yk-nut__count" style="margin-top:1rem;">
                    @if ($foods->total() === 0)
                        0 foods match
                    @else
                        Showing {{ $foods->firstItem() }}–{{ $foods->lastItem() }} of {{ $foods->total() }} foods
                    @endif
                </p>
            @endif

            @if ($foods->isEmpty())
                <div class="yk-nut__empty" role="status" style="margin-top:1rem;">
                    @if (! $catalogueReady)
                        No matching foods in the catalogue. The catalogue may still be empty pending import review.
                    @elseif ($filtersActive)
                        No matching foods for these filters. Try another name, alias, or clear filters.
                    @else
                        No published foods available.
                    @endif
                </div>
            @else
                <ul class="yk-nut__list yk-nut__list--foods" style="margin-top:1rem;">
                    @foreach ($foods as $food)
                        @php $aliases = $food->alternativeNameList(); @endphp
                        <li>
                            <div>
                                <strong>{{ $food->name }}</strong>
                                @if ($food->brand)
                                    <div class="yk-nut__meta">{{ $food->brand }}@if ($food->variant) · {{ $food->variant }} @endif</div>
                                @elseif ($food->variant)
                                    <div class="yk-nut__meta">{{ $food->variant }}</div>
                                @endif
                                @if ($aliases !== [])
                                    <div class="yk-nut__meta">Also: {{ implode(', ', $aliases) }}</div>
                                @endif
                                <div class="yk-nut__meta">
                                    {{ $states[$food->preparation_state] ?? $food->preparation_state }}
                                    @if ($food->category) · {{ $food->category->name }} @endif
                                    · {{ \App\Support\Nutrition\NutritionCatalog::REFERENCE_BASES[$food->reference_basis] ?? $food->reference_basis }}
                                </div>
                                <div class="yk-nut__macros" aria-label="Reference nutrients">
                                    <span><strong>{{ $fmtMacro($food->calories_kcal) }}</strong> kcal</span>
                                    <span><strong>{{ $fmtMacro($food->protein_g) }}</strong> P</span>
                                    <span><strong>{{ $fmtMacro($food->carbs_g) }}</strong> C</span>
                                    <span><strong>{{ $fmtMacro($food->fat_g) }}</strong> F</span>
                                </div>
                                <span @class(['yk-nut__pill', 'is-verified' => $food->verification_status === 'verified'])>
                                    {{ $food->verification_status === 'verified' ? 'Verified' : 'Unverified' }}
                                </span>
                            </div>
                            <a class="yk-nut__btn-secondary" href="{{ route('tools.nutrition.portion', ['food' => $food, 'meal' => $meal]) }}">View details</a>
                        </li>
                    @endforeach
                </ul>
                <div class="yk-pagination-wrap">
                    {{ $foods->withQueryString()->links('pagination.yuktione', ['ariaLabel' => 'Food search pages']) }}
                </div>
            @endif

            @unless ($authenticated)
                <p class="yk-nut__note">Browse as a guest. Logging requires sign-in.</p>
            @endunless
        </section>
    </div>
</main>
@endsection
