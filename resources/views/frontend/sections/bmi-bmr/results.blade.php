@extends('layouts.layout')

@section('title', 'Your Results | BMI & BMR | YuktiOne')
@section('meta_description', 'Your calculated BMI and estimated BMR/TDEE.')
@section('body_class', 'yk-bmi-body')

@section('content')
@php
    $blurbs = \App\Support\BmiBmr\BmiBmrCatalog::RESULT_BLURBS;
    $sexLabels = [
        \App\Support\BmiBmr\BmiBmrCatalog::SEX_FEMALE => 'Female',
        \App\Support\BmiBmr\BmiBmrCatalog::SEX_MALE => 'Male',
        \App\Support\BmiBmr\BmiBmrCatalog::SEX_UNSPECIFIED => 'Prefer not to say (legacy)',
    ];
    $display = is_array($normalized['display_inputs'] ?? null) ? $normalized['display_inputs'] : [];
    $heightLabel = isset($display['height_unit']) && $display['height_unit'] === 'ft_in'
        ? trim(($display['height_ft'] ?? '').' ft '.($display['height_in'] ?? '').' in')
        : number_format((float) ($result['inputs']['height_cm'] ?? 0), 1).' cm';
    $weightLabel = isset($display['weight_unit']) && $display['weight_unit'] === 'lb'
        ? number_format((float) ($display['weight_lb'] ?? 0), 1).' lb'
        : number_format((float) ($result['inputs']['weight_kg'] ?? 0), 1).' kg';
@endphp
<main class="yk-bmi yk-tools-ds" data-yk-tools-ds data-yk-bmi>
    <div class="yk-bmi__wrap yk-bmi__wrap--wide">
        <section class="yk-bmi__card yk-bmi__card--results" aria-labelledby="bmi-results-heading">
            <p class="yk-bmi__badge">Results</p>
            <h1 id="bmi-results-heading">Your results</h1>
            <p class="yk-bmi__lead">Estimates only · {{ $result['formula_version'] }}</p>

            @if ($errors->any())
                <p class="yk-bmi__error" role="alert">{{ $errors->first() }}</p>
            @endif
            @if (session('status'))
                <p class="yk-bmi__status" role="status">{{ session('status') }}</p>
            @endif

            <div class="yk-bmi__result-grid">
                <article class="yk-bmi__result-card">
                    <p class="yk-bmi__result-kicker">BMI</p>
                    <p class="yk-bmi__result-value">{{ number_format($result['bmi']['display'], 1) }} <small>{{ $result['bmi']['unit'] }}</small></p>
                    @if ($result['bmi']['is_adult'] && $result['bmi']['category'])
                        <p class="yk-bmi__result-tag">{{ $result['bmi']['category']['label'] }}</p>
                    @elseif ($result['flags']['minor'])
                        <p class="yk-bmi__result-tag">Under 18 — adult category not applied</p>
                    @endif
                    <p class="yk-bmi__result-blurb">{{ $blurbs['bmi'] }}</p>
                </article>

                <article class="yk-bmi__result-card">
                    <p class="yk-bmi__result-kicker">BMR</p>
                    <p class="yk-bmi__result-value">
                        @if ($result['bmr']['eligible'])
                            {{ number_format($result['bmr']['display']) }} <small>{{ $result['bmr']['unit'] }}</small>
                        @else
                            —
                        @endif
                    </p>
                    @if ($result['bmr']['eligible'])
                        <p class="yk-bmi__result-tag">Mifflin–St Jeor</p>
                    @elseif ($result['flags']['sex_unspecified'])
                        <p class="yk-bmi__result-tag">Sex-based equation not used</p>
                    @elseif ($result['flags']['excluded_population'])
                        <p class="yk-bmi__result-tag">Outside adult equation use</p>
                    @elseif ($result['flags']['minor'])
                        <p class="yk-bmi__result-tag">Adult estimate not shown</p>
                    @endif
                    <p class="yk-bmi__result-blurb">{{ $blurbs['bmr'] }}</p>
                </article>

                <article class="yk-bmi__result-card">
                    <p class="yk-bmi__result-kicker">TDEE</p>
                    <p class="yk-bmi__result-value">
                        @if ($result['tdee']['eligible'])
                            {{ number_format($result['tdee']['display']) }} <small>{{ $result['tdee']['unit'] }}</small>
                        @else
                            —
                        @endif
                    </p>
                    @if ($result['tdee']['eligible'])
                        <p class="yk-bmi__result-tag">{{ $result['inputs']['activity_label'] }} ×{{ $result['inputs']['activity_factor'] }}</p>
                    @endif
                    <p class="yk-bmi__result-blurb">{{ $blurbs['tdee'] }}</p>
                </article>
            </div>

            @include('frontend.sections.bmi-bmr.partials.health-meter', [
                'bmiExact' => $result['bmi']['exact'],
                'bmiDisplay' => $result['bmi']['display'],
                'isAdult' => $result['bmi']['is_adult'],
                'category' => $result['bmi']['category'],
            ])

            @include('frontend.sections.bmi-bmr.partials.stored-inputs', [
                'sexValue' => $result['inputs']['sex'] ?? '',
                'age' => $result['inputs']['age'] ?? null,
                'heightLabel' => $heightLabel,
                'weightLabel' => $weightLabel,
                'activityKey' => $result['inputs']['activity'] ?? '',
                'calculatedAtLabel' => now('Asia/Kolkata')->format('d M Y, g:i A'),
            ])

            <section class="yk-bmi__meter" aria-labelledby="result-explain-heading">
                <h2 id="result-explain-heading">Result explanation</h2>
                <ul class="yk-bmi__list">
                    <li>BMI is a weight-to-height screening measure.</li>
                    <li>BMR estimates resting energy expenditure.</li>
                    <li>TDEE estimates total daily energy expenditure.</li>
                </ul>
            </section>

            @if ($result['flags']['excluded_population'] && $result['guidance']['excluded_notice'])
                <p class="yk-bmi__note">{{ $result['guidance']['excluded_notice'] }}</p>
            @endif
            @if ($result['flags']['minor'] && $result['guidance']['minor_notice'])
                <p class="yk-bmi__note">{{ $result['guidance']['minor_notice'] }}</p>
            @endif

            @include('frontend.sections.bmi-bmr.partials.connect-experts')

            <div class="yk-bmi__actions">
                <a class="yk-bmi__btn-secondary" href="{{ route('tools.bmi-bmr.understand') }}">Understand BMI</a>
                <a class="yk-bmi__btn-secondary" href="{{ route('tools.bmi-bmr.guidance') }}">Energy guidance</a>
                <form method="post" action="{{ route('tools.bmi-bmr.save') }}">
                    @csrf
                    <button class="yk-bmi__btn" type="submit">
                        @if ($editCalculationId)
                            {{ $authenticated ? 'Save updated calculation' : 'Log in to save update' }}
                        @else
                            {{ $authenticated ? 'Save result' : 'Log in to save' }}
                        @endif
                    </button>
                </form>
                <form method="post" action="{{ route('tools.bmi-bmr.recalculate') }}">
                    @csrf
                    <button class="yk-bmi__btn-secondary" type="submit">New calculation</button>
                </form>
                @auth('user')
                    <a class="yk-bmi__btn-secondary" href="{{ route('tools.bmi-bmr.history') }}">History</a>
                @endauth
            </div>
        </section>
    </div>
</main>
@endsection
