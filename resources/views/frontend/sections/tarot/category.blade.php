@extends('layouts.layout')

@section('title', 'Tarot Reflection | YuktiOne')
@section('meta_description', 'Choose what you would like clarity on for your Tarot Reflection.')
@section('body_class', 'yk-tarot-body')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
{{-- Focus selection = journey HTML s1. Entry for new authenticated readings. --}}
<main class="yk-tarot yk-tools-ds yk-tarot--focus" data-yk-tools-ds data-yk-tarot data-yk-tarot-focus>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <div class="yk-tarot__top">
            <span class="yk-tarot__brand">Yukti<em>One</em><small> · Tarot Reflection</small></span>
            <div class="yk-tarot__tl">
                <a class="yk-tarot__tl-btn" href="{{ route('tools.tarot.library') }}">All 78 cards</a>
                <a class="yk-tarot__tl-btn" href="{{ route('tools.tarot.history') }}">My readings</a>
                {{-- Production-only: abandon unfinished draft (not in HTML demo). --}}
                <form method="post" action="{{ route('tools.tarot.start') }}" data-tarot-once class="yk-tarot__tl-form">
                    @csrf
                    <input type="hidden" name="restart" value="1">
                    <button class="yk-tarot__tl-btn" type="submit">New reading</button>
                </form>
            </div>
        </div>

        <div class="yk-tarot__dots" aria-hidden="true">
            <i class="on"></i><i></i><i></i><i></i>
        </div>
        <p class="yk-tarot__kick">Step 1 of 4</p>
        <h1 class="yk-tarot__h">What would you like clarity on?</h1>
        <p class="yk-tarot__sub">Tap one to begin.</p>

        @if ($errors->any())
            <p class="yk-tarot__error" role="alert">{{ $errors->first() }}</p>
        @endif

        <form method="post" action="{{ route('tools.tarot.category.store') }}" class="yk-tarot__form yk-tarot__form--flush" data-tarot-focus-form data-tarot-once>
            @csrf
            <div class="yk-tarot__fgrid" role="list">
                @foreach ($categories as $key => $category)
                    @php $ui = \App\Support\Tarot\TarotUi::categoryPresentation($key); @endphp
                    <button
                        type="submit"
                        name="category"
                        value="{{ $key }}"
                        class="yk-tarot__ft @if ($selected === $key) is-selected @endif"
                        role="listitem"
                    >
                        <i aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">{!! $ui['svg'] !!}</svg>
                        </i>
                        <b>{{ $category['label'] }}</b>
                        <span>{{ $ui['blurb'] }}</span>
                    </button>
                @endforeach
            </div>
        </form>

        <p class="yk-tarot__note">{{ \App\Support\Tarot\TarotUi::focusScreenNote() }}</p>
    </div>
</main>
@endsection
