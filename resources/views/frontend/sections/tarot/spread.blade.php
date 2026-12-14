@extends('layouts.layout')

@section('title', 'How many cards? | Tarot Reflection')
@section('meta_description', 'Choose a one-card or three-card Tarot spread for your reflection.')
@section('body_class', 'yk-tarot-body')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
{{-- Journey HTML s3 — spread selection. --}}
<main class="yk-tarot yk-tools-ds yk-tarot--spread" data-yk-tools-ds data-yk-tarot data-yk-tarot-spread>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <a class="yk-tarot__q-back" href="{{ route('tools.tarot.question') }}">← Back</a>

        <div class="yk-tarot__dots" aria-hidden="true">
            <i class="on"></i><i class="on"></i><i class="on"></i><i></i>
        </div>
        <p class="yk-tarot__kick">Step 3 of 4</p>
        <h1 class="yk-tarot__h">How many cards?</h1>
        <p class="yk-tarot__sub">Pick a quick answer or a deeper look.</p>

        @if ($errors->any())
            <p class="yk-tarot__error" role="alert">{{ $errors->first() }}</p>
        @endif

        <form method="post" action="{{ route('tools.tarot.spread.store') }}" class="yk-tarot__form yk-tarot__form--flush" data-tarot-spread-form data-tarot-once>
            @csrf

            <div class="yk-tarot__sp" role="radiogroup" aria-label="Spread size">
                @foreach ($spreads as $key => $spread)
                    @php
                        $isSelected = $selected === $key;
                        $count = (int) $spread['count'];
                    @endphp
                    <label class="yk-tarot__so @if ($isSelected) is-selected @endif">
                        <input
                            type="radio"
                            name="spread_type"
                            value="{{ $key }}"
                            @checked($isSelected)
                            required
                            class="visually-hidden"
                        >
                        <div class="yk-tarot__minis" aria-hidden="true">
                            @for ($i = 0; $i < $count; $i++)
                                <span class="yk-tarot__mini-back">
                                    <img src="{{ $cardBackUrl }}" alt="" width="48" height="84" decoding="async">
                                </span>
                            @endfor
                        </div>
                        <b>{{ $spread['journey_title'] ?? $spread['label'] }}</b>
                        <span>{{ $spread['journey_sub'] ?? $spread['subtitle'] }}</span>
                    </label>
                @endforeach
            </div>

            <div class="yk-tarot__tog">
                <button
                    type="button"
                    class="yk-tarot__sw"
                    id="tarot-reversed-toggle"
                    aria-pressed="{{ $reversedEnabled ? 'true' : 'false' }}"
                    aria-label="Include reversed cards"
                    data-tarot-rev-toggle
                ></button>
                <input type="hidden" name="reversed_enabled" value="{{ $reversedEnabled ? '1' : '0' }}" data-tarot-rev-input>
                <div>
                    <b>Include reversed cards</b>
                    <div class="yk-tarot__tog-hint">Cards can land upside down for a softer, inward meaning</div>
                </div>
            </div>

            <button class="yk-tarot__q-btn" type="submit">Shuffle the deck</button>
        </form>

        <p class="yk-tarot__note">For personal reflection only. Cards don't predict the future or what others think.</p>
    </div>
</main>
@endsection
