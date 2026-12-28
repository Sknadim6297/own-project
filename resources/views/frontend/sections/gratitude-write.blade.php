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
        @if (!$open)
            <section class="yk-gratitude__closed yk-gratitude__panel" aria-labelledby="gratitude-closed-heading">
                <p class="yk-gratitude__badge">{{ $editing ? 'Private entry' : 'Free tool' }}</p>
                <h1 id="gratitude-closed-heading"><x-yuktione.two-tone :text="$heading" /></h1>
                <p>{{ $editing ? 'Editing is unavailable right now.' : 'This journal is unavailable right now.' }}</p>
            </section>
        @else
            <div class="yk-gratitude__topbar">
                @if ($editing)
                    <a class="yk-gratitude__back" href="{{ $backUrl }}">
                        <span aria-hidden="true">←</span> Back
                    </a>
                @else
                    <a class="yk-gratitude__back" href="{{ $toolsCatalogBackUrl ?? \App\Support\Tools\ToolsCatalogReturn::backHref(request()) }}">
                        <span aria-hidden="true">←</span> Back to Tools
                    </a>
                @endif
            </div>

            <form
                id="gratitude-form"
                class="yk-gratitude__form yk-gratitude__panel yk-gratitude__panel--write yk-gratitude__composer"
                method="post"
                action="{{ $formAction }}"
                data-gratitude-form
                data-gratitude-composer
                data-answer-max="{{ $answerMax }}"
                data-min-answered="{{ $minAnswered }}"
            >
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <header class="yk-gratitude__journal-head" data-yk-tool-compact-header>
                    <div class="yk-gratitude__journal-brand">
                        <span class="yk-gratitude__journal-logo" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z"/></svg>
                        </span>
                        <div>
                            <h1><x-yuktione.two-tone :text="$heading" /></h1>
                            @if ($showDate)
                                <p class="yk-gratitude__lead" data-yk-tool-page-lead>{{ $today }}</p>
                            @else
                                <p class="yk-gratitude__lead" data-yk-tool-page-lead>{{ $lead }}</p>
                            @endif
                        </div>
                    </div>
                    <div class="yk-gratitude__journal-actions">
                        @if ($showDate && $dashboard['streak'] > 0)
                            <span class="yk-gratitude__streak" aria-label="{{ $dashboard['streak'] }} day streak">
                                🔥 {{ $dashboard['streak'] }} day{{ $dashboard['streak'] === 1 ? '' : 's' }} in a row
                            </span>
                        @endif
                        @if (!$editing)
                            <a class="yk-gratitude__history-link" href="{{ route('tools.psychology.gratitude.history') }}">
                                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                History
                            </a>
                        @endif
                    </div>
                </header>

                @if (!$showDate)
                    <div class="yk-gratitude__intro">
                        <div>
                            <h2>Make this entry yours</h2>
                            <p>Update any of your notes below.</p>
                        </div>
                    </div>
                @endif

                @if ($showDate)
                    <div class="yk-gratitude__week" aria-label="Your gratitude streak this week">
                        @foreach ($dashboard['week'] as $day)
                            <div class="yk-gratitude__week-day">
                                <span class="@if ($day['has_entry']) is-written @endif @if ($day['is_today']) is-today @endif">
                                    @if ($day['has_entry']) ✓ @elseif ($day['is_today']) {{ \Carbon\Carbon::parse($day['date'])->day }} @endif
                                </span>
                                <small>{{ $day['day'] }}</small>
                            </div>
                        @endforeach
                    </div>
                @endif

                <section class="yk-gratitude__mood" aria-labelledby="gratitude-feeling-heading" data-gratitude-feelings>
                    <div class="yk-gratitude__mood-heading">
                        <h2 id="gratitude-feeling-heading">How are you feeling today?</h2>
                        <span>Pick up to 3</span>
                    </div>
                    <div class="yk-gratitude__feeling-options">
                        @foreach ($feelingOptions as $feeling)
                            <button
                                class="yk-gratitude__feeling @if ($feeling['difficult']) is-difficult @endif"
                                type="button"
                                data-feeling="{{ $feeling['key'] }}"
                                aria-pressed="{{ in_array($feeling['key'], $selectedFeelings, true) ? 'true' : 'false' }}"
                            ><span aria-hidden="true">{{ $feeling['emoji'] }}</span>{{ $feeling['label'] }}</button>
                        @endforeach
                    </div>
                    <div data-gratitude-feeling-inputs></div>
                </section>

                @if ($errors->any())
                    <p class="yk-gratitude__error" role="alert" data-gratitude-error>{{ $errors->first() }}</p>
                @else
                    <p class="yk-gratitude__error" role="alert" data-gratitude-error hidden></p>
                @endif

                <div class="yk-gratitude__cards" aria-label="Gratitude prompts">
                    @foreach ($cards as $index => $card)
                        @php
                            $value = old('answers.'.$card['key'], $answers[$card['key']] ?? '');
                            $tone = ['sun', 'people', 'self'][$index % 3];
                        @endphp
                        <section class="yk-gratitude-note yk-gratitude-note--{{ $tone }} @if (trim((string) $value) !== '') is-complete @endif" data-gratitude-note data-card-key="{{ $card['key'] }}">
                            <span class="yk-gratitude-note__check" aria-hidden="true">✓</span>
                            <span class="yk-gratitude-note__icon" aria-hidden="true">
                                @if ($tone === 'sun')
                                    <svg viewBox="0 0 32 32"><circle cx="16" cy="16" r="6" fill="#f5b041"/><g stroke="#e0962f" stroke-width="2.2" stroke-linecap="round"><path d="M16 3v4M16 25v4M3 16h4M25 16h4M6.8 6.8l2.8 2.8M22.4 22.4l2.8 2.8M6.8 25.2l2.8-2.8M22.4 9.6l2.8-2.8"/></g></svg>
                                @elseif ($tone === 'people')
                                    <svg viewBox="0 0 32 32"><circle cx="11" cy="11" r="4.5" fill="#e88bb0"/><circle cx="21" cy="11" r="4.5" fill="#c2246f"/><path d="M3 26c1-5 4-8 8-8s7 3 8 8z" fill="#e88bb0"/><path d="M13 26c1-5 4-8 8-8s7 3 8 8z" fill="#c2246f"/></svg>
                                @else
                                    <svg viewBox="0 0 32 32"><path d="M16 4l3.5 7.3 8 1.1-5.8 5.6 1.4 8L16 22.2 8.9 26l1.4-8-5.8-5.6 8-1.1z" fill="#9b7ee6" stroke="#7a5bd0" stroke-width="1.5" stroke-linejoin="round"/></svg>
                                @endif
                            </span>
                            <p class="yk-gratitude-note__eyebrow">Card {{ $index + 1 }} of {{ count($cards) }}</p>
                            <h3>{{ $card['label'] }}</h3>
                            @if ($card['hint'])
                                <p class="yk-gratitude-note__hint">{{ $card['hint'] }}</p>
                            @endif
                            <div class="yk-gratitude-note__question">
                                <span data-gratitude-question-text aria-live="polite">{{ $card['question'] ?? $card['label'] }}</span>
                                <button
                                    class="yk-gratitude-note__refresh"
                                    type="button"
                                    data-gratitude-question-refresh
                                    aria-label="Another question"
                                    title="Another question"
                                >
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v5h-5"/></svg>
                                </button>
                            </div>
                            <div class="yk-gratitude-note__suggestions" data-gratitude-suggestions aria-label="Quick ideas"></div>
                            <button class="yk-gratitude-note__more" type="button" data-gratitude-more hidden>Show more</button>
                            <label class="yk-gratitude-note__label" for="gratitude-answer-{{ $card['key'] }}">Your note</label>
                            <textarea
                                id="gratitude-answer-{{ $card['key'] }}"
                                class="yk-gratitude-note__input"
                                name="answers[{{ $card['key'] }}]"
                                rows="3"
                                maxlength="{{ $answerMax }}"
                                placeholder="Or write in your own words…"
                                data-gratitude-answer
                                data-card-key="{{ $card['key'] }}"
                            >{{ $value }}</textarea>
                            <p class="yk-gratitude-note__count"><span data-gratitude-count>{{ mb_strlen((string) $value) }}</span> / {{ number_format($answerMax) }}</p>
                        </section>
                    @endforeach
                </div>

                <p class="yk-gratitude__private" role="status">{!! $lockSvg !!} Private · Only you can see this entry</p>

                <div class="yk-gratitude__cta" data-gratitude-cta>
                    <div class="yk-gratitude__cta-inner">
                        <p data-gratitude-progress>Fill any one card. That is enough.</p>
                        @if (!$editing)
                            <a class="yk-gratitude__history-dock" href="{{ route('tools.psychology.gratitude.history') }}">History</a>
                        @endif
                        <button class="yk-gratitude__save yk-gratitude__save--dock" type="submit" data-gratitude-save disabled>
                            {{ $editing ? 'Save changes' : 'Save today' }}
                        </button>
                    </div>
                </div>
            </form>
        @endif
    </div>
</main>
@if ($open)
<script src="{{ asset('frontend/assets/js/yuktione-gratitude.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-gratitude.js')) }}" defer></script>
@endif
@endsection
