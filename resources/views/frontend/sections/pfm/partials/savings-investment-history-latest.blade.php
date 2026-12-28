@php
    $latestInputs = is_array($latest->inputs) ? $latest->inputs : [];
    $latestOutputs = is_array($latest->outputs) ? $latest->outputs : [];
    $latestView = \App\Support\Pfm\SavingsInvestmentPresentation::build($latestInputs, $latestOutputs);
    $latestWhen = optional($latest->updated_at)->timezone($timezone)?->format('d M Y, h:i A')
        ?: optional($latest->created_at)->timezone($timezone)?->format('d M Y, h:i A');
    $viewUrl = route($tool['route'].'.history.show', $latest);
@endphp
<section class="yk-pfm__si-latest" aria-labelledby="pfm-si-latest-heading">
    <div class="yk-pfm__si-latest-head">
        <div>
            <p class="yk-pfm__si-latest-kicker" id="pfm-si-latest-heading">Latest result</p>
            <p class="yk-pfm__si-latest-title">{{ $latestView['investment_type_label'] ?? 'Investment plan' }}</p>
            @if ($latestWhen)
                <p class="yk-pfm__history-dates"><span>Saved {{ $latestWhen }}</span></p>
            @endif
        </div>
        <p class="yk-pfm__si-latest-value">{{ $latestView['money']['corpus'] ?? '—' }}</p>
    </div>
    <dl class="yk-pfm__history-metrics yk-pfm__si-latest-metrics">
        <div class="yk-pfm__history-metric">
            <dt>Initial amount</dt>
            <dd>{{ ($latestView['money']['initial'] ?? '—') === 'Unavailable' ? '—' : $latestView['money']['initial'] }}</dd>
        </div>
        <div class="yk-pfm__history-metric">
            <dt>{{ $latestView['frequency_amount_label'] ?? 'Recurring' }}</dt>
            <dd>{{ ($latestView['money']['contribution'] ?? '—') === 'Unavailable' ? '—' : $latestView['money']['contribution'] }}</dd>
        </div>
        <div class="yk-pfm__history-metric">
            <dt>Duration</dt>
            <dd>{{ $latestView['years_label'] ?? '—' }}</dd>
        </div>
        <div class="yk-pfm__history-metric">
            <dt>Expected return</dt>
            <dd>{{ $latestView['rate']['return'] ?? '—' }} p.a.</dd>
        </div>
        <div class="yk-pfm__history-metric yk-pfm__history-metric--good">
            <dt>Est. investment value</dt>
            <dd>{{ $latestView['money']['corpus'] ?? '—' }}</dd>
        </div>
    </dl>
    <div class="yk-pfm__si-latest-actions">
        <a class="yk-pfm__btn" href="{{ $viewUrl }}">View result</a>
    </div>
</section>