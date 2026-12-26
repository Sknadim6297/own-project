@extends('customer.layout.layout')

@section('title', 'Re-requested Service | YuktiOne')

@section('content')
<div class="mx-auto max-w-xl rounded-2xl border border-brand-100 bg-white p-6 shadow-card">
    <h1 class="text-2xl font-bold text-brand-950">{{ $reRequestedService->service_name }}</h1>
    <p class="mt-2 text-sm text-slate-600">{{ $reRequestedService->professional->name ?? 'Professional' }}</p>
    <p class="mt-4">Amount: ₹{{ number_format((float) $reRequestedService->total_amount, 2) }}</p>
    <p class="mt-1 text-sm">Status: {{ ucfirst($reRequestedService->status) }} · {{ ucfirst($reRequestedService->payment_status) }}</p>
    @php
        $capturedReview = \App\Services\Payments\CashfreePaymentStatus::capturedUnresolvedFor('re_requested_service_id', (int) $reRequestedService->id);
    @endphp
    @if($capturedReview && $reRequestedService->payment_status !== 'paid')
        <p class="mt-6 text-sm font-semibold text-brand-950">Payment Received, Booking Under Review</p>
        <p class="mt-1 text-sm text-slate-600">Payment was received. Please do not pay again.</p>
    @elseif($reRequestedService->status === 'admin_approved' && $reRequestedService->payment_status === 'unpaid')
        <a href="{{ route('user.customer.re-requested-service.payment', $reRequestedService->id) }}" class="mt-6 inline-flex min-h-11 items-center rounded-full bg-brand-primary px-5 text-sm font-semibold text-white">Pay now</a>
    @endif
</div>
@endsection
