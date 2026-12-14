@extends('layouts.layout')

@section('title', 'Shuffle & Draw | Tarot Reflection')
@section('meta_description', 'Shuffle the deck, then choose a facedown card for your Tarot Reflection.')
@section('body_class', 'yk-tarot-body')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
@php
    $showShuffle = (int) ($fan['picked'] ?? 0) === 0 && ! $complete;
@endphp
{{-- Journey HTML s4 — shuffle, then full 78-card fan (opaque tokens only). --}}
<main
    class="yk-tarot yk-tools-ds yk-tarot--draw"
    data-yk-tools-ds
    data-yk-tarot
    data-yk-tarot-draw
    data-yk-tarot-shuffle-once="{{ $showShuffle ? '1' : '0' }}"
>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <a class="yk-tarot__q-back" href="{{ route('tools.tarot.spread') }}">← Back</a>

        <div class="yk-tarot__dots" aria-hidden="true">
            <i class="on"></i><i class="on"></i><i class="on"></i><i class="on"></i>
        </div>
        <p class="yk-tarot__kick">Step 4 of 4</p>

        <div
            class="yk-tarot__shuffle"
            data-tarot-shuffle-phase
            @if (!$showShuffle) hidden @endif
            aria-live="polite"
        >
            <h1 class="yk-tarot__h">Shuffling…</h1>
            <p class="yk-tarot__sub">Take a breath and think of your question.</p>
            <div class="yk-tarot__stack" data-tarot-stack aria-hidden="true">
                @for ($i = 0; $i < 5; $i++)
                    <div
                        class="yk-tarot__back-c"
                        data-tarot-stack-card
                        style="transform: rotate({{ ($i - 2) * 4 }}deg)"
                    >
                        <img src="{{ $cardBackUrl }}" alt="" width="110" height="190" decoding="async">
                    </div>
                @endfor
            </div>
        </div>

        <div
            class="yk-tarot__draw-phase"
            data-tarot-draw-phase
            @if ($showShuffle) hidden @endif
        >
            <h1 class="yk-tarot__h">{{ $drawHeading }}</h1>
            <p class="yk-tarot__sub">{{ $drawSub }}</p>

            @if ($errors->any())
                <p class="yk-tarot__error" role="alert">{{ $errors->first() }}</p>
            @endif

            <div class="yk-tarot__slots" aria-label="Selected card slots">
                @foreach ($fan['positions'] as $index => $position)
                    @php
                        $filled = $index < $picked;
                        $isCurrent = ! $complete && $index === $picked;
                    @endphp
                    <div class="yk-tarot__slot">
                        <div class="yk-tarot__slot-box @if ($filled) is-fill @endif">
                            @if ($filled)
                                <span class="yk-tarot__slot-back">
                                    <img src="{{ $cardBackUrl }}" alt="" width="92" height="159" decoding="async">
                                </span>
                            @elseif ($isCurrent)
                                Tap a card
                            @endif
                        </div>
                        {{ $position['label'] }}
                    </div>
                @endforeach
            </div>

            <form
                method="post"
                action="{{ route('tools.tarot.draw.pick') }}"
                class="yk-tarot__fan-form"
                data-tarot-fan-form
                data-tarot-draw-once
                @if ($complete) aria-disabled="true" @endif
            >
                @csrf
                <input type="hidden" name="draw_nonce" value="{{ $fan['nonce'] }}">

                <div class="yk-tarot__fanwrap">
                    <div
                        class="yk-tarot__journey-fan"
                        role="list"
                        aria-label="All 78 facedown cards. Identities stay hidden until reveal."
                    >
                        @foreach ($fan['tokens'] as $index => $token)
                            @php $already = in_array($token, $fan['selected_tokens'], true); @endphp
                            @if ($already)
                                <span
                                    class="yk-tarot__fc is-gone"
                                    role="listitem"
                                    aria-hidden="true"
                                    style="transform: rotate({{ ($index - 39) * 0.5 }}deg)"
                                >
                                    <span class="yk-tarot__fc-back">
                                        <img src="{{ $cardBackUrl }}" alt="" width="62" height="107" decoding="async" loading="lazy">
                                    </span>
                                </span>
                            @else
                                <button
                                    class="yk-tarot__fc"
                                    type="submit"
                                    name="slot_token"
                                    value="{{ $token }}"
                                    role="listitem"
                                    aria-label="Card {{ $index + 1 }} of 78"
                                    style="transform: rotate({{ ($index - 39) * 0.5 }}deg)"
                                    @disabled($complete)
                                >
                                    <span class="yk-tarot__fc-back" aria-hidden="true">
                                        <img src="{{ $cardBackUrl }}" alt="" width="62" height="107" decoding="async" loading="lazy">
                                    </span>
                                </button>
                            @endif
                        @endforeach
                    </div>
                </div>
            </form>

            <p class="yk-tarot__fan-hint" data-tarot-fan-hint>
                @if ($complete)
                    Your cards are chosen
                @else
                    All 78 cards · swipe and tap one that feels right
                @endif
            </p>

            <div class="yk-tarot__fan-reveal-row">
                @if ($complete)
                    <a class="yk-tarot__q-btn" href="{{ route('tools.tarot.reveal') }}">Reveal my cards</a>
                @endif
            </div>
        </div>

        <p class="yk-tarot__note">For personal reflection only. Cards don't predict the future or what others think.</p>
    </div>
</main>
@endsection
