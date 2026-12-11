@php
    $income = (float) ($inputs['monthly_income'] ?? 0);
    $needs = (float) ($inputs['essential_expenses'] ?? 0);
    $wants = (float) ($inputs['lifestyle_expenses'] ?? 0);
    $emis = (float) ($inputs['emis'] ?? 0);
    $investments = (float) ($inputs['investments'] ?? 0);
    $free = (float) ($result['free_cash'] ?? 0);
    $outflow = (float) ($result['total_outflow'] ?? ($income - $free));
    $savedRate = $income > 0 ? ($investments + max($free, 0)) / $income * 100 : 0;
    $emiRatio = $income > 0 ? $emis / $income : 0;
    if ($free < 0) {
        $health = 'Overspending';
        $healthMessage = 'You spend more than you earn. Start with wants and EMIs.';
        $healthTone = '#ff8a80';
    } elseif ($emiRatio > 0.4) {
        $health = 'EMIs too high';
        $healthMessage = 'EMIs take more than 40% of your income.';
        $healthTone = '#ffcc80';
    } elseif ($savedRate < 10) {
        $health = 'Stretched';
        $healthMessage = 'Try to save at least 20% of your income.';
        $healthTone = '#ffcc80';
    } elseif ($savedRate < 25) {
        $health = 'Getting there';
        $healthMessage = 'You are saving. Aim for 25% or more.';
        $healthTone = '#fff59d';
    } elseif ($savedRate <= 55) {
        $health = 'Healthy';
        $healthMessage = 'Saving 25% to 55% of income is a healthy range.';
        $healthTone = '#a5f2c4';
    } else {
        $health = 'Excellent';
        $healthMessage = 'You save more than half your income. Well done.';
        $healthTone = '#a5f2c4';
    }
    $money = static function ($value): string {
        $amount = (string) abs((int) round((float) $value));
        if (strlen($amount) > 3) {
            $head = substr($amount, 0, -3);
            $amount = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head).','.substr($amount, -3);
        }

        return '₹'.$amount;
    };
    $compactMoney = static function ($value): string {
        $amount = abs((float) $value);
        if ($amount >= 10000000) {
            $scaled = number_format($amount / 10000000, 2, '.', '');
            $scaled = rtrim(rtrim($scaled, '0'), '.');

            return '₹'.$scaled.' Cr';
        }
        if ($amount >= 100000) {
            $scaled = number_format($amount / 100000, 2, '.', '');
            $scaled = rtrim(rtrim($scaled, '0'), '.');

            return '₹'.$scaled.'L';
        }
        if ($amount >= 1000) {
            $scaled = number_format($amount / 1000, 1, '.', '');
            $scaled = rtrim(rtrim($scaled, '0'), '.');

            return '₹'.$scaled.'K';
        }

        return '₹'.number_format($amount, 0);
    };
    $parts = [
        ['Needs', $needs, '#3d434d'],
        ['Wants', $wants, '#d9709d'],
        ['EMIs', $emis, '#e7a83a'],
        ['Invested', $investments, '#8f96a1'],
    ];
    $legendParts = array_values(array_filter($parts, static fn (array $part): bool => $part[1] > 0));
    if ($free > 0) {
        $legendParts[] = ['Left over', $free, '#2e9e6e'];
    }
    $chartScale = max($income, $outflow, 1) * 1.3;
    $chartWidth = static fn (float $amount): float => $amount / $chartScale * 100;
    $incomePercent = $income > 0 ? $income : 0;
    $incomeWidth = $chartWidth($income);
    $outflowWidth = $chartWidth($outflow);
    $gapLeft = $chartWidth(min($income, $outflow));
    $gapWidth = $chartWidth(abs($free));
    $halfFreeCash = round(max($free, 0) / 1000) * 500;
    $monthlyReturn = 0.12 / 12;
    $futureValue = $halfFreeCash > 0
        ? $halfFreeCash * (((1 + $monthlyReturn) ** 120 - 1) / $monthlyReturn)
        : 0;
    $shareText = sprintf(
        'My month: income %s, spending %s, EMIs %s, investing %s. Free cash %s, saving %s%%. Planned with YuktiOne Monthly Money Planner.',
        $money($income),
        $money($needs + $wants),
        $money($emis),
        $money($investments),
        ($free < 0 ? '−' : '').$money($free),
        number_format($savedRate, 0)
    );
@endphp
<div class="yk-mmp">
    <div class="yk-mmp__card">
        @if ($errors->any())
            <p class="yk-mmp__error" role="alert">{{ $errors->first() }}</p>
        @endif
        @if ($editing)
            <p class="yk-mmp__notice" role="status">Preview only — the saved calculation is unchanged until you Save Changes.</p>
        @endif

        <div class="yk-mmp__heading">
            <h1>Your money picture</h1>
            <button class="yk-mmp__text-link" type="button" data-mmp-share aria-expanded="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 10.5l6.8-4M8.6 13.5l6.8 4"/></svg>
                Share
            </button>
        </div>
        <div class="yk-mmp__share" data-mmp-share-panel hidden>
            <button type="button" data-mmp-copy>Copy text</button>
            <a data-mmp-whatsapp target="_blank" rel="noopener">WhatsApp</a>
            <a data-mmp-email target="_blank" rel="noopener">Email</a>
        </div>

        <section class="yk-mmp__result-hero" data-share-text="{{ $shareText }}">
            <div>
                <span>{{ $free < 0 ? 'Short every month' : 'Free cash each month' }}</span>
                <strong>{{ $free < 0 ? '−' : '' }}{{ $money($free) }}</strong>
                <small>{{ $free < 0 ? 'You spend '.$money($outflow).' but earn '.$money($income) : 'out of '.$money($income).' income, after spending, EMIs and investments' }}</small>
            </div>
            <div class="yk-mmp__result-stats">
                <div><span>You save</span><strong>{{ number_format($savedRate, 0) }}% of income</strong></div>
                <div>
                    <span>Money health</span>
                    <strong><span class="yk-mmp__health-badge"><i style="background:{{ $healthTone }}"></i>{{ $health }}</span></strong>
                </div>
            </div>
        </section>

        <section class="yk-mmp__result-box" aria-labelledby="mmp-flow-title">
            <h2 id="mmp-flow-title">Money in vs money out <small>· % of income on each bar</small></h2>
            <div class="yk-mmp__io">
                <div class="yk-mmp__io-labels" aria-hidden="true">
                    <span>Money in<small>Income</small></span>
                    <span>Money out<small>Spend + EMIs + invest</small></span>
                    <span>{{ $free < 0 ? 'Short by' : 'Left over' }}<small>{{ $free < 0 ? 'Net outflow' : 'Net inflow' }}</small></span>
                </div>
                <div class="yk-mmp__io-chart" role="img" aria-label="Income {{ $money($income) }}, outflow {{ $money($outflow) }}, {{ $free < 0 ? 'shortfall' : 'left over' }} {{ $money($free) }}">
                    <div class="yk-mmp__income-bar" style="width:{{ $incomeWidth }}%">
                        <i>100%</i>
                    </div>
                    <span class="yk-mmp__chart-value yk-mmp__chart-value--income" style="left:{{ $incomeWidth }}%">{{ $money($income) }}</span>

                    <div class="yk-mmp__outflow-bar" style="width:{{ $outflowWidth }}%">
                        @foreach ($parts as [$label, $amount, $color])
                            @if ($outflow > 0 && $amount > 0)
                                <i title="{{ $label }}" style="width:{{ $amount / $outflow * 100 }}%;background:{{ $color }}">
                                    @if ($amount / $chartScale * 100 >= 14){{ $compactMoney($amount) }}@endif
                                </i>
                            @endif
                        @endforeach
                    </div>
                    <span class="yk-mmp__chart-value yk-mmp__chart-value--outflow" style="left:{{ $outflowWidth }}%">{{ $money($outflow) }}</span>

                    @if (abs($free) > 0)
                        <div class="yk-mmp__gap {{ $free < 0 ? 'yk-mmp__gap--negative' : 'yk-mmp__gap--positive' }}"
                             style="left:{{ $gapLeft }}%;width:{{ $gapWidth }}%">
                            @if ($gapWidth >= 17)
                                {{ $free < 0 ? '−' : '+' }}{{ $compactMoney(abs($free)) }} · {{ $incomePercent > 0 ? number_format(abs($free) / $incomePercent * 100, 0) : 0 }}%
                            @elseif ($gapWidth >= 7)
                                {{ $free < 0 ? '−' : '+' }}{{ $compactMoney(abs($free)) }}
                            @endif
                        </div>
                    @endif
                    <span class="yk-mmp__income-line" style="left:{{ $incomeWidth }}%"><b>Income line</b></span>
                </div>
            </div>

            @if ($legendParts !== [])
                <div class="yk-mmp__legend" aria-label="Money out breakdown">
                    @foreach ($legendParts as [$label, $amount, $color])
                        <div class="yk-mmp__legend-item">
                            <i style="background:{{ $color }}"></i>
                            <span>{{ $label }} · {{ $incomePercent > 0 ? number_format($amount / $incomePercent * 100, 0) : 0 }}%</span>
                            <b>{{ $money($amount) }}</b>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="yk-mmp__net {{ $free < 0 ? 'yk-mmp__net--negative' : 'yk-mmp__net--positive' }}" role="status">
                <span>{{ $free < 0 ? 'Net outflow: you spend more than you earn' : 'Net inflow: you have money left every month' }}</span>
                <b>{{ $free < 0 ? '−' : '+' }}{{ $money(abs($free)) }}</b>
            </div>
        </section>

        <div class="yk-mmp__tip">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0 0 12 3z"/></svg>
            <p>{{ $healthMessage }}
                @if ($free > 0)
                    If you invest <b>half your free cash ({{ $money($halfFreeCash) }})</b> every month, it could grow to about <b>{{ $compactMoney($futureValue) }}</b> in 10 years at 12% a year.
                @else
                    Small cuts in wants can free up money to invest.
                @endif
            </p>
        </div>
        <div class="yk-mmp__advisor">
            <p>Make your money work harder<span>Book a session with our AMFI-registered mutual fund distributor.</span></p>
            <a href="{{ route('categories.index') }}">Book a session</a>
        </div>

        <div class="yk-mmp__actions {{ $authenticated && ! $editing ? 'yk-mmp__actions--draft' : '' }}">
            @if ($editing)
                <form method="post" action="{{ route($tool['route'].'.save') }}">@csrf<button class="yk-mmp__action yk-mmp__action--primary" type="submit">Save Changes</button></form>
                <form method="post" action="{{ route($tool['route'].'.recalculate') }}">@csrf<button class="yk-mmp__action" type="submit">Edit inputs</button></form>
                <form method="post" action="{{ route($tool['route'].'.cancel-edit') }}" onsubmit="return confirm('Discard unsaved edits? The saved calculation will not change.');">@csrf<button class="yk-mmp__action" type="submit">Cancel Edit</button></form>
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => true,
                    'buttonClass' => 'yk-mmp__action',
                ])
            @else
                <form method="post" action="{{ route($tool['route'].'.save') }}" @if ($authenticated) data-mmp-save="1" @endif>@csrf<button class="yk-mmp__action yk-mmp__action--primary" type="submit">{{ $authenticated ? 'Save Calculation' : 'Save Calculation (sign in)' }}</button></form>
                <form method="post" action="{{ route($tool['route'].'.recalculate') }}">@csrf<button class="yk-mmp__action" type="submit">Edit</button></form>
                <a class="yk-mmp__action" href="{{ route($tool['route'].'.history') }}">View history</a>
                @if ($authenticated)
                    <form method="post" action="{{ route($tool['route'].'.save') }}">@csrf<input type="hidden" name="as_draft" value="1"><button class="yk-mmp__action" type="submit">Save as draft</button></form>
                @endif
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => true,
                    'buttonClass' => 'yk-mmp__action',
                ])
            @endif
        </div>
    </div>
</div>
