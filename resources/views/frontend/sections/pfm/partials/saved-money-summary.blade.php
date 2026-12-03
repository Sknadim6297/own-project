@php
    $inputs = is_array($inputs ?? null) ? $inputs : [];
    $result = is_array($result ?? null) ? $result : [];
    $money = fn ($value) => '₹'.number_format((float) $value, 2);
    $moneySigned = function ($value) use ($money) {
        $n = (float) $value;

        return ($n < 0 ? '−' : '').$money(abs($n));
    };
    $has = static fn (string $key): bool => array_key_exists($key, $inputs) && $inputs[$key] !== null && $inputs[$key] !== '';
    $income = (float) ($inputs['monthly_income'] ?? 0);
    $essential = (float) ($inputs['essential_expenses'] ?? 0);
    $lifestyle = (float) ($inputs['lifestyle_expenses'] ?? 0);
    $emis = $has('emis') ? (float) $inputs['emis'] : null;
    $other = $has('other_recurring') ? (float) $inputs['other_recurring'] : null;
    $investments = (float) ($inputs['investments'] ?? 0);
    $totalExpenses = array_key_exists('total_expenses', $result)
        ? (float) $result['total_expenses']
        : ($essential + $lifestyle + ($emis ?? 0) + ($other ?? 0));
    $freeCash = (float) ($result['free_cash'] ?? 0);
    $outflow = (float) ($result['total_outflow'] ?? ($totalExpenses + $investments));
    $tones = is_array($result['metric_tones'] ?? null) ? $result['metric_tones'] : [];
@endphp

@if ($toolKey === 'monthly-money-planner')
    <section class="yk-pfm__saved-summary" aria-labelledby="pfm-saved-summary-heading">
        <h2 id="pfm-saved-summary-heading" class="yk-pfm__section-title">Financial allocation breakdown</h2>
        <dl class="yk-pfm__input-grid">
            <div class="yk-pfm__input-grid-item--{{ $tones['income'] ?? 'good' }}">
                <dt>Total income</dt>
                <dd>{{ $money($income) }}</dd>
            </div>
            <div>
                <dt>Total expenses</dt>
                <dd>{{ $money($totalExpenses) }}</dd>
            </div>
            <div>
                <dt>EMI obligations</dt>
                <dd>{{ $emis === null ? '—' : $money($emis) }}</dd>
            </div>
            <div>
                <dt>Other recurring commitments</dt>
                <dd>{{ $other === null ? '—' : $money($other) }}</dd>
            </div>
            <div>
                <dt>Monthly investments</dt>
                <dd>{{ $money($investments) }}</dd>
            </div>
            <div class="yk-pfm__input-grid-item--{{ $tones['total_outflow'] ?? 'neutral' }}">
                <dt>Total outflow</dt>
                <dd>{{ $money($outflow) }}</dd>
            </div>
            <div class="{{ $freeCash < 0 ? 'yk-pfm__input-grid-item--bad' : '' }}">
                <dt>Available cash (free cash)</dt>
                <dd>{{ $moneySigned($freeCash) }}</dd>
            </div>
            <div class="yk-pfm__input-grid-item--{{ $tones['savings_rate'] ?? 'neutral' }}">
                <dt>Savings rate</dt>
                <dd>{{ number_format((float) ($result['savings_rate_percent'] ?? 0), 2) }}%</dd>
            </div>
        </dl>
    </section>
@endif
