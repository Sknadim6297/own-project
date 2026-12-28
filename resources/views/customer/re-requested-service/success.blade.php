@extends('customer.layout.layout')

@section('title', 'Payment Successful | YuktiOne')

@section('content')
<div class="mx-auto max-w-xl rounded-2xl border border-brand-100 bg-white p-6 shadow-card">
    <h1 class="text-2xl font-bold text-brand-950">Payment Successful</h1>
    <p class="mt-2 text-sm text-slate-600">{{ $reRequestedService->service_name }} is marked as paid.</p>
    <a href="{{ route('user.customer.re-requested-service.index') }}" class="mt-6 inline-flex min-h-11 items-center rounded-full bg-brand-primary px-5 text-sm font-semibold text-white">Back to re-requested services</a>
</div>
@endsection
