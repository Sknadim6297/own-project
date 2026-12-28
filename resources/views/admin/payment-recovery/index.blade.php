@extends('admin.layouts.layout')

@section('title', 'Payment Recovery')

@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between my-4 flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-semibold fs-18 mb-1">Payment Recovery</h1>
                <p class="text-muted mb-0">Captured Cashfree payments with unresolved bookings, slot conflicts, failed finalization, or pending review.</p>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-md-3"><div class="card custom-card"><div class="card-body"><div class="text-muted">Open recoveries</div><div class="fs-4 fw-semibold">{{ $counts['all'] }}</div></div></div></div>
            <div class="col-md-3"><div class="card custom-card"><div class="card-body"><div class="text-muted">Failed finalization</div><div class="fs-4 fw-semibold">{{ $counts['recovery_required'] }}</div></div></div></div>
            <div class="col-md-3"><div class="card custom-card"><div class="card-body"><div class="text-muted">Awaiting customer</div><div class="fs-4 fw-semibold">{{ $counts['awaiting_customer'] }}</div></div></div></div>
            <div class="col-md-3"><div class="card custom-card"><div class="card-body"><div class="text-muted">Refund review</div><div class="fs-4 fw-semibold">{{ $counts['refund_review'] }}</div></div></div></div>
        </div>

        <div class="card custom-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div class="card-title mb-0">Unresolved captured payments</div>
                <form method="GET" class="d-flex gap-2">
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All unresolved</option>
                        <option value="recovery_required" @selected($status === 'recovery_required')>Failed finalization</option>
                        <option value="awaiting_customer" @selected($status === 'awaiting_customer')>Awaiting customer</option>
                        <option value="refund_review" @selected($status === 'refund_review')>Refund review</option>
                        <option value="captured" @selected($status === 'captured')>Captured</option>
                    </select>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Source</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Reason</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $order)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $order->merchant_order_id }}</div>
                                        <small class="text-muted">{{ $order->gateway_payment_id ?: 'No payment id' }}</small>
                                    </td>
                                    <td>{{ str_replace('_', ' ', $order->source) }}</td>
                                    <td>₹{{ number_format($order->expected_amount_paise / 100, 2) }}</td>
                                    <td>{{ str_replace('_', ' ', $order->status) }}</td>
                                    <td>{{ $order->recovery_reason ?: '—' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('admin.payment-recovery.show', $order->merchant_order_id) }}" class="btn btn-sm btn-primary">Review</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">No captured payments currently need recovery.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($orders->hasPages())
                <div class="card-footer">{{ $orders->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
