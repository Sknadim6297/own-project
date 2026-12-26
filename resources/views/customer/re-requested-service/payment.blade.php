@extends('customer.layout.layout')

@section('title', 'Pay Re-requested Service | YuktiOne')

@section('content')
<div class="mx-auto max-w-xl rounded-2xl border border-brand-100 bg-white p-6 shadow-card">
    <h1 class="text-2xl font-bold text-brand-950">Complete Payment</h1>
    <p class="mt-2 text-sm text-slate-600">{{ $reRequestedService->service_name }}</p>
    <p class="mt-4 text-lg font-semibold">₹{{ number_format((float) $reRequestedService->total_amount, 2) }}</p>
    @if(session('error'))
        <p class="mt-3 text-sm text-red-600">{{ session('error') }}</p>
    @endif
    <div class="mt-4">@include('components.yuktione.cashfree-sandbox-notice')</div>
    <button type="button" id="pay-button" class="mt-6 inline-flex min-h-11 items-center justify-center rounded-full bg-brand-primary px-5 text-sm font-semibold text-white">
        Pay Securely
    </button>
</div>
@endsection

@section('scripts')
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('pay-button');
    const cashfree = Cashfree({ mode: @json($cashfreeMode ?? 'sandbox') });
    const verify = () => {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = @json(route('user.customer.re-requested-service.process-payment', $reRequestedService->id));
        form.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}">' +
            '<input type="hidden" name="cashfree_order_id" value="{{ $order['id'] }}">';
        document.body.appendChild(form);
        form.submit();
    };
    button.addEventListener('click', function () {
        button.disabled = true;
        cashfree.checkout({
            paymentSessionId: @json($paymentSessionId),
            redirectTarget: '_modal',
        }).then(verify).catch(verify);
    });
    @if(request('cashfree_order_id'))
        verify();
    @endif
});
</script>
@endsection
