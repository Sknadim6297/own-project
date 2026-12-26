@php
    use App\Services\Payments\PaymentGatewaySupport;
    $sandboxNotice = PaymentGatewaySupport::sandboxCheckoutDisclaimer();
@endphp
@if($sandboxNotice)
    <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 mb-3" role="status">
        <strong>{{ $sandboxNotice }}</strong>
    </div>
@endif