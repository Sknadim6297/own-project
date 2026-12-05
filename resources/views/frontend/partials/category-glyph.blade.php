@php
    $icon = $icon ?? 'career';
    $categoryIconSrc = $categoryIconSrc ?? app(\App\Support\CategoryIconResolver::class)->resolve(
        isset($categorySlug) ? (string) $categorySlug : null
    );
@endphp
@if ($categoryIconSrc)
    <img class="yk-category-icon-svg" src="{{ $categoryIconSrc }}" alt="" width="36" height="36" decoding="async">
@else
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($icon)
    @case('lotus')
        <path d="M12 20c-3-3.5-5-6.5-5-9a5 5 0 0 1 10 0c0 2.5-2 5.5-5 9Z"/><path d="M7 11c-2 .5-3.5 2-3.5 4S6 18 8 18"/><path d="M17 11c2 .5 3.5 2 3.5 4S18 18 16 18"/>
        @break
    @case('nutrition')
        <path d="M12 3c2 3 3 5 3 7a3 3 0 1 1-6 0c0-2 1-4 3-7Z"/><path d="M12 10v11"/><path d="M8 21h8"/>
        @break
    @case('fitness')
        <path d="M6 9v6M18 9v6M9 7v10M15 7v10M6 12h3M15 12h3"/>
        @break
    @case('moon')
        <path d="M20 14.5A7.5 7.5 0 1 1 9.5 4 6 6 0 0 0 20 14.5Z"/>
        @break
    @case('tarot')
        <rect x="6" y="3" width="12" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>
        @break
    @case('chart')
        <path d="M4 19V5M4 19h16"/><path d="M8 15v-4M12 15V8M16 15v-6"/>
        @break
    @case('coins')
        <ellipse cx="12" cy="7" rx="6" ry="3"/><path d="M6 7v4c0 1.7 2.7 3 6 3s6-1.3 6-3V7"/><path d="M6 11v4c0 1.7 2.7 3 6 3s6-1.3 6-3v-4"/>
        @break
    @case('finance')
        <path d="M12 3v18M17 7H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
        @break
    @case('career')
    @case('briefcase')
        <rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M3 12h18"/>
        @break
    @case('leaf')
        <path d="M12 3c2 3 3 5 3 7a3 3 0 1 1-6 0c0-2 1-4 3-7Z"/><path d="M12 10v11"/>
        @break
    @default
        <path d="M4 19V5M4 19h16"/><path d="M8 16l3-5 3 3 4-7"/>
@endswitch
</svg>
@endif
