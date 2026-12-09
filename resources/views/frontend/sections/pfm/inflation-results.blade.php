@extends('layouts.layout')

@section('title', $tool['name'].' Results | YuktiOne')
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
    $chart = \App\Support\Pfm\InflationChart::build($inputs, $result);
    $amount = (float) ($inputs['current_amount'] ?? 0);
    $years = (float) ($inputs['years'] ?? 0);
    $rate = (float) ($inputs['inflation_percent'] ?? 0);
    $future = (float) ($result['future_cost'] ?? 0);
    $increase = (float) ($result['increase'] ?? 0);
    $power = (float) ($result['purchasing_power'] ?? 0);
    $inr = fn ($value) => '₹'.number_format((float) round((float) $value), 0);
    $compact = fn ($value) => \App\Support\Pfm\InflationChart::compactMoney((float) $value);
    $projectionYears = array_values(array_unique([
        0,
        (int) round($years / 4),
        (int) round($years / 2),
        (int) round(3 * $years / 4),
        $years,
    ]));
    sort($projectionYears, SORT_NUMERIC);
    $shareText = $inr($amount).' today will cost about '.$inr($future).' in '.(now()->year + (int) $years).' at '.$rate.'% price rise a year. Worked out with YuktiOne Inflation Calculator.';
    $isEditing = (bool) ($editing ?? false);
@endphp
<main class="yk-pfm yk-tools-ds yk-tool-shell yk-inf" data-yk-tools-ds data-yk-tool-shell="1">
    <div class="yk-inf__wrap">
        @if ($errors->any())
            <p class="yk-inf__error" role="alert">{{ $errors->first() }}</p>
        @endif
        @if ($isEditing)
            <p class="yk-inf__notice" role="status">Preview only — your saved calculation has not been changed.</p>
        @endif

        <section class="yk-inf__card yk-inf__result" aria-labelledby="yk-inf-results-heading">
            <div class="yk-inf__heading">
                <h1 id="yk-inf-results-heading">What it will cost</h1>
                <button class="yk-inf__text-link" type="button" data-yk-inf-share-toggle aria-expanded="false">Share</button>
            </div>
            <div class="yk-inf__share" data-yk-inf-share-menu hidden>
                <button type="button" data-yk-inf-copy>Copy text</button>
                <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener">WhatsApp</a>
                <a href="mailto:?subject={{ rawurlencode('What it will cost') }}&body={{ rawurlencode($shareText) }}">Email</a>
            </div>

            <div class="yk-inf__hero-result">
                <div>
                    <span>Will cost in {{ now()->year + (int) $years }}</span>
                    <strong>{{ $inr($future) }}</strong>
                    <small>for what costs {{ $inr($amount) }} today</small>
                </div>
                <div class="yk-inf__result-stats">
                    <div><span>Extra you will pay</span><strong>{{ $compact($increase) }} (+{{ $amount > 0 ? (int) round($increase / $amount * 100) : 0 }}%)</strong></div>
                    <div><span>Value of your money then</span><strong>{{ $compact($power) }} worth of today's things</strong></div>
                </div>
            </div>

            <section class="yk-inf__projection" aria-labelledby="yk-inf-projection-title">
                <h3 id="yk-inf-projection-title">Price year by year</h3>
                @if ($chart['available'])
                    @foreach ($projectionYears as $period)
                        @php
                            $projectedCost = $amount * ((1 + $rate / 100) ** $period);
                            $barMax = max(1, $future);
                            $baseWidth = min(100, ($amount / $barMax) * 100);
                            $riseWidth = min(100 - $baseWidth, max(0, (($projectedCost - $amount) / $barMax) * 100));
                        @endphp
                        <div class="yk-inf__row">
                            <span>{{ $period == 0 ? 'Today' : now()->year + (int) $period }}</span>
                            <span class="yk-inf__track" aria-hidden="true">
                                <i class="yk-inf__base-bar" style="width: {{ $baseWidth }}%"></i>
                                <i class="yk-inf__rise-bar" style="width: {{ $riseWidth }}%"></i>
                            </span>
                            <strong>{{ $compact($projectedCost) }}</strong>
                        </div>
                    @endforeach
                @else
                    <p class="yk-inf__note">{{ $chart['reason'] }}</p>
                @endif
                <p class="yk-inf__nudge">To keep up, your savings need to grow faster than {{ rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') }}% a year.</p>
            </section>

            <div class="yk-inf__pro">
                <p>Make your money work harder<span>Book a session with our AMFI-registered mutual fund distributor.</span></p>
                <a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session</a>
            </div>
            <p class="yk-inf__note">Estimate only, not financial advice. Returns are not guaranteed.</p>

            <details class="yk-inf__details">
                <summary>Detailed year-wise chart and projection table</summary>
                @include('frontend.sections.pfm.partials.inflation-chart', [
                    'chart' => $chart,
                    'inputs' => $inputs,
                    'result' => $result,
                    'chartId' => 'yk-inf-detail-chart',
                ])
            </details>

            <div class="yk-inf__actions">
                <form method="post" action="{{ route($tool['route'].'.save') }}">
                    @csrf
                    <button class="yk-inf__action yk-inf__action--primary" type="submit">Save result</button>
                </form>
                <a class="yk-inf__action" href="{{ route($tool['route']) }}">Edit</a>
                @auth('user')
                    <form method="post" action="{{ route($tool['route'].'.save') }}">
                        @csrf
                        <input type="hidden" name="as_draft" value="1">
                        <button class="yk-inf__action" type="submit">Save as draft</button>
                    </form>
                    <a class="yk-inf__action" href="{{ route($tool['route'].'.history') }}">View history</a>
                @endauth
                <form method="post" action="{{ route($tool['route'].'.new-test') }}">
                    @csrf
                    <button class="yk-inf__action" type="submit">New</button>
                </form>
            </div>
        </section>
    </div>
</main>
@push('scripts')
    <script src="{{ asset('frontend/assets/js/yuktione-inflation-calculator.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-inflation-calculator.js')) }}" defer></script>
@endpush
@endsection
