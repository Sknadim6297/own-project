@php
    $label = (string) ($label ?? $tool['name'] ?? '');
    $url = (string) ($url ?? $tool['url'] ?? '#');
    $icon = (string) ($icon ?? $tool['icon'] ?? 'leaf');
    $slug = (string) ($slug ?? $tool['slug'] ?? '');
    $cardImage = $card_image ?? $tool['card_image'] ?? null;
    // Saved admin card image when eligible; otherwise the original slug/icon illustration.
    $illustrationSrc = \App\Support\Tools\ToolIllustration::resolveSrc(
        is_string($cardImage) ? $cardImage : null,
        $slug,
        $icon
    );
@endphp
<a class="yk-tool-tile" href="{{ $url }}">
    <span class="yk-tool-tile__icon" aria-hidden="true">
        @if ($illustrationSrc)
            <img
                class="yk-tool-tile__illust"
                src="{{ $illustrationSrc }}"
                alt=""
                width="180"
                height="140"
                loading="lazy"
                decoding="async"
            >
        @else
            @include('frontend.sections.partials.tool-icon-svg', ['icon' => $icon])
        @endif
    </span>
    <span class="yk-tool-tile__label">{{ $label }}</span>
</a>
