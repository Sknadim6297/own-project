@extends('layouts.layout')

@section('title', ($editing ? 'Edit gratitude entry' : 'Gratitude Journal').' | YuktiOne')
@section('meta_description', 'Pause. Reflect. Appreciate. A private three-card gratitude journal.')
@section('body_class', 'yk-gratitude-body')

@php
    $lockSvg = '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2zm-7-2a2 2 0 0 1 4 0v2h-4V7z"/></svg>';
@endphp

@section('content')
<main class="yk-gratitude yk-tools-ds yk-tool-shell" data-yk-tools-ds data-yk-gratitude data-yk-tool-shell="1">
    <div class="yk-gratitude__wrap yk-gratitude__wrap--write">
        <div class="yk-gratitude__topbar">
            @if ($editing)
                <a class="yk-gratitude__back" href="{{ $backUrl }}">
                    <span aria-hidden="true">←</span> Back
                </a>
            @else
                <a class="yk-gratitude__back" href="{{ route('tools.index') }}">
                    <span aria-hidden="true">←</span> Back to Tools
                </a>
            @endif
            @if (!$editing && $open)
                <a class="yk-gratitude__history-link" href="{{ route('tools.psychology.gratitude.history') }}">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 5.5A1.5 1.5 0 0 1 3.5 4H10a2 2 0 0 1 2 2v14a2 2 0 0 0-2-2H3.5A1.5 1.5 0 0 1 2 16.5v-11z"/><path d="M22 5.5A1.5 1.5 0 0 0 20.5 4H14a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h6.5a1.5 1.5 0 0 0 1.5-1.5v-11z"/></svg>
                    My entries
                </a>
            @endif
        </div>

        @if (!$open)
            <section class="yk-gratitude__closed yk-gratitude__panel" aria-labelledby="gratitude-closed-heading">
                <p class="yk-gratitude__badge">{{ $editing ? 'Private entry' : 'Free tool' }}</p>
                <h1 id="gratitude-closed-heading"><x-yuktione.two-tone :text="$heading" /></h1>
                <p>{{ $editing ? 'Editing is unavailable right now.' : 'This journal is unavailable right now.' }}</p>
            </section>
        @else
            <form
                class="yk-gratitude__form yk-gratitude__panel yk-gratitude__panel--write"
                method="post"
                action="{{ $formAction }}"
                data-gratitude-form
                data-answer-max="{{ $answerMax }}"
                data-min-answered="{{ $minAnswered }}"
            >
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <header class="yk-gratitude__hero yk-gratitude__hero--compact" data-yk-tool-compact-header>
                    <div class="yk-gratitude__hero-main">
                        <span class="yk-gratitude__hero-icon" aria-hidden="true">
                            <x-yk-icon name="heart" class="yk-icon--lg" />
                        </span>
                        <div class="yk-gratitude__hero-text">
                            <p class="yk-gratitude__badge">{{ $editing ? 'Private entry' : 'Free tool' }}</p>
                            <h1><x-yuktione.two-tone :text="$heading" /></h1>
                            <p class="yk-gratitude__lead" data-yk-tool-page-lead>{{ $lead }}</p>
                        </div>
                    </div>
                </header>

                @if ($showDate)
                    <p class="yk-gratitude__date"><time datetime="{{ now(\App\Services\GratitudeJournal::TIMEZONE)->toDateString() }}">{{ $today }}</time></p>
                    <h2 class="yk-gratitude__prompt"><x-yuktione.two-tone text="What are you grateful for today?" /></h2>
                    <p class="yk-gratitude__support">Fill in whichever cards you like. Skip the rest.</p>
                @endif

                <p class="yk-gratitude__private" role="status">{!! $lockSvg !!} Private · Only you can see this entry</p>

                @if ($errors->any())
                    <p class="yk-gratitude__error" role="alert" data-gratitude-error>{{ $errors->first() }}</p>
                @else
                    <p class="yk-gratitude__error" role="alert" data-gratitude-error hidden></p>
                @endif

                <div
                    class="yk-gratitude-steps"
                    data-gratitude-steps
                    data-gratitude-carousel
                    aria-label="Gratitude cards"
                >
                    <p class="yk-gratitude-carousel__status" data-gratitude-status aria-live="polite">Card 1 of {{ count($cards) }}</p>
                    <div class="yk-gratitude-steps__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ count($cards) > 0 ? (int) round(100 / count($cards)) : 0 }}" aria-label="Card progress">
                        <span data-gratitude-progress style="width: {{ count($cards) > 0 ? (int) round(100 / count($cards)) : 0 }}%"></span>
                    </div>

                    <ol class="yk-gratitude-steps__list">
                        @foreach ($cards as $index => $card)
                            @php
                                $value = old('answers.'.$card['key'], $answers[$card['key']] ?? '');
                            @endphp
                            <li
                                class="yk-gratitude-card @if ($index === 0) is-active @endif"
                                data-gratitude-card
                                data-card-index="{{ $index }}"
                                aria-hidden="{{ $index === 0 ? 'false' : 'true' }}"
                                @if ($index !== 0) hidden @endif
                            >
                                <p class="yk-gratitude-card__eyebrow">Card {{ $index + 1 }} of {{ count($cards) }}</p>
                                <h3 class="yk-gratitude-card__title">{{ $card['label'] }}</h3>
                                @if ($card['hint'])
                                    <p class="yk-gratitude-card__hint">{{ $card['hint'] }}</p>
                                @endif
                                <label class="yk-gratitude-card__label" for="gratitude-answer-{{ $card['key'] }}">
                                    {{ $card['question'] ?? $card['label'] }}
                                </label>
                                <textarea
                                    id="gratitude-answer-{{ $card['key'] }}"
                                    class="yk-gratitude-card__input"
                                    name="answers[{{ $card['key'] }}]"
                                    rows="5"
                                    maxlength="{{ $answerMax }}"
                                    placeholder="Write a few words…"
                                    data-gratitude-answer
                                    data-card-key="{{ $card['key'] }}"
                                >{{ $value }}</textarea>
                                <p class="yk-gratitude-card__count">
                                    <span data-gratitude-count>{{ mb_strlen((string) $value) }}</span> / {{ number_format($answerMax) }}
                                </p>
                            </li>
                        @endforeach
                    </ol>

                    <div class="yk-gratitude-dots" role="tablist" aria-label="Card progress">
                        @foreach ($cards as $index => $card)
                            <button
                                class="yk-gratitude-dot @if ($index === 0) is-active @endif"
                                type="button"
                                role="tab"
                                aria-label="Go to card {{ $index + 1 }}"
                                aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                                data-gratitude-dot
                                data-card-index="{{ $index }}"
                            ></button>
                        @endforeach
                    </div>

                    <div class="yk-gratitude-nav" data-gratitude-nav>
                        <button class="yk-gratitude-nav__prev" type="button" data-gratitude-prev hidden>Previous</button>
                        <button
                            class="yk-gratitude-nav__next"
                            type="button"
                            data-gratitude-next
                            disabled
                            aria-disabled="true"
                        >Next</button>
                        <button class="yk-gratitude-nav__skip" type="button" data-gratitude-skip>Skip</button>
                    </div>
                </div>

                <button class="yk-gratitude__save" type="submit" data-gratitude-save>{{ $submitLabel }}</button>
            </form>
        @endif
    </div>
</main>
@if ($open)
<script src="{{ asset('frontend/assets/js/yuktione-gratitude.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-gratitude.js')) }}" defer></script>
@endif
@endsection
