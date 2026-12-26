@extends('admin.layouts.layout')

@section('title', 'Payment Recovery Detail')

@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between my-4 flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-semibold fs-18 mb-1">Payment Recovery</h1>
                <p class="text-muted mb-0">{{ $payment->merchant_order_id }}</p>
            </div>
            <a href="{{ route('admin.payment-recovery.index') }}" class="btn btn-outline-secondary">Back to recovery</a>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card custom-card">
                    <div class="card-header"><div class="card-title mb-0">Payment</div></div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Customer state</dt><dd class="col-sm-8">{{ $state['label'] }}</dd>
                            <dt class="col-sm-4">Gateway status</dt><dd class="col-sm-8">{{ str_replace('_', ' ', $payment->status) }}</dd>
                            <dt class="col-sm-4">Source</dt><dd class="col-sm-8">{{ str_replace('_', ' ', $payment->source) }}</dd>
                            <dt class="col-sm-4">Amount</dt><dd class="col-sm-8">₹{{ number_format($payment->expected_amount_paise / 100, 2) }} {{ $payment->currency }}</dd>
                            <dt class="col-sm-4">Cashfree payment</dt><dd class="col-sm-8">{{ $payment->gateway_payment_id ?: '—' }}</dd>
                            <dt class="col-sm-4">Recovery reason</dt><dd class="col-sm-8">{{ $payment->recovery_reason ?: '—' }}</dd>
                            <dt class="col-sm-4">Detail</dt><dd class="col-sm-8">{{ $payment->recovery_detail ?: '—' }}</dd>
                            <dt class="col-sm-4">Booking</dt><dd class="col-sm-8">{{ $booking ? '#'.$booking->id.' · '.$booking->payment_status : 'Not created' }}</dd>
                            <dt class="col-sm-4">Proposed slot</dt>
                            <dd class="col-sm-8">
                                @if(is_array($payment->proposed_slot))
                                    {{ $payment->proposed_slot['date'] ?? '' }} · {{ $payment->proposed_slot['time_slot'] ?? '' }}
                                    @if($payment->customer_approved_at)
                                        <span class="badge bg-success">Customer approved</span>
                                    @else
                                        <span class="badge bg-warning">Waiting for customer</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </dd>
                        </dl>
                    </div>
                </div>

                <div class="card custom-card">
                    <div class="card-header"><div class="card-title mb-0">Recovery history</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead><tr><th>When</th><th>Action</th><th>Actor</th><th>Detail</th></tr></thead>
                                <tbody>
                                    @forelse($history as $event)
                                        <tr>
                                            <td>{{ $event->created_at }}</td>
                                            <td>{{ str_replace('_', ' ', $event->action) }}</td>
                                            <td>{{ $event->actor_type }}{{ $event->actor_id ? ' #'.$event->actor_id : '' }}</td>
                                            <td>{{ $event->detail }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-muted text-center py-3">No recovery history yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card custom-card">
                    <div class="card-header"><div class="card-title mb-0">Safe recovery actions</div></div>
                    <div class="card-body d-grid gap-3">
                        <form method="POST" action="{{ route('admin.payment-recovery.retry', $payment->merchant_order_id) }}">
                            @csrf
                            <button class="btn btn-primary w-100" @disabled(in_array($payment->status, ['finalized', 'refund_review'], true))>Retry finalization</button>
                        </form>

                        <form method="POST" action="{{ route('admin.payment-recovery.propose-slot', $payment->merchant_order_id) }}" class="border rounded p-3">
                            @csrf
                            <div class="fw-semibold mb-2">Select alternative available slot</div>
                            <p class="text-muted small">The customer must approve this slot before a booking is created. Payment will not be collected again.</p>
                            <label class="form-label">Date</label>
                            <input type="date" name="date" class="form-control mb-2" required>
                            <label class="form-label">Time slot</label>
                            <input type="text" name="time_slot" class="form-control mb-2" placeholder="10:30 AM - 11:30 AM" required>
                            <button class="btn btn-outline-primary w-100">Propose slot for customer approval</button>
                        </form>

                        <form method="POST" action="{{ route('admin.payment-recovery.refund-review', $payment->merchant_order_id) }}" class="border rounded p-3">
                            @csrf
                            <div class="fw-semibold mb-2">Mark for refund review</div>
                            <p class="text-muted small">This records a review request only. It does not execute a Cashfree refund.</p>
                            <textarea name="note" class="form-control mb-2" rows="2" placeholder="Optional note"></textarea>
                            <button class="btn btn-outline-danger w-100">Mark for refund review</button>
                        </form>
                    </div>
                </div>

                <div class="card custom-card">
                    <div class="card-header"><div class="card-title mb-0">Webhook history</div></div>
                    <div class="card-body p-0">
                        <ul class="list-group list-group-flush">
                            @forelse($webhooks as $webhook)
                                <li class="list-group-item">
                                    <div class="fw-semibold">{{ $webhook->event_type }}</div>
                                    <small class="text-muted">{{ $webhook->status }} · {{ $webhook->created_at }}</small>
                                </li>
                            @empty
                                <li class="list-group-item text-muted">No webhook events stored for this order.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
