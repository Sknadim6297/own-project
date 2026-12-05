@php
    $label = (string) ($label ?? $tool['name'] ?? '');
    $url = (string) ($url ?? $tool['url'] ?? '#');
    $icon = (string) ($icon ?? $tool['icon'] ?? 'leaf');
    $slug = (string) ($slug ?? $tool['slug'] ?? '');
    $categorySlug = (string) ($category_slug ?? '');
    $cardImage = $card_image ?? $tool['card_image'] ?? null;
    // Saved admin card image when eligible; otherwise the original slug/icon illustration.
    $illustrationSrc = \App\Support\Tools\ToolIllustration::resolveSrc(
        is_string($cardImage) ? $cardImage : null,
        $slug,
        $icon
    );
    $categoryIconSrc = $illustrationSrc === null
        ? app(\App\Support\CategoryIconResolver::class)->resolve($categorySlug)
        : null;
@endphp
<a class="yk-tool-tile" href="{{ $url }}">
    <span class="yk-tool-tile__icon{{ $categoryIconSrc ? ' category-icon-circle' : '' }}" aria-hidden="true">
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
        @elseif ($categoryIconSrc)
            @include('frontend.partials.category-glyph', [
                'icon' => $icon,
                'categorySlug' => $categorySlug,
                'categoryIconSrc' => $categoryIconSrc,
            ])
        @else
            @include('frontend.sections.partials.tool-icon-svg', ['icon' => $icon])
        @endif
    </span>
    <span class="yk-tool-tile__label">{{ $label }}</span>
</a>
