@php
    $money = fn ($value) => '₹'.number_format((float) $value, 2);
    $inputs = is_array($inputs ?? null) ? $inputs : [];
    $chartId = 'pfm-chart-'.preg_replace('/[^a-z0-9\-]+/', '-', $toolKey);
@endphp

@if ($toolKey === 'monthly-money-planner')
    @php
        $entered = static fn (string $key): bool => array_key_exists($key, $inputs) && $inputs[$key] !== null && $inputs[$key] !== '';
        $income = max(0, (float) ($inputs['monthly_income'] ?? 0));
        $essential = max(0, (float) ($inputs['essential_expenses'] ?? 0));
        $lifestyle = max(0, (float) ($inputs['lifestyle_expenses'] ?? 0));
        $emis = $entered('emis') ? max(0, (float) $inputs['emis']) : null;
        $other = $entered('other_recurring') ? max(0, (float) $inputs['other_recurring']) : null;
        $investments = max(0, (float) ($inputs['investments'] ?? 0));
        $freeCash = (float) ($result['free_cash'] ?? 0);
        $bars = array_values(array_filter([
            ['label' => 'Income', 'value' => $income, 'color' => '#2fa37c', 'show_zero' => true],
            ['label' => 'Essential', 'value' => $essential, 'color' => '#6e0b3c', 'show_zero' => true],
            ['label' => 'Lifestyle', 'value' => $lifestyle, 'color' => '#c3196b', 'show_zero' => true],
            $emis === null ? null : ['label' => 'EMIs', 'value' => $emis, 'color' => '#e0a73f', 'show_zero' => true],
            $other === null ? null : ['label' => 'Other', 'value' => $other, 'color' => '#efe0e8', 'show_zero' => true],
            ['label' => 'Invested', 'value' => $investments, 'color' => '#8a0f4d', 'show_zero' => true],
            ['label' => 'Free cash', 'value' => max(0, $freeCash), 'color' => '#1f1f1f', 'show_zero' => $freeCash >= 0],
        ]));
        $max = max(1, $income, ...array_column($bars, 'value'));
        $slot = count($bars) > 0 ? min(48, 340 / count($bars)) : 48;
        // Compact Indian labels for the values above the bars (₹50K, ₹1.2L).
        $short = function (float $v): string {
            $trim = fn (float $x, int $d) => rtrim(rtrim(number_format($x, $d, '.', ''), '0'), '.');
            if ($v >= 1e7) {
                return '₹'.$trim($v / 1e7, 2).'Cr';
            }
            if ($v >= 1e5) {
                return '₹'.$trim($v / 1e5, 2).'L';
            }
            if ($v >= 1e3) {
                return '₹'.$trim($v / 1e3, 1).'K';
            }

            return '₹'.number_format($v);
        };
    @endphp
    <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title">
        <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">Monthly money picture</figcaption>
        <svg viewBox="0 0 360 190" role="img" aria-label="Bar chart of monthly money allocation" preserveAspectRatio="xMidYMid meet">
            <line x1="4" x2="356" y1="150" y2="150" stroke="#efe0e8" stroke-width="1.5"></line>
            @foreach ($bars as $i => $bar)
                @php
                    $h = ($bar['value'] / $max) * 118;
                    $x = 10 + ($i * $slot);
                    $y = 150 - $h;
                    $label = ($bar['value'] <= 0 && empty($bar['show_zero'])) ? '' : $short($bar['value']);
                @endphp
                <rect x="{{ $x }}" y="{{ $y }}" width="{{ max(24, $slot - 14) }}" height="{{ max(1, $h) }}" rx="6" fill="{{ $bar['color'] }}"></rect>
                @if ($label !== '')
                    <text x="{{ $x + max(12, ($slot - 14) / 2) }}" y="{{ max(12, $y - 6) }}" text-anchor="middle" font-size="10" font-weight="700" fill="#1f1f1f">{{ $label }}</text>
                @endif
                <text x="{{ $x + max(12, ($slot - 14) / 2) }}" y="168" text-anchor="middle" font-size="10" fill="#6b6b7a">{{ $bar['label'] }}</text>
            @endforeach
        </svg>
        <p class="yk-pfm__chart-note">Monthly income {{ $money($income) }}. Bars use your entered amounts{{ $freeCash < 0 ? '; free cash is negative so that bar is empty.' : '.' }}</p>
    </figure>

@elseif ($toolKey === 'net-worth-calculator')
    @php
        $assets = max(0, (float) ($result['total_assets'] ?? 0));
        $liabilities = max(0, (float) ($result['total_liabilities'] ?? 0));
        $total = max(1, $assets + $liabilities);
        $assetPct = ($assets / $total) * 100;
        $debtPct = ($liabilities / $total) * 100;
    @endphp
    <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title">
        <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">Assets vs liabilities</figcaption>
        <div class="yk-pfm__stack" role="img" aria-label="Assets {{ number_format($assetPct, 1) }} percent, liabilities {{ number_format($debtPct, 1) }} percent">
            <span class="yk-pfm__stack-seg yk-pfm__stack-seg--teal" style="width: {{ $assetPct }}%"></span>
            <span class="yk-pfm__stack-seg yk-pfm__stack-seg--navy" style="width: {{ $debtPct }}%"></span>
        </div>
        <p class="yk-pfm__chart-note">Assets {{ $money($assets) }} · Liabilities {{ $money($liabilities) }}</p>
    </figure>

@elseif ($toolKey === 'emergency-fund-calculator')
    {{-- Progress + metrics are rendered in emergency-summary (Task 30). --}}

@elseif ($toolKey === 'financial-goal-calculator')
    @php
        $corpus = max(0, (float) ($result['required_corpus'] ?? 0));
        $existingFv = max(0, (float) ($result['future_value_existing'] ?? 0));
        $gap = max(0, (float) ($result['funding_gap'] ?? 0));
        $total = max(1, $corpus);
        $fundedPct = min(100, ($existingFv / $total) * 100);
        $gapPct = min(100, ($gap / $total) * 100);
    @endphp
    <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title">
        <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">Goal funding mix</figcaption>
        <div class="yk-pfm__stack" role="img" aria-label="Existing savings cover {{ number_format($fundedPct, 1) }} percent; gap {{ number_format($gapPct, 1) }} percent">
            <span class="yk-pfm__stack-seg yk-pfm__stack-seg--teal" style="width: {{ $fundedPct }}%"></span>
            <span class="yk-pfm__stack-seg yk-pfm__stack-seg--warn" style="width: {{ $gapPct }}%"></span>
        </div>
        <p class="yk-pfm__chart-note">Covered {{ $money($existingFv) }} · Gap {{ $money($gap) }}</p>
    </figure>

@elseif ($toolKey === 'debt-emi-calculator')
    @php
        $purchaseAmount = max(0, (float) ($result['purchase_amount'] ?? $inputs['principal'] ?? 0));
        $downPayment = max(0, (float) ($result['down_payment'] ?? $inputs['down_payment'] ?? 0));
        $principal = max(0, (float) ($result['financed_principal'] ?? max(0, $purchaseAmount - $downPayment)));
        $interest = max(0, (float) ($result['standard_interest'] ?? 0));
        $noLoan = (bool) ($result['no_loan'] ?? ($principal <= 0));
        $total = max(1, $principal + $interest);
        $pPct = ($principal / $total) * 100;
        $iPct = ($interest / $total) * 100;
        $saved = max(0, (float) ($result['interest_saved'] ?? 0));
    @endphp
    @if ($noLoan)
        <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title">
            <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">No loan required</figcaption>
            <p class="yk-pfm__chart-note">Purchase {{ $money($purchaseAmount) }} is covered entirely by the down payment. There is no financed principal or loan interest.</p>
        </figure>
    @else
        <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title">
            <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">EMI repayment breakdown</figcaption>
            <div class="yk-pfm__stack" role="img" aria-label="Financed principal {{ number_format($pPct, 1) }} percent, interest {{ number_format($iPct, 1) }} percent">
                <span class="yk-pfm__stack-seg yk-pfm__stack-seg--teal" style="width: {{ $pPct }}%"></span>
                <span class="yk-pfm__stack-seg yk-pfm__stack-seg--navy" style="width: {{ $iPct }}%"></span>
            </div>
            <p class="yk-pfm__chart-note">
                Purchase {{ $money($purchaseAmount) }}
                · Down payment {{ $money($downPayment) }}
                · Financed {{ $money($principal) }}
                · Interest {{ $money($interest) }}
                @if ($saved > 0) · Interest saved with extra payments {{ $money($saved) }}@endif
            </p>
        </figure>
    @endif

@elseif ($toolKey === 'retirement-calculator')
    @php
        $corpus = max(0, (float) ($result['required_corpus'] ?? 0));
        $assetsFv = max(0, (float) ($result['future_value_assets'] ?? 0));
        $gap = max(0, (float) ($result['funding_gap'] ?? 0));
        $readiness = (int) ($result['readiness_score'] ?? 0);
        $total = max(1, $corpus);
        $assetPct = min(100, ($assetsFv / $total) * 100);
        $gapPct = min(100, ($gap / $total) * 100);
    @endphp
    <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title">
        <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">Retirement readiness</figcaption>
        <div class="yk-pfm__readiness" role="img" aria-label="Readiness score {{ $readiness }} percent">
            <strong>{{ $readiness }}%</strong>
            <span>readiness</span>
        </div>
        <div class="yk-pfm__stack" aria-hidden="true">
            <span class="yk-pfm__stack-seg yk-pfm__stack-seg--teal" style="width: {{ $assetPct }}%"></span>
            <span class="yk-pfm__stack-seg yk-pfm__stack-seg--warn" style="width: {{ $gapPct }}%"></span>
        </div>
        <p class="yk-pfm__chart-note">Projected assets {{ $money($assetsFv) }} · Gap {{ $money($gap) }}</p>
    </figure>

@elseif ($toolKey === 'inflation-calculator')
    @include('frontend.sections.pfm.partials.inflation-chart', [
        'inputs' => $inputs,
        'result' => $result,
        'chartId' => $chartId,
    ])

@elseif ($toolKey === 'savings-investment-calculator')
    @php
        $siChartHas = static fn (string $key): bool => array_key_exists($key, $result) && $result[$key] !== null && $result[$key] !== '';
        $invested = $siChartHas('invested') ? (float) $result['invested'] : null;
        $gains = $siChartHas('gains') ? (float) $result['gains'] : null;
        $corpus = $siChartHas('corpus') ? (float) $result['corpus'] : null;
        $negativeGains = $gains !== null && $gains < -0.005;
        $canMix = $corpus !== null && $corpus > 0.005 && $invested !== null && $gains !== null && ! $negativeGains;
        $invPct = $canMix ? min(100, max(0, ($invested / $corpus) * 100)) : 0;
        $gainPct = $canMix ? min(100, max(0, (max(0.0, $gains) / $corpus) * 100)) : 0;
    @endphp
    <figure class="yk-pfm__chart" aria-labelledby="{{ $chartId }}-title" data-yk-si-chart>
        <figcaption id="{{ $chartId }}-title" class="yk-pfm__chart-title">Investment growth mix</figcaption>
        @if ($canMix)
            <div class="yk-pfm__stack" role="img" aria-label="Total invested {{ number_format($invPct, 1) }} percent, estimated returns {{ number_format($gainPct, 1) }} percent of maturity">
                <span class="yk-pfm__stack-seg yk-pfm__stack-seg--navy" style="width: {{ $invPct }}%"></span>
                <span class="yk-pfm__stack-seg yk-pfm__stack-seg--teal" style="width: {{ $gainPct }}%"></span>
            </div>
            <p class="yk-pfm__chart-note">
                Total invested {{ $money($invested) }}
                · Estimated returns {{ $money(max(0, $gains)) }}
                · Estimated maturity {{ $money($corpus) }}
            </p>
        @elseif ($negativeGains)
            <p class="yk-pfm__chart-note" role="status">
                A contribution-versus-return mix chart is not shown because estimated returns are negative under the entered assumptions.
                Total invested {{ $invested !== null ? $money($invested) : 'Unavailable' }}
                · Estimated change {{ $money($gains) }}
                · Estimated maturity {{ $corpus !== null ? $money($corpus) : 'Unavailable' }}
            </p>
        @else
            <p class="yk-pfm__chart-note" role="status">Investment mix chart is unavailable for this calculation snapshot.</p>
        @endif
    </figure>
@endif
