@php
    $latest = $items->first();
    $latestOutputs = $latest && is_array($latest->outputs) ? $latest->outputs : [];
    $latestFreeCash = (float) ($latestOutputs['free_cash'] ?? 0);
    $compactMoney = static function ($value): string {
        $amount = abs((float) $value);
        if ($amount >= 10000000) {
            $scaled = number_format($amount / 10000000, 2, '.', '');

            return '₹'.rtrim(rtrim($scaled, '0'), '.').' Cr';
        }
        if ($amount >= 100000) {
            $scaled = number_format($amount / 100000, 2, '.', '');

            return '₹'.rtrim(rtrim($scaled, '0'), '.').'L';
        }
        if ($amount >= 1000) {
            $scaled = number_format($amount / 1000, 1, '.', '');

            return '₹'.rtrim(rtrim($scaled, '0'), '.').'K';
        }

        return '₹'.number_format($amount, 0);
    };
    $latestCash = ($latestFreeCash < 0 ? '−' : '').$compactMoney($latestFreeCash);
@endphp
<div class="yk-mmp">
    <section class="yk-mmp__card" aria-labelledby="mmp-history-title">
        <div class="yk-mmp__heading yk-mmp__history-heading">
            <a class="yk-mmp__text-link" href="{{ route($tool['route']) }}">← Back</a>
            <div class="yk-mmp__history-title-group">
                <small>Calculation History</small>
                <h1 id="mmp-history-title">Saved results</h1>
            </div>
        </div>
        <p class="yk-mmp__history-lead">View and manage your previously saved monthly financial plans.</p>

        <div class="yk-mmp__history-summary">
            <div>
                <span>Saved plans</span>
                <strong>{{ $items->total() }}</strong>
            </div>
            <div>
                <span>Latest free cash</span>
                <strong class="{{ $latestFreeCash < 0 ? 'is-negative' : '' }}">{{ $latest ? $latestCash : '—' }}</strong>
            </div>
        </div>

        <div class="yk-mmp__history-toolbar">
            <p>{{ $items->total() }} saved {{ $items->total() === 1 ? 'calculation' : 'calculations' }}</p>
            @include('frontend.sections.pfm.partials.new-calculation-action', [
                'tool' => $tool,
                'toolKey' => $toolKey,
                'confirm' => (bool) $unsavedWork,
                'buttonClass' => 'yk-mmp__action yk-mmp__action--primary',
            ])
        </div>

        @if (session('status'))
            <p class="yk-mmp__notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p class="yk-mmp__error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($items->isEmpty())
            <div class="yk-mmp__history-empty" role="status">
                <span class="yk-mmp__history-empty-icon" aria-hidden="true">₹</span>
                <b>No saved plans yet</b>
                <p>No saved calculations yet. Create your first monthly financial plan to start tracking your income, expenses and investments.</p>
                <a class="yk-mmp__action yk-mmp__action--primary" href="{{ route($tool['route']) }}">Start a plan</a>
            </div>
        @else
            <ul class="yk-pfm__history yk-mmp__history">
                @foreach ($items as $item)
                    @include('frontend.sections.pfm.partials.history-card', [
                        'item' => $item,
                        'tool' => $tool,
                        'toolKey' => $toolKey,
                        'timezone' => $timezone,
                    ])
                @endforeach
            </ul>
            @if ($items->hasPages())
                <div class="yk-pagination-wrap">{{ $items->withQueryString()->links() }}</div>
            @endif
        @endif
        <p class="yk-mmp__footnote">Saved to your YuktiOne account.</p>
    </section>
</div>
