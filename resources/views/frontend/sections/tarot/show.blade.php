@extends('layouts.layout')

@section('title', 'Saved Tarot Reading | YuktiOne')
@section('meta_description', 'Your saved Tarot Reflection reading.')
@section('body_class', 'yk-tarot-body')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
@php
    $cards = $reading['cards'] ?? [];
    $isThree = ($reading['spread_type'] ?? '') === 'three';
    $question = trim((string) ($reading['question'] ?? ''));
    $categoryLabel = (string) ($reading['category_label'] ?? '');
    $kick = $categoryLabel !== '' ? 'Your reading · '.$categoryLabel : 'Your reading';
    $headline = $question !== '' ? '“'.$question.'”' : 'General guidance';
    $cardBackUrl = asset('frontend/assets/img/tarot/card-back.svg');
@endphp
{{-- Saved reading uses the journey results layout (Step 9). --}}
<main class="yk-tarot yk-tools-ds yk-tarot--reveal yk-tarot--results yk-tarot--has-bar" data-yk-tools-ds data-yk-tarot data-tarot-saved-reading>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <div class="yk-tarot__top">
            <a class="yk-tarot__q-back" href="{{ route('tools.tarot.history') }}">← My readings</a>
            <div class="yk-tarot__tl">
                <a class="yk-tarot__tl-btn" href="{{ route('tools.tarot.library') }}">All 78 cards</a>
            </div>
        </div>

        <p class="yk-tarot__kick">{{ $kick }}
            @if (! empty($reading['saved_at']))
                · saved {{ $reading['saved_at']->timezone('Asia/Kolkata')->format('d M Y · g:i A') }}
            @endif
        </p>
        <h1 class="yk-tarot__h">{{ $headline }}</h1>

        @if (session('status'))
            <p class="yk-tarot__success" role="status">{{ session('status') }}</p>
        @endif

        <div class="yk-tarot__three{{ $isThree ? '' : ' is-one' }}">
            @foreach ($cards as $card)
                <div class="yk-tarot__rc{{ ! empty($card['is_reversed']) ? ' is-reversed' : '' }}">
                    <div class="yk-tarot__journey-flip is-static is-flipped on">
                        <div class="yk-tarot__journey-flip-in">
                            <div class="yk-tarot__journey-flip-fa" aria-hidden="true">
                                <div class="yk-tarot__back-c yk-tarot__back-c--fill">
                                    <img src="{{ $cardBackUrl }}" alt="" width="180" height="311" decoding="async">
                                </div>
                            </div>
                            <div class="yk-tarot__journey-flip-fb">
                                @include('frontend.sections.tarot.partials.card-frame', [
                                    'card' => $card,
                                    'width' => 180,
                                ])
                            </div>
                        </div>
                    </div>
                    <small>{{ $card['position_label'] ?? 'Card' }}</small>
                </div>
            @endforeach
        </div>

        @include('frontend.sections.tarot.partials.journey-results', [
            'reading' => $reading,
            'discovery' => $discovery ?? [],
        ])

        @if (! empty($reading['user_note']))
            <div class="yk-tarot__refl">
                <label>Your reflection</label>
                <p>{{ $reading['user_note'] }}</p>
            </div>
        @endif

        <p class="yk-tarot__note">{{ \App\Support\Tarot\TarotUi::resultsScreenNote() }}</p>
        <p class="yk-tarot__hint">This is your saved snapshot. Cards and insights are not redrawn.</p>
    </div>

    @include('frontend.sections.tarot.partials.action-bar', [
        'reading' => $reading,
        'discovery' => $discovery ?? [],
        'savedReadingId' => $model->id ?? true,
    ])
</main>
@endsection
