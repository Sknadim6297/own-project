@extends('layouts.layout')

@section('title', 'Tarot Reflection | YuktiOne')
@section('meta_description', 'Draw your cards and explore reflective guidance with YuktiOne Tarot Reflection.')
@section('body_class', 'yk-tarot-body')

@section('content')
{{--
  Journey HTML opens on focus. Controller intro() always redirects:
  fresh → category, unfinished → resume step, saved → history.
  This view is a safe fallback only.
--}}
<main class="yk-tarot yk-tools-ds" data-yk-tools-ds data-yk-tarot>
    <div class="yk-tarot__wrap">
        <p class="yk-tarot__lead">Opening Tarot Reflection…</p>
        <p><a class="yk-tarot__back" href="{{ route('tools.tarot.category') }}">Continue</a></p>
    </div>
</main>
@endsection
