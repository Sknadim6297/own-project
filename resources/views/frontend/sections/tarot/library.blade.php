@extends('layouts.layout')

@section('title', 'The deck · 78 cards | Tarot Reflection')
@section('meta_description', 'Browse all 78 YuktiOne Tarot Reflection cards.')
@section('body_class', 'yk-tarot-body')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
{{-- Journey HTML s6 — All 78 cards library. Does not touch draft deck order. --}}
<main class="yk-tarot yk-tools-ds yk-tarot--library" data-yk-tools-ds data-yk-tarot data-tarot-library>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <a class="yk-tarot__q-back" href="{{ $backUrl }}">← Back</a>
        <h1 class="yk-tarot__h">The deck · 78 cards</h1>
        <p class="yk-tarot__sub">22 Major Arcana and 4 suits of 14. Tap a card to see its meaning.</p>

        <div class="yk-tarot__filt" id="tarot-filt" role="toolbar" aria-label="Filter cards">
            @foreach ($filters as $filter)
                <button
                    type="button"
                    data-tarot-filter="{{ $filter }}"
                    aria-pressed="{{ $filter === 'All' ? 'true' : 'false' }}"
                >{{ $filter === 'Major' ? 'Major Arcana' : $filter }}{{ $filter === 'All' ? ' (78)' : '' }}</button>
            @endforeach
        </div>

        <div class="yk-tarot__dgrid" id="tarot-dgrid">
            @foreach ($cards as $card)
                @php
                    $frameCard = [
                        'card_name' => $card['name'],
                        'number' => $card['number'],
                        'keywords' => implode(', ', $card['keywords']),
                        'image_path' => $card['image_path'],
                        'is_reversed' => false,
                    ];
                @endphp
                <button
                    type="button"
                    class="yk-tarot__dgrid-btn"
                    data-tarot-lib-card
                    data-suit="{{ $card['suit'] }}"
                    data-name="{{ $card['name'] }}"
                    data-line="{{ $card['line'] }}"
                    data-suit-label="{{ $card['suit_label'] }}"
                    data-keywords="{{ e(implode('|', $card['keywords'])) }}"
                    data-image="{{ \App\Support\Tarot\TarotUi::imageUrl($card['image_path']) }}"
                    data-number="{{ $card['number'] }}"
                    aria-label="{{ $card['name'] }}"
                >
                    @include('frontend.sections.tarot.partials.card-frame', [
                        'card' => $frameCard,
                        'width' => 130,
                    ])
                </button>
            @endforeach
        </div>

        <p class="yk-tarot__note">{{ \App\Support\Tarot\TarotUi::resultsScreenNote() }}</p>
    </div>
</main>

<div class="yk-tarot__modal" id="tarot-lib-modal" hidden>
    <div class="yk-tarot__mb" role="dialog" aria-modal="true" aria-labelledby="tarot-lib-modal-title">
        <button type="button" class="yk-tarot__mb-x" id="tarot-lib-modal-close" aria-label="Close">×</button>
        <div id="tarot-lib-modal-card"></div>
        <div class="yk-tarot__mb-t">
            <h2 id="tarot-lib-modal-title"></h2>
            <div class="yk-tarot__chips" id="tarot-lib-modal-chips"></div>
            <p id="tarot-lib-modal-line"></p>
            <p class="yk-tarot__mb-suit" id="tarot-lib-modal-suit"></p>
        </div>
    </div>
</div>
@endsection
