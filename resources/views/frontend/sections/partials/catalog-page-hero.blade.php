{{--
    Shared catalogue page header (Tools / Experts / Programmes).
    Optional $sectionNav + $sectionCounts render the cross-page section tabs.
--}}
@php
    $backHref = $backHref ?? route('categories.index');
    $backLabel = $backLabel ?? 'All Categories';
    $title = $title ?? '';
    $lead = $lead ?? '';
    $sectionNav = $sectionNav ?? null;
    $sectionCounts = $sectionCounts ?? [];
    $sectionNavOnly = $sectionNavOnly ?? null;
@endphp
<header class="yk-cat-head" @if ($title !== '') aria-labelledby="yk-cat-head-title" @endif>
    <div class="yk-cat-detail__wrap">
        <a class="yk-cat-head__back" href="{{ $backHref }}">
            <span class="yk-cat-head__back-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false">
                    <path d="M19 12H5"/>
                    <path d="m12 19-7-7 7-7"/>
                </svg>
            </span>
            <span>{{ $backLabel }}</span>
        </a>

        <div class="yk-cat-head__intro">
            <h1 id="yk-cat-head-title" class="yk-cat-head__title">
                <x-yuktione.two-tone :text="$title" />
            </h1>
            @if ($lead !== '')
                <p class="yk-cat-head__lead">{{ $lead }}</p>
            @endif
        </div>

        @if ($sectionNav)
            @include('frontend.sections.partials.catalog-section-nav', [
                'active' => $sectionNav,
                'counts' => $sectionCounts,
                'only' => $sectionNavOnly,
            ])
        @endif
    </div>
</header>
