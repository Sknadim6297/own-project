@php
    $money = fn ($amount) => '₹'.number_format((float) $amount, 2);
@endphp
<dl class="ykb-rows">
    @if ($c['fee'] !== null)
        <div class="ykb-row"><dt>Consultation fee</dt><dd>{{ $money($c['fee']) }}</dd></div>
    @endif
    @foreach ($c['taxes'] as $label => $amount)
        <div class="ykb-row"><dt>{{ $label }}</dt><dd>{{ $money($amount) }}</dd></div>
    @endforeach
</dl>
@if ($c['total'] !== null)
    <div class="ykb-total">
        <span>{{ $totalLabel }}<small>Inclusive of all taxes</small></span>
        <strong>{{ $money($c['total']) }}</strong>
    </div>
@endif
