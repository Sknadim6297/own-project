{{-- Cross-page Tools / Experts / Programmes tabs — shared yk-cat-head visuals --}}
@php
    $active = $active ?? 'tools';
    $counts = $counts ?? [];
    $only = $only ?? null;
    $programmesEnabled = (bool) config('yuktione.programmes_enabled');
    $sections = [
        'experts' => [
            'label' => 'Experts',
            'href' => route('professionals'),
            'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        ],
        'tools' => [
            'label' => 'Tools',
            'href' => route('tools.index'),
            'icon' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        ],
        'programmes' => [
            'label' => 'Programmes',
            'href' => $programmesEnabled ? route('programmes.index') : '#',
            'disabled' => ! $programmesEnabled,
            'icon' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        ],
    ];
    if (is_array($only) && $only !== []) {
        $filtered = [];
        foreach (array_keys($sections) as $key) {
            if (in_array($key, $only, true)) {
                $filtered[$key] = $sections[$key];
            }
        }
        $sections = $filtered;
    }
@endphp
<nav class="yk-cat-head__tabs" aria-label="Browse sections">
    @foreach ($sections as $key => $section)
        @php $isActive = $active === $key; @endphp
        @if (! empty($section['disabled']))
            <span class="yk-cat-head__tab is-disabled" aria-disabled="true">
                <span class="yk-cat-head__tab-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">{!! $section['icon'] !!}</svg>
                </span>
                <span class="yk-cat-head__tab-label">{{ $section['label'] }}</span>
                <em class="yk-cat-head__soon">Soon</em>
            </span>
        @else
            <a
                class="yk-cat-head__tab{{ $isActive ? ' is-active' : '' }}"
                href="{{ $section['href'] }}"
                @if ($isActive) aria-current="page" @endif
            >
                <span class="yk-cat-head__tab-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">{!! $section['icon'] !!}</svg>
                </span>
                <span class="yk-cat-head__tab-label">{{ $section['label'] }}</span>
                @if (isset($counts[$key]))
                    <span class="yk-cat-head__count">{{ $counts[$key] }}</span>
                @endif
            </a>
        @endif
    @endforeach
</nav>
