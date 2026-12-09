@extends('layouts.layout')

@section('title', $tool['name'].' | YuktiOne')
@section('meta_description', $tool['description'])
@section('body_class', 'yk-goal-body')

@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('frontend/assets/css/yuktione-pfm-goal.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-pfm-goal.css')) }}" rel="stylesheet">
    <link href="{{ asset('frontend/assets/css/yuktione-pfm-goal-light.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-pfm-goal-light.css')) }}" rel="stylesheet">
@endpush

@section('content')
<main class="yk-goal yk-goal--compact-header yk-goal--single ykg-page" data-yk-goal data-ykg-planner data-goal-year="{{ now()->year }}">
    @include('frontend.sections.pfm.partials.goal-compact-header', [
        'title' => 'Financial Goal Calculator',
        'titleId' => 'goal-heading',
        'lead' => \App\Support\Tools\ToolPageLeads::for('financial-goal-calculator'),
        'eyebrow' => 'Goal planner · all inputs on one page',
        'tool' => $tool,
    ])

    @if ($errors->any())
        <p class="ykg-error" role="alert">{{ $errors->first() }}</p>
    @endif

    @if (! $open)
        <p class="ykg-error" role="alert">This calculator is unavailable right now.</p>
    @else
        @if ($hasResult)
            <p class="ykg-notice">
                <x-yk-icon name="check" class="yk-icon--sm" />
                You have a recent result.
                <a href="{{ route($tool['route'].'.results') }}">View results</a>
            </p>
        @endif

        @include('frontend.sections.pfm.partials.goal-planner')

        <section class="ykg-server-fields" hidden aria-hidden="true">
            <form method="post" action="{{ route($tool['route'].'.calculate') }}" id="ykg-account-form" data-pfm-form data-yk-goal-single="1" novalidate>
                @csrf
                @include('frontend.sections.pfm.partials.goal-fields', ['old' => $old, 'goalTypes' => $goalTypes ?? []])
                <button type="submit" class="yk-goal__btn yk-goal__btn--gold" data-pfm-submit>
                    <x-yk-icon name="calculator" class="yk-icon--sm" />
                    Calculate
                </button>
                @auth('user')
                    <a class="yk-goal__link" href="{{ route($tool['route'].'.history') }}">
                        <x-yk-icon name="history" class="yk-icon--sm" />
                        View history
                    </a>
                @endauth
            </form>
        </section>
    @endif
</main>
@push('scripts')
<script src="{{ asset('frontend/assets/js/yuktione-pfm-goal.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-pfm-goal.js')) }}" defer></script>
<script src="{{ asset('frontend/assets/js/yuktione-pfm-goal-light.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-pfm-goal-light.js')) }}" defer></script>
@endpush
@endsection
