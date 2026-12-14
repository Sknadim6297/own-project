@php
    /** Journey HTML .cf card face — scene artwork in the window, not a flat stub. */
    $name = (string) ($card['card_name'] ?? 'Tarot card');
    $number = (string) ($card['number'] ?? '');
    $isReversed = ! empty($card['is_reversed']);
    $imageUrl = \App\Support\Tarot\TarotUi::imageUrl($card['image_path'] ?? null);
    $keywords = trim((string) ($card['keywords'] ?? ''));
    $keywordList = $keywords !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $keywords))))
        : [];
    $nameHtml = str_contains($name, ' of ')
        ? str_replace(' of ', ' <em>of</em> ', e($name))
        : e($name);
    $width = $width ?? 180;
@endphp
<div
    class="yk-tarot__cf{{ $isReversed ? ' is-rev' : '' }}"
    style="--yk-cf-w: {{ (int) $width }}px"
    aria-hidden="true"
>
    <span class="yk-tarot__cf-pl" style="left:4%;top:3%"></span>
    <span class="yk-tarot__cf-pl" style="right:4%;top:3%"></span>
    <span class="yk-tarot__cf-pl" style="left:4%;bottom:3%"></span>
    <span class="yk-tarot__cf-pl" style="right:4%;bottom:3%"></span>
    <div class="yk-tarot__cf-n">{{ $number !== '' ? $number : '·' }}</div>
    <div class="yk-tarot__cf-win">
        @if($imageUrl)
            <img src="{{ $imageUrl }}" alt="" loading="lazy" decoding="async">
        @else
            <span class="yk-tarot__cf-win-fallback">{{ $name }}</span>
        @endif
    </div>
    <div class="yk-tarot__cf-nm">{!! $nameHtml !!}</div>
    <div class="yk-tarot__cf-kw">{{ implode(' · ', $keywordList) }}</div>
</div>
