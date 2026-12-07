@extends('layouts.layout')

@section('title', 'Gratitude entry | YuktiOne')
@section('meta_description', 'A private gratitude entry.')
@section('body_class', 'yk-gratitude-body')

@section('content')
<main class="yk-gratitude yk-gratitude-entry yk-tools-ds" data-yk-tools-ds data-yk-gratitude>
        <div class="yk-gratitude__wrap yk-gratitude-entry__wrap">
        <a class="yk-gratitude__back" href="{{ route('tools.psychology.gratitude.history') }}">
            <span aria-hidden="true">←</span> Back to History
        </a>

            <section class="yk-gratitude-entry__card" aria-label="Gratitude entry">
                @if (session('status'))
                    <p class="yk-gratitude-history__status" role="status">{{ session('status') }}</p>
                @endif

                <header class="yk-gratitude-entry__header">
                    <h1 class="yk-gratitude-entry__date">
                        <time datetime="{{ $datetime }}">{{ \Carbon\Carbon::parse($datetime)->timezone(\App\Services\GratitudeJournal::TIMEZONE)->format('D, j M') }}</time>
                        @if ($feelings !== [])
                            <span class="yk-gratitude-entry__feelings" aria-label="How you felt">
                                @foreach ($feelings as $feeling)
                                    <span title="{{ $feeling['label'] }}" aria-label="{{ $feeling['label'] }}">{{ $feeling['emoji'] }}</span>
                                @endforeach
                            </span>
                        @endif
                    </h1>

                    <div class="yk-gratitude-entry__actions">
                        <a class="yk-gratitude-entry__edit" href="{{ route('tools.psychology.gratitude.edit', $entry->id) }}">Edit</a>
                        <button
                            class="yk-gratitude-entry__delete"
                            type="button"
                            data-gratitude-delete-open
                            aria-haspopup="dialog"
                            aria-controls="gratitude-delete-dialog"
                        >Delete</button>
                    </div>
                </header>

                <div class="yk-gratitude-entry__notes">
                    @foreach ($cards as $card)
                        @php
                            $noteTone = ['sun', 'people', 'self'][$loop->index % 3];
                        @endphp
                        <article class="yk-gratitude-entry__note yk-gratitude-entry__note--{{ $noteTone }} @if ($card['skipped']) is-skipped @endif">
                            <p class="yk-gratitude-entry__prompt">{{ $card['prompt'] }}</p>
                            <p class="yk-gratitude-entry__answer">{{ $card['skipped'] ? 'Skipped' : $card['answer'] }}</p>
                        </article>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</main>

<div class="yk-gratitude-dialog" id="gratitude-delete-dialog" hidden data-gratitude-delete-dialog>
    <div class="yk-gratitude-dialog__backdrop" data-gratitude-delete-cancel></div>
    <div
        class="yk-gratitude-dialog__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="gratitude-delete-title"
        aria-describedby="gratitude-delete-copy"
    >
        <h2 id="gratitude-delete-title">Delete this entry?</h2>
        <p id="gratitude-delete-copy">This permanently removes your private gratitude entry. This cannot be undone.</p>
        <div class="yk-gratitude-dialog__actions">
            <button class="yk-gratitude-dialog__cancel" type="button" data-gratitude-delete-cancel>Keep entry</button>
            <form method="post" action="{{ route('tools.psychology.gratitude.destroy', $entry->id) }}">
                @csrf
                @method('DELETE')
                <button class="yk-gratitude-dialog__confirm" type="submit" data-gratitude-delete-confirm>Delete entry</button>
            </form>
        </div>
    </div>
</div>
<script src="{{ asset('frontend/assets/js/yuktione-gratitude.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-gratitude.js')) }}" defer></script>
@endsection
