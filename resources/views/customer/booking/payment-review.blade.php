@extends('customer.layout.booking')

@section('title', $state['label'].' | YuktiOne')

@section('content')
<div class="container py-5" style="max-width:760px;margin:0 auto;">
    <div class="rounded-4 border bg-white p-4 p-md-5 shadow-sm">
        <p class="text-uppercase small fw-semibold mb-2" style="color:#8A0F4D;">{{ $state['label'] }}</p>
        <h1 class="h3 mb-3">{{ $state['label'] }}</h1>
        <p class="mb-4">{{ $state['message'] }}</p>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <dl class="row">
            <dt class="col-sm-4">Order</dt><dd class="col-sm-8">{{ $payment->merchant_order_id }}</dd>
            <dt class="col-sm-4">Amount</dt><dd class="col-sm-8">₹{{ number_format($payment->expected_amount_paise / 100, 2) }}</dd>
            <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ $state['label'] }}</dd>
        </dl>

        @if($payment->status === 'awaiting_customer' && is_array($payment->proposed_slot))
            <div class="border rounded-3 p-3 mb-4">
                <h2 class="h5">Alternative slot awaiting your approval</h2>
                <p class="mb-3">{{ $payment->proposed_slot['date'] ?? '' }} · {{ $payment->proposed_slot['time_slot'] ?? '' }}</p>
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('user.booking.payment-review.approve-slot', $payment->merchant_order_id) }}">
                        @csrf
                        <button class="btn text-white" style="background:#8A0F4D;">Approve this slot</button>
                    </form>
                    <form method="POST" action="{{ route('user.booking.payment-review.decline-slot', $payment->merchant_order_id) }}">
                        @csrf
                        <button class="btn btn-outline-secondary">Decline Slot</button>
                    </form>
                </div>
            </div>
        @endif

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('user.my-bookings') }}" class="btn btn-outline-secondary">My Bookings</a>
            <a href="{{ route('user.admin-chat.index') }}" class="btn btn-outline-secondary">Contact Support</a>
        </div>
    </div>
</div>
@endsection
