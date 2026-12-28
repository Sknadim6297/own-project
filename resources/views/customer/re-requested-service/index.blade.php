@extends('customer.layout.layout')

@section('title', 'Re-requested Services | YuktiOne')

@section('content')
<div class="space-y-4">
    <h1 class="text-2xl font-bold text-brand-950">Re-requested Services</h1>
    @forelse($reRequestedServices as $service)
        <article class="rounded-2xl border border-brand-100 bg-white p-5 shadow-card">
            <h2 class="font-semibold">{{ $service->service_name }}</h2>
            <p class="text-sm text-slate-600">{{ $service->professional->name ?? 'Professional' }} · {{ ucfirst($service->payment_status) }}</p>
            <a href="{{ route('user.customer.re-requested-service.show', $service->id) }}" class="mt-3 inline-flex text-sm font-semibold text-brand-primary">View details</a>
        </article>
    @empty
        <p class="text-sm text-slate-600">No re-requested services found.</p>
    @endforelse
    {{ $reRequestedServices->links() }}
</div>
@endsection
