@extends('layouts.layout')

@section('title', 'My Gratitude History | YuktiOne')
@section('meta_description', 'Your little moments of gratitude.')
@section('body_class', 'yk-gratitude-body')

@section('content')
<main class="yk-gratitude yk-gratitude-history yk-tools-ds" data-yk-tools-ds data-yk-gratitude>
    <div class="yk-gratitude__wrap yk-gratitude-history__wrap yk-gratitude__wrap--write">
        @include('frontend.sections.partials.tool-back-to-tools')
        <a class="yk-gratitude__back" href="{{ route('tools.psychology.gratitude') }}">
            <span aria-hidden="true">←</span> Gratitude home
        </a>

        <div class="yk-gratitude__panel yk-gratitude-history__panel">
            <header class="yk-gratitude-history__heading">
                <div>
                    <p class="yk-gratitude__badge">Private journal</p>
                    <h1><x-yuktione.two-tone text="My gratitude history" /></h1>
                    <p class="yk-gratitude__lead">Your little moments of gratitude</p>
                </div>
            </header>

            @if (session('status'))
                <p class="yk-gratitude-history__status" role="status">{{ session('status') }}</p>
            @endif

            @if (!$hasAny)
                <section class="yk-gratitude-history__empty">
                    <h2>Your jar is empty</h2>
                    <p>Write your first little note today. Any one card is enough.</p>
                    <a class="yk-gratitude__save" href="{{ route('tools.psychology.gratitude') }}">Write your first note</a>
                </section>
            @else
                <div class="yk-gratitude-history__stats" aria-label="Gratitude summary">
                    <div>
                        <p class="yk-gratitude-history__stat-value">{{ $dashboard['streak'] }}</p>
                        <p class="yk-gratitude-history__stat-label">Day streak</p>
                    </div>
                    <div>
                        <p class="yk-gratitude-history__stat-value">{{ $dashboard['days_written'] }}</p>
                        <p class="yk-gratitude-history__stat-label">Days written</p>
                    </div>
                    <div>
                        <p class="yk-gratitude-history__stat-value">{{ $dashboard['notes'] }}</p>
                        <p class="yk-gratitude-history__stat-label">Notes in your jar</p>
                    </div>
                </div>

                <section class="yk-gratitude__badges" aria-labelledby="gratitude-milestones-heading">
                    <h2 id="gratitude-milestones-heading">My milestones</h2>
                    <div>
                        @foreach ($milestones as $badge)
                            <span class="@if ($dashboard['notes'] >= $badge['count']) is-earned @endif" title="{{ $badge['title'] }}">
                                <b>{{ $badge['count'] }}</b><small>{{ $badge['title'] }}</small>
                            </span>
                        @endforeach
                    </div>
                </section>

                <div class="yk-gratitude-history__grid">
                    <section class="yk-gratitude-calendar" aria-labelledby="gratitude-calendar-heading">
                        <div class="yk-gratitude-calendar__nav">
                            <a
                                class="yk-gratitude-calendar__prev"
                                href="{{ route('tools.psychology.gratitude.history', ['month' => $calendar['previous']]) }}"
                                aria-label="Previous month"
                            >←</a>
                            <h2 id="gratitude-calendar-heading">{{ $calendar['label'] }}</h2>
                            <a
                                class="yk-gratitude-calendar__next"
                                href="{{ route('tools.psychology.gratitude.history', ['month' => $calendar['next']]) }}"
                                aria-label="Next month"
                            >→</a>
                        </div>
                        <div class="yk-gratitude-calendar__weekdays" aria-hidden="true">
                            <span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span>
                        </div>
                        <div class="yk-gratitude-calendar__grid">
                            @foreach ($calendar['weeks'] as $week)
                                @foreach ($week as $cell)
                                    @if ($cell['day'] === null)
                                        <span class="yk-gratitude-calendar__day is-empty"></span>
                                    @elseif ($cell['has_entry'])
                                        <a
                                            class="yk-gratitude-calendar__day is-marked @if ($cell['is_today']) is-today @endif"
                                            href="{{ route('tools.psychology.gratitude.history', ['month' => $month, 'entry' => $cell['entry_id']]) }}#gratitude-entry-{{ $cell['entry_id'] }}"
                                            aria-label="Show gratitude notes from {{ $cell['date'] }}"
                                            title="Show notes"
                                        >{{ $cell['day'] }}</a>
                                    @else
                                        <span class="yk-gratitude-calendar__day @if ($cell['is_today']) is-today @endif">{{ $cell['day'] }}</span>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>
                    </section>

                    <section class="yk-gratitude-history__recent" aria-labelledby="recent-entries-heading">
                        <div class="yk-gratitude-history__recent-heading">
                            <h2 id="recent-entries-heading"><x-yuktione.two-tone text="Recent entries" /></h2>
                            @if ($hasAny)
                                <a class="yk-gratitude-history__view-all" href="{{ route('tools.psychology.gratitude.history.all') }}">View all</a>
                            @endif
                        </div>

                        @if ($items === [])
                            <p class="yk-gratitude-history__empty-page">No entries on this page.</p>
                        @else
                            <ul class="yk-gratitude-history__list">
                                @foreach ($items as $item)
                                    @include('frontend.sections.partials.gratitude-history-entry', [
                                        'item' => $item,
                                        'selectedEntryId' => $selectedEntryId,
                                    ])
                                @endforeach
                            </ul>
                        @endif
                    </section>
                </div>
            @endif
        </div>
    </div>
    <div class="yk-gratitude__cta" data-gratitude-history-cta>
        <div class="yk-gratitude__cta-inner">
            @if ($hasAny)
                <a class="yk-gratitude-history__download" href="{{ route('tools.psychology.gratitude.download') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/></svg>
                    Download
                </a>
            @endif
            <a class="yk-gratitude__save yk-gratitude__save--dock" href="{{ route('tools.psychology.gratitude') }}">
                {{ $hasAny ? 'Write today' : 'Write your first note' }}
            </a>
        </div>
    </div>
</main>
@include('frontend.sections.partials.gratitude-delete-dialog', ['items' => $items])
@endsection
