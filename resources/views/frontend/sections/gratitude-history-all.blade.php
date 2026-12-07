@extends('layouts.layout')

@section('title', 'All Gratitude Entries | YuktiOne')
@section('meta_description', 'Browse all of your private gratitude entries.')
@section('body_class', 'yk-gratitude-body')

@section('content')
<main class="yk-gratitude yk-gratitude-history yk-gratitude-history-all yk-tools-ds" data-yk-tools-ds data-yk-gratitude>
    <div class="yk-gratitude__wrap yk-gratitude-history__wrap yk-gratitude-history-all__wrap">
        <a class="yk-gratitude__back" href="{{ route('tools.psychology.gratitude.history') }}">
            <span aria-hidden="true">←</span> Back to History
        </a>

        <section class="yk-gratitude__panel yk-gratitude-history-all__panel">
            <header class="yk-gratitude-history__heading">
                <div>
                    <p class="yk-gratitude__badge">Private journal</p>
                    <h1><x-yuktione.two-tone text="All gratitude entries" /></h1>
                    <p class="yk-gratitude__lead">Every little moment you have saved</p>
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
                <section class="yk-gratitude-history-all__entries" aria-labelledby="all-entries-heading">
                    <div class="yk-gratitude-history-all__summary">
                        <h2 id="all-entries-heading">Your entries</h2>
                        <span>Showing {{ $entries->firstItem() }}–{{ $entries->lastItem() }} of {{ $entries->total() }}</span>
                    </div>

                    <ul class="yk-gratitude-history__list">
                        @foreach ($items as $item)
                            @include('frontend.sections.partials.gratitude-history-entry', [
                                'item' => $item,
                                'selectedEntryId' => null,
                            ])
                        @endforeach
                    </ul>

                    @if ($entries->hasPages())
                        <nav class="yk-gratitude-history__pages" aria-label="Gratitude history pages">
                            <span class="yk-gratitude-history__page-summary">
                                Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}
                            </span>
                            @php
                                $firstPage = max(1, $entries->currentPage() - 1);
                                $lastPage = min($entries->lastPage(), $entries->currentPage() + 1);
                            @endphp
                            <div class="yk-gratitude-history__page-links">
                                @if ($entries->previousPageUrl())
                                    <a href="{{ $entries->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹</a>
                                @else
                                    <span class="is-disabled" aria-disabled="true">‹</span>
                                @endif

                                @if ($firstPage > 1)
                                    <a href="{{ $entries->url(1) }}" aria-label="Page 1">1</a>
                                    @if ($firstPage > 2)
                                        <span class="is-ellipsis" aria-hidden="true">…</span>
                                    @endif
                                @endif

                                @foreach ($entries->getUrlRange($firstPage, $lastPage) as $page => $url)
                                    @if ($page === $entries->currentPage())
                                        <span class="is-current" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                                    @else
                                        <a href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                                    @endif
                                @endforeach

                                @if ($lastPage < $entries->lastPage())
                                    @if ($lastPage < $entries->lastPage() - 1)
                                        <span class="is-ellipsis" aria-hidden="true">…</span>
                                    @endif
                                    <a href="{{ $entries->url($entries->lastPage()) }}" aria-label="Page {{ $entries->lastPage() }}">{{ $entries->lastPage() }}</a>
                                @endif

                                @if ($entries->nextPageUrl())
                                    <a href="{{ $entries->nextPageUrl() }}" rel="next" aria-label="Next page">›</a>
                                @else
                                    <span class="is-disabled" aria-disabled="true">›</span>
                                @endif
                            </div>
                        </nav>
                    @endif
                </section>
            @endif
        </section>
    </div>

    <div class="yk-gratitude__cta" data-gratitude-history-all-cta>
        <div class="yk-gratitude__cta-inner">
            <a class="yk-gratitude-history__download" href="{{ route('tools.psychology.gratitude.download') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/></svg>
                Download
            </a>
            <a class="yk-gratitude-history__back-link" href="{{ route('tools.psychology.gratitude.history') }}">Back to History</a>
            <a class="yk-gratitude__save yk-gratitude__save--dock" href="{{ route('tools.psychology.gratitude') }}">Write today</a>
        </div>
    </div>
</main>
@include('frontend.sections.partials.gratitude-delete-dialog', ['items' => $items])
@endsection
