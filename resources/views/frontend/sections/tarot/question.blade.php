@extends('layouts.layout')

@section('title', 'Ask Your Question | Tarot Reflection')
@section('meta_description', 'Enter the question you would like to explore in your Tarot Reflection.')
@section('body_class', 'yk-tarot-body')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
{{-- Journey HTML s2 — question (optional). --}}
<main class="yk-tarot yk-tools-ds yk-tarot--question" data-yk-tools-ds data-yk-tarot data-yk-tarot-question>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <a class="yk-tarot__q-back" href="{{ route('tools.tarot.category') }}">← Back</a>

        <div class="yk-tarot__dots" aria-hidden="true">
            <i class="on"></i><i class="on"></i><i></i><i></i>
        </div>
        <p class="yk-tarot__kick">Step 2 of 4 · {{ $categoryLabel }}</p>
        <h1 class="yk-tarot__h">What's on your mind?</h1>
        <p class="yk-tarot__sub">Ask one open question about yourself. Or skip and let the cards guide you.</p>

        @if ($errors->any())
            <p class="yk-tarot__error" role="alert">{{ $errors->first() }}</p>
        @endif

        <form method="post" action="{{ route('tools.tarot.question.store') }}" class="yk-tarot__form yk-tarot__form--flush" data-tarot-question-form data-tarot-once>
            @csrf
            <label class="visually-hidden" for="tarot-question">Your question</label>
            <textarea
                id="tarot-question"
                class="yk-tarot__q"
                name="question"
                maxlength="{{ $max }}"
                placeholder="Type your question…"
                data-tarot-q
            >{{ old('question', $question) }}</textarea>
            <p class="yk-tarot__q-count"><span data-tarot-count>0</span> / {{ $max }}</p>

            @if (!empty($examples))
                <div class="yk-tarot__ex" data-tarot-ex>
                    @foreach ($examples as $example)
                        <button type="button" data-tarot-example="{{ $example }}">{{ $example }}</button>
                    @endforeach
                </div>
            @endif

            <div class="yk-tarot__q-row">
                <button class="yk-tarot__q-btn" type="submit">Continue</button>
                <button class="yk-tarot__q-ghost" type="submit" name="skip" value="1" formnovalidate>Skip: just guide me</button>
            </div>
        </form>

        <p class="yk-tarot__note">For personal reflection only. Cards don't predict the future or what others think.</p>
    </div>
</main>
@endsection
