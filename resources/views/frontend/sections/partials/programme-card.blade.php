@php
    $card = $card ?? [];
    $title = (string) ($card['title'] ?? '');
    $url = (string) ($card['url'] ?? '#');
    $image = $card['image'] ?? null;
    $excerpt = trim((string) ($card['excerpt'] ?? ''));
@endphp
<article
    class="yk-prog-card"
    data-programme-card
    data-search="{{ $card['search'] ?? \Illuminate\Support\Str::lower($title.' '.$excerpt) }}"
    data-mode="{{ $card['mode'] ?? '' }}"
    data-status="{{ $card['status'] ?? '' }}"
    data-date="{{ $card['date_sort'] ?? '' }}"
>
    <a class="yk-prog-card__media" href="{{ $url }}" aria-label="View programme: {{ $title }}">
        @if ($image)
            <img src="{{ $image }}" alt="" width="640" height="400" loading="lazy" decoding="async" data-programme-card-image>
        @endif
        <span class="yk-prog-card__fallback" aria-hidden="true" @if ($image) hidden @endif>Programme image unavailable</span>
        @if (! empty($card['status_label']))
            <span class="yk-prog-card__status{{ ($card['status'] ?? '') === 'past' ? ' is-past' : '' }}">{{ $card['status_label'] }}</span>
        @endif
    </a>
    <div class="yk-prog-card__body">
        <h3 class="yk-prog-card__title"><a href="{{ $url }}">{{ $title }}</a></h3>
        @if ($excerpt !== '')
            <p class="yk-prog-card__excerpt">{{ $excerpt }}</p>
        @endif
        <ul class="yk-prog-card__meta">
            @if (! empty($card['date_label']))
                <li>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    <span>{{ $card['date_label'] }}</span>
                </li>
            @endif
            @if (! empty($card['time_label']))
                <li>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/></svg>
                    <span>{{ $card['time_label'] }}</span>
                </li>
            @endif
            @if (! empty($card['mode_label']))
                <li>
                    <span class="yk-prog-card__mode">{{ $card['mode_label'] }}</span>
                </li>
            @endif
            @if (! empty($card['venue']))
                <li>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.2"/></svg>
                    <span>{{ $card['venue'] }}</span>
                </li>
            @endif
        </ul>
        <div class="yk-prog-card__footer">
            <strong class="yk-prog-card__price">{{ $card['price_label'] ?? '' }}</strong>
            <a class="yk-prog-card__cta" href="{{ $url }}">
                View Programme
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
        </div>
    </div>
</article>
