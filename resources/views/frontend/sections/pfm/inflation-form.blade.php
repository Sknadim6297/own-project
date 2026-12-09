@extends('layouts.layout')

@section('title', $tool['name'].' | YuktiOne')
@section('meta_description', $tool['description'])
@section('body_class', 'yk-pfm-body')

@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600&display=swap" rel="stylesheet">
    <link href="{{ asset('frontend/assets/css/yuktione-inflation-calculator.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-inflation-calculator.css')) }}" rel="stylesheet">
@endpush

@section('content')
@php
    $initialAmount = old('current_amount', $old['current_amount'] ?? 50000);
    $initialYears = old('years', $old['years'] ?? 5);
    $initialInflation = old('inflation_percent', $old['inflation_percent'] ?? 6);
@endphp
<main class="yk-pfm yk-tools-ds yk-tool-shell yk-inf" data-yk-tools-ds data-yk-tool-shell="1">
    <div class="yk-inf__wrap">
        @if ($errors->any())
            <p class="yk-inf__error" role="alert">{{ $errors->first() }}</p>
        @endif
        @if (session('status'))
            <p class="yk-inf__notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($hasResult)
            <p class="yk-inf__notice" role="status">
                You have a recent result.
                <a href="{{ route($tool['route'].'.results') }}">View results</a>
            </p>
        @endif
        @if (! $open)
            <p class="yk-inf__error" role="alert">This calculator is unavailable right now.</p>
        @else
            <section class="yk-inf__card" aria-labelledby="yk-inf-heading" data-yk-inflation-calculator
                data-amount="{{ $initialAmount }}"
                data-years="{{ $initialYears }}"
                data-inflation="{{ $initialInflation }}"
                data-current-year="{{ now()->year }}">
                <div class="yk-inf__heading">
                    <h1 id="yk-inf-heading">Inflation calculator</h1>
                    <a class="yk-inf__text-link" href="{{ route($tool['route'].'.history') }}">History</a>
                </div>

                @if (! empty($latestSaved))
                    <p class="yk-inf__saved">
                        Your latest saved plan:
                        <a href="{{ route($tool['route'].'.history.show', $latestSaved) }}">View saved result</a>
                    </p>
                @endif

                <div class="yk-inf__banner">
                    <div>
                        <h3>What will it cost later?</h3>
                        <p data-yk-inf-hook></p>
                    </div>
                    <svg class="yk-inf__bars" viewBox="0 0 120 80" aria-hidden="true">
                        <rect x="6" y="52" width="18" height="24" rx="5"/>
                        <rect x="34" y="40" width="18" height="36" rx="5"/>
                        <rect x="62" y="24" width="18" height="52" rx="5"/>
                        <rect x="90" y="6" width="18" height="70" rx="5"/>
                    </svg>
                </div>

                <form method="post" action="{{ route($tool['route'].'.calculate') }}" data-pfm-form data-yk-inf-form novalidate>
                    @csrf
                    <input id="pfm-amount" type="hidden" name="current_amount" value="{{ old('current_amount', $old['current_amount'] ?? '') }}">
                    <input id="pfm-inf-rate" type="hidden" name="inflation_percent" value="{{ old('inflation_percent', $old['inflation_percent'] ?? '') }}">
                    <input id="pfm-inf-years" type="hidden" name="years" value="{{ old('years', $old['years'] ?? '') }}">

                    <section class="yk-inf__step">
                        <div class="yk-inf__step-intro">
                            <span class="yk-inf__step-icon" aria-hidden="true">1</span>
                            <div><small>Step 1 of 3</small><h3>What do you want to buy?</h3></div>
                            <div class="yk-inf__chips" data-yk-inf-chips aria-label="Choose an example item"></div>
                        </div>
                        <div class="yk-inf__control">
                            <div class="yk-inf__label-row">
                                <label for="yk-inf-amount-range">Price today</label>
                                <output class="yk-inf__value" data-yk-inf-amount-output for="yk-inf-amount-range"></output>
                            </div>
                            <input id="yk-inf-amount-range" type="range" min="0" max="1000" value="340" aria-label="Price today">
                        </div>
                    </section>

                    <section class="yk-inf__step">
                        <div class="yk-inf__step-intro">
                            <span class="yk-inf__step-icon" aria-hidden="true">2</span>
                            <div><small>Step 2 of 3</small><h3>When will you buy it?</h3></div>
                        </div>
                        <div class="yk-inf__control">
                            <div class="yk-inf__label-row">
                                <label for="yk-inf-years-range">In</label>
                                <output class="yk-inf__value" data-yk-inf-years-output for="yk-inf-years-range"></output>
                            </div>
                            <input id="yk-inf-years-range" type="range" min="1" max="40" step="1" value="5">
                        </div>
                    </section>

                    <section class="yk-inf__step">
                        <div class="yk-inf__step-intro">
                            <span class="yk-inf__step-icon" aria-hidden="true">3</span>
                            <div><small>Step 3 of 3</small><h3>How fast do prices rise?</h3><span>Inflation, per year</span></div>
                        </div>
                        <div class="yk-inf__control">
                            <div class="yk-inf__label-row">
                                <label for="yk-inf-rate-range">Per year</label>
                                <output class="yk-inf__value" data-yk-inf-rate-output for="yk-inf-rate-range"></output>
                            </div>
                            <input id="yk-inf-rate-range" type="range" min="2" max="15" step="0.5" value="6">
                        </div>
                    </section>

                    <div class="yk-inf__story" aria-live="polite">
                        <span class="yk-inf__tag" aria-hidden="true">₹</span>
                        <p data-yk-inf-story></p>
                    </div>
                    <button class="yk-inf__button" type="submit" data-pfm-submit>See my result</button>
                </form>

                @auth('user')
                    <a class="yk-inf__history" href="{{ route($tool['route'].'.history') }}">View saved calculations</a>
                @endauth
            </section>
        @endif
        <p class="yk-inf__note">Estimate only, not financial advice. Inflation may vary over time.</p>
    </div>
</main>
@push('scripts')
    <script src="{{ asset('frontend/assets/js/yuktione-inflation-calculator.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-inflation-calculator.js')) }}" defer></script>
@endpush
@endsection
