@extends('layouts.layout')

@section('title', 'Your Results | BMI & BMR | YuktiOne')
@section('meta_description', 'Your calculated BMI and estimated BMR/TDEE.')
@section('body_class', 'yk-bmi-body')

@section('content')
@php
    $blurbs = \App\Support\BmiBmr\BmiBmrCatalog::RESULT_BLURBS;
    $display = is_array($normalized['display_inputs'] ?? null) ? $normalized['display_inputs'] : [];
    $heightLabel = isset($display['height_unit']) && $display['height_unit'] === 'ft_in'
        ? trim(($display['height_ft'] ?? '').' ft '.($display['height_in'] ?? '').' in')
        : number_format((float) ($result['inputs']['height_cm'] ?? 0), 1).' cm';
    $weightLabel = isset($display['weight_unit']) && $display['weight_unit'] === 'lb'
        ? number_format((float) ($display['weight_lb'] ?? 0), 1).' lb'
        : number_format((float) ($result['inputs']['weight_kg'] ?? 0), 1).' kg';
@endphp
<main class="yk-bmi yk-tools-ds yk-tool-shell yk-bmi--compact-header" data-yk-tools-ds data-yk-bmi data-yk-tool-shell="1">
    <div class="yk-bmi__wrap yk-bmi__wrap--wide">
        @include('frontend.sections.partials.tool-back-to-tools')

        <header class="yk-bmi__hero yk-bmi__hero--compact" aria-labelledby="bmi-results-heading" data-yk-tool-compact-header>
            <div class="yk-bmi__hero-copy">
                <p class="yk-bmi__badge">
                    <x-yk-icon name="activity" class="yk-icon--sm" />
                    Your results
                </p>
                <div class="yk-bmi__title-row">
                    <span class="yk-bmi__title-icon" aria-hidden="true">
                        <x-yk-icon name="activity" class="yk-icon--lg" />
                    </span>
                    <div>
                        <h1 id="bmi-results-heading"><x-yuktione.two-tone text="BMI, BMR & TDEE Calculator" /></h1>
                        <p class="yk-bmi__lead" data-yk-tool-page-lead>Your latest BMI estimate and energy expenditure figures from the measurements you entered.</p>
                    </div>
                </div>
            </div>
        </header>

        <div class="yk-bmi__sheet">
            <section class="yk-bmi__card yk-bmi__card--results" aria-labelledby="bmi-results-heading">
                @if ($errors->any())
                    <p class="yk-bmi__error" role="alert">{{ $errors->first() }}</p>
                @endif
                @if (session('status'))
                    <p class="yk-bmi__status" role="status">{{ session('status') }}</p>
                @endif

                <div class="yk-bmi__metrics" role="list">
                    <div class="yk-bmi__metric yk-bmi__metric--primary" role="listitem">
                        <span>BMI</span>
                        <strong>{{ number_format($result['bmi']['display'], 1) }} {{ $result['bmi']['unit'] }}</strong>
                        @if ($result['bmi']['is_adult'] && $result['bmi']['category'])
                            <span class="yk-bmi__pill">{{ $result['bmi']['category']['label'] }}</span>
                        @elseif ($result['flags']['minor'])
                            <span class="yk-bmi__pill yk-bmi__pill--warn">Under 18 — adult category not applied</span>
                        @endif
                        <p class="yk-bmi__metric-note">{{ $blurbs['bmi'] }}</p>
                    </div>

                    <div class="yk-bmi__metric" role="listitem">
                        <span>BMR</span>
                        <strong>
                            @if ($result['bmr']['eligible'])
                                {{ number_format($result['bmr']['display']) }} {{ $result['bmr']['unit'] }}
                            @else
                                —
                            @endif
                        </strong>
                        @if ($result['bmr']['eligible'])
                            <span class="yk-bmi__pill">Mifflin–St Jeor</span>
                        @elseif ($result['flags']['sex_unspecified'])
                            <span class="yk-bmi__pill yk-bmi__pill--warn">Sex-based equation not used</span>
                        @elseif ($result['flags']['excluded_population'])
                            <span class="yk-bmi__pill yk-bmi__pill--warn">Outside adult equation use</span>
                        @elseif ($result['flags']['minor'])
                            <span class="yk-bmi__pill yk-bmi__pill--warn">Adult estimate not shown</span>
                        @endif
                        <p class="yk-bmi__metric-note">{{ $blurbs['bmr'] }}</p>
                    </div>

                    <div class="yk-bmi__metric" role="listitem">
                        <span>TDEE</span>
                        <strong>
                            @if ($result['tdee']['eligible'])
                                {{ number_format($result['tdee']['display']) }} {{ $result['tdee']['unit'] }}
                            @else
                                —
                            @endif
                        </strong>
                        @if ($result['tdee']['eligible'])
                            <span class="yk-bmi__pill">{{ $result['inputs']['activity_label'] }} ×{{ $result['inputs']['activity_factor'] }}</span>
                        @endif
                        <p class="yk-bmi__metric-note">{{ $blurbs['tdee'] }}</p>
                    </div>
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

                @if ($result['flags']['excluded_population'] && $result['guidance']['excluded_notice'])
                    <p class="yk-bmi__note">{{ $result['guidance']['excluded_notice'] }}</p>
                @endif
                @if ($result['flags']['minor'] && $result['guidance']['minor_notice'])
                    <p class="yk-bmi__note">{{ $result['guidance']['minor_notice'] }}</p>
                @endif

                <p class="yk-bmi__note yk-bmi__disclaimer">These figures are educational estimates only and are not medical advice. BMI is a screening measure; BMR estimates resting energy; TDEE estimates total daily energy.</p>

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
    </div>
</main>
@endsection