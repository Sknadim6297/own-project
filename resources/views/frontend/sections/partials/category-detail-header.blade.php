{{--
    Shared header for Category Detail pages:
    back link, title, dynamic description, Tools / Experts / Programmes tabs.
--}}
@php
    $category = $category ?? [];
    $tabs = $tabs ?? [];
    $counts = $counts ?? [];
    $activeTab = $tab ?? 'tools';
    $backHref = $backHref ?? route('categories.index');
    $backLabel = $backLabel ?? 'All Categories';
    $label = trim((string) ($category['label'] ?? ''));
    $description = trim((string) ($category['description'] ?? $category['tagline'] ?? ''));
    if ($description !== '' && strcasecmp($description, $label) === 0) {
        $description = '';
    }

    $tabIcons = [
        'tools' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'experts' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'programmes' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    ];
@endphp

<header class="yk-cat-head" aria-labelledby="yk-cat-head-title">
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
                <x-yuktione.two-tone :text="$label" />
            </h1>
            @if ($description !== '')
                <p class="yk-cat-head__lead">{{ $description }}</p>
            @endif
        </div>

        @if (! empty($tabs))
            <div class="yk-cat-head__tabs" role="tablist" aria-label="{{ $label }} content">
                @foreach ($tabs as $key => $tabLabel)
                    @php
                        $isActive = $activeTab === $key;
                        $count = (int) ($counts[$key] ?? 0);
                        $icon = $tabIcons[$key] ?? $tabIcons['tools'];
                    @endphp
                    <button
                        type="button"
                        class="yk-cat-head__tab{{ $isActive ? ' is-active' : '' }}"
                        role="tab"
                        id="cat-tab-{{ $key }}"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        aria-controls="cat-panel-{{ $key }}"
                        data-cat-tab="{{ $key }}"
                        tabindex="{{ $isActive ? '0' : '-1' }}"
                    >
                        <span class="yk-cat-head__tab-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">{!! $icon !!}</svg>
                        </span>
                        <span class="yk-cat-head__tab-label">{{ $tabLabel }}</span>
                        <span class="yk-cat-head__count" aria-label="{{ $count }} items">{{ $count }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</header>
