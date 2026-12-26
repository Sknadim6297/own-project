@extends('customer.layout.layout')

@section('title', 'Re-requested Service Invoice | YuktiOne')

@section('content')
<div class="mx-auto max-w-xl rounded-2xl border border-brand-100 bg-white p-6 shadow-card">
    <h1 class="text-2xl font-bold text-brand-950">Invoice</h1>
    <p class="mt-2">{{ $reRequestedService->service_name }}</p>
    <p class="mt-1">Paid: ₹{{ number_format((float) $reRequestedService->total_amount, 2) }}</p>
    <p class="mt-1 text-sm text-slate-600">Payment ID: {{ $reRequestedService->payment_id }}</p>
</div>
@endsection
