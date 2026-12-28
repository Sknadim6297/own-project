@php
    $view = \App\Support\Pfm\SavingsInvestmentPresentation::build(
        is_array($inputs ?? null) ? $inputs : [],
        is_array($result ?? null) ? $result : []
    );
    $projection = $view['projection'] ?? [];
    $points = $projection['points'] ?? [];
    $months = (int) ($view['months'] ?? 0);
    $years = (float) ($view['years'] ?? 0);
    $corpus = (float) ($view['corpus'] ?? 0);
    $invested = (float) ($view['invested'] ?? 0);
    $gains = (float) ($view['gains'] ?? 0);
    $initial = (float) ($view['initial'] ?? 0);
    $contribution = (float) ($view['contribution'] ?? 0);
    $returnPercent = (float) ($view['return_percent'] ?? 0);
    $frequency = (string) ($view['investment_frequency'] ?? 'monthly');
    $interval = \App\Services\Pfm\PfmCalculator::contributionIntervalMonths($frequency);
    $future = \App\Services\Pfm\PfmMath::futureValuePlanPeriodic(
        $initial,
        $contribution,
        $returnPercent / 100,
        $years + 5,
        $interval
    );
    $compact = static function (float $value): string {
        $value = round($value);
        if ($value >= 1e7) {
            return '₹'.rtrim(rtrim(number_format($value / 1e7, 2, '.', ''), '0'), '.').' Cr';
        }
        if ($value >= 1e5) {
            return '₹'.rtrim(rtrim(number_format($value / 1e5, 1, '.', ''), '0'), '.').'L';
        }
        if ($value >= 1e3) {
            return '₹'.rtrim(rtrim(number_format($value / 1e3, 1, '.', ''), '0'), '.').'K';
        }

        return '₹'.number_format($value, 0, '.', ',');
    };
    $inr = static function (float $value): string {
        $whole = (string) (int) round($value);
        if (strlen($whole) > 3) {
            $head = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($whole, 0, -3));
            $whole = $head.','.substr($whole, -3);
        }

        return '₹'.$whole;
    };
    $targets = array_values(array_unique([
        max(1, (int) round($years / 3)),
        max(1, (int) round(2 * $years / 3)),
        max(1, (int) round($years)),
    ]));
    $shareParts = [];
    if ($initial > 0) {
        $shareParts[] = $compact($initial).' once';
    }
    if ($contribution > 0) {
        $shareParts[] = $compact($contribution).'/month';
    }
    $shareText = 'Investing '.implode(' + ', $shareParts).' for '.$view['years_label'].' at '.$view['rate']['return'].' could grow to '.$inr($corpus).'. Worked out with YuktiOne Savings & Investment Calculator.';
    $editUrl = $editUrl ?? route($tool['route']);
@endphp
<div class="yksi-ref" data-yk-si-share>
    <div class="wrap">
        <div class="card">
            <section class="slide on" id="s2" aria-live="polite">
                <div class="hd">
                    <h1 id="pfm-results-heading">Your investment</h1>
                    <button class="link" type="button" data-yksi-share-toggle>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 10.5l6.8-4M8.6 13.5l6.8 4"/></svg>
                        Share
                    </button>
                </div>
                <div class="sheet" data-yksi-share-sheet>
                    <button type="button" data-yksi-copy>Copy text</button>
                    <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener" data-yksi-whatsapp>WhatsApp</a>
                    <a href="mailto:?subject={{ rawurlencode('My investment plan') }}&amp;body={{ rawurlencode($shareText) }}" target="_blank" rel="noopener" data-yksi-email>Email</a>
                </div>
                <div class="hero2">
                    <div><span>Could grow to, by {{ now()->year + (int) round($years) }}</span><b class="num">{{ $inr($corpus) }}</b><small>in {{ $view['years_label'] }} at {{ $view['rate']['return'] }} a year</small></div>
                    <div class="hs">
                        <div><span>Money you put in</span><b>{{ $compact($invested) }}</b></div>
                        <div><span>Growth on it</span><b>{{ $compact($gains) }} ({{ $invested > 0 ? number_format($corpus / $invested, 1) : '0.0' }}x)</b></div>
                    </div>
                </div>
                <div class="box">
                    <h2>Your money vs the growth</h2>
                    <div class="rows">
                        @foreach ($targets as $targetYear)
                            @php
                                $month = min($months, max(1, (int) round($months * $targetYear / max(1, $years))));
                                $point = $points[$month] ?? end($points);
                                $pointInvested = (float) ($point['invested'] ?? 0);
                                $pointGains = max(0, (float) ($point['gains'] ?? 0));
                                $investedWidth = min(100, max(0, $pointInvested / max(.01, $corpus) * 100));
                                $growthWidth = min(100 - $investedWidth, max(0, $pointGains / max(.01, $corpus) * 100));
                                $yearLabel = $targetYear === (int) round($years)
                                    ? 'Year '.$targetYear.' · '.(now()->year + $targetYear)
                                    : 'Year '.$targetYear;
                            @endphp
                            <div class="row">
                                <span>{{ $yearLabel }}</span>
                                <div class="t"><i style="width:{{ $investedWidth }}%;background:var(--sil3)"></i><i style="width:{{ $growthWidth }}%;background:var(--mag)"></i></div>
                                <b>{{ $compact((float) ($point['value'] ?? 0)) }}</b>
                            </div>
                        @endforeach
                        <div class="hint" style="display:flex;gap:14px;margin-top:2px">
                            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:var(--sil3);margin-right:5px"></i>Your money</span>
                            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:var(--mag);margin-right:5px"></i>Growth</span>
                        </div>
                    </div>
                    <p class="nudge">Stay 5 more years and it could become {{ $compact((float) $future['corpus']) }}.</p>
                </div>
                <div class="pro">
                    <p>Make your money work harder<span>Book a session with our AMFI-registered mutual fund distributor.</span></p>
                    <a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session</a>
                </div>
                <p class="note">Estimate only, not financial advice. Returns are not guaranteed.</p>
                <div class="cta">
                    @if (empty($savedPage))
                        <form method="post" action="{{ route($tool['route'].'.save') }}">
                            @csrf
                            <button class="tb pri" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/></svg>Save</button>
                        </form>
                    @else
                        <button class="tb pri" type="button" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/></svg>Saved</button>
                    @endif
                    <a class="tb" href="{{ $editUrl }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>{{ ! empty($savedPage) ? 'Edit & recalculate' : 'Edit' }}</a>
                    <a class="tb" href="{{ route($tool['route'].'.history') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>{{ ! empty($savedPage) ? 'Back to saved results' : 'View history' }}</a>
                    <form method="post" action="{{ route($tool['route'].'.new-test') }}">
                        @csrf
                        <button class="tb" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>New</button>
                    </form>
                </div>
                <span class="share-text" hidden data-yksi-share-text>{{ $shareText }}</span>
            </section>
        </div>
    </div>
</div>
