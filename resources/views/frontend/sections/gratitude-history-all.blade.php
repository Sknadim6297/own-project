@extends('layouts.layout')

@section('title', 'All Gratitude Entries | YuktiOne')
@section('meta_description', 'Browse all of your private gratitude entries.')
@section('body_class', 'yk-gratitude-body')

@section('content')
<main class="yk-gratitude yk-gratitude-history yk-gratitude-history-all yk-tools-ds" data-yk-tools-ds data-yk-gratitude>
    <div class="yk-gratitude__wrap yk-gratitude-history__wrap yk-gratitude-history-all__wrap">
        <div class="yk-gratitude-history-all__topbar">
            @include('frontend.sections.partials.tool-back-to-tools')
            <a class="yk-gratitude__back" href="{{ route('tools.psychology.gratitude.history') }}">
                <span aria-hidden="true">←</span> Back to History
            </a>
        </div>

        <section class="yk-gratitude-history-all__panel">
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
                <header class="yk-gratitude-history-all__hero">
                    <svg viewBox="0 0 100 65" aria-hidden="true">
                        <path d="M50 55C15 32 18 12 30 8C40 4 47 12 50 19C57 5 71 3 79 15C91 34 60 49 50 55Z" fill="#f1dce7"/>
                        <path d="M50 44C32 31 32 20 40 18C45 16 49 21 50 25C56 15 65 17 68 23C74 33 57 40 50 44Z" fill="#a3245e"/>
                        <path d="M13 18V30M7 24H19M86 5V17M80 11H92" stroke="#c39bab" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <h1>Moments of gratitude</h1>
                    <p>Every little moment you have saved.</p>
                    <span>{{ $entries->total() }} beautiful {{ $entries->total() === 1 ? 'memory' : 'memories' }}</span>
                </header>

                <section class="yk-gratitude-history-all__entries" aria-labelledby="all-entries-heading">
                    <div class="yk-gratitude-history-all__section-head">
                        <h2 id="all-entries-heading">All gratitude entries</h2>
                        @if ($items !== [])
                            <span>{{ \Carbon\Carbon::parse($items[0]['datetime'])->timezone(\App\Services\GratitudeJournal::TIMEZONE)->format('F Y') }}</span>
                        @endif
                    </div>

                    <ol class="yk-gratitude-history-all__timeline">
                        @foreach ($items as $item)
                            @php
                                $date = \Carbon\Carbon::parse($item['datetime'])->timezone(\App\Services\GratitudeJournal::TIMEZONE);
                            @endphp
                            <li>
                                <div class="yk-gratitude-history-all__date">
                                    <strong>{{ $date->format('j') }}</strong>
                                    <small>{{ strtoupper($date->format('D')) }}</small>
                                </div>
                                <div class="yk-gratitude-history-all__track"><span></span></div>
                                <article class="yk-gratitude-history-all__entry">
                                    <div class="yk-gratitude-history-all__entry-head">
                                        <span>Gratitude entry</span>
                                        <div class="yk-gratitude-history-all__actions">
                                            <a href="{{ route('tools.psychology.gratitude.edit', $item['id']) }}" aria-label="Edit entry">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m16 3 5 5-12 12-6 1 1-6Z M13 6l5 5"/></svg>
                                                <span>Edit</span>
                                            </a>
                                            <button
                                                type="button"
                                                data-gratitude-delete-open
                                                data-delete-action="{{ route('tools.psychology.gratitude.destroy', $item['id']) }}"
                                                aria-label="Delete entry"
                                                aria-haspopup="dialog"
                                                aria-controls="gratitude-delete-dialog"
                                            >
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                                                <span>Delete</span>
                                            </button>
                                        </div>
                                    </div>

                                    @foreach ($item['cards'] as $card)
                                        <div class="yk-gratitude-history-all__note">
                                            <p>{{ $card['prompt'] }}</p>
                                            <blockquote>“{{ $card['answer'] }}”</blockquote>
                                        </div>
                                    @endforeach
                                </article>
                            </li>
                        @endforeach
                    </ol>

                    @if ($entries->hasPages())
                        <nav class="yk-gratitude-history__pages" aria-label="Gratitude history pages">
                            <span class="yk-gratitude-history__page-summary">
                                Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}
                            </span>
                            <div class="yk-gratitude-history__page-links">
                                @if ($entries->previousPageUrl())
                                    <a href="{{ $entries->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹</a>
                                @else
                                    <span class="is-disabled" aria-disabled="true">‹</span>
                                @endif

                                @foreach ($entries->getUrlRange(
                                    max(1, $entries->currentPage() - 1),
                                    min($entries->lastPage(), $entries->currentPage() + 1)
                                ) as $page => $url)
                                    @if ($page === $entries->currentPage())
                                        <span class="is-current" aria-current="page">{{ $page }}</span>
                                    @else
                                        <a href="{{ $url }}">{{ $page }}</a>
                                    @endif
                                @endforeach

                                @if ($entries->nextPageUrl())
                                    <a href="{{ $entries->nextPageUrl() }}" rel="next" aria-label="Next page">›</a>
                                @else
                                    <span class="is-disabled" aria-disabled="true">›</span>
                                @endif
                            </div>
                        </nav>
                    @endif
                </section>

                <div class="yk-gratitude-history-all__closing">
                    <span aria-hidden="true">❀</span>
                    Collect moments, not things.
                </div>

                <div class="yk-gratitude-history__footer-actions" data-gratitude-history-all-actions>
                    <small>Showing {{ $entries->firstItem() }}–{{ $entries->lastItem() }} of {{ $entries->total() }} entries</small>
                    <a class="yk-gratitude-history__download" href="{{ route('tools.psychology.gratitude.download') }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/></svg>
                        Download
                    </a>
                    <a class="yk-gratitude-history__back-link" href="{{ route('tools.psychology.gratitude.history') }}">Back to History</a>
                    <a class="yk-gratitude__save yk-gratitude__save--dock" href="{{ route('tools.psychology.gratitude') }}">＋ Write today</a>
                </div>
            @endif
        </section>
    </div>
</main>
@include('frontend.sections.partials.gratitude-delete-dialog', ['items' => $items])
@endsection
