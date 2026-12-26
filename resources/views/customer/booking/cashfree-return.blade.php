@extends('customer.layout.booking')

@section('title', 'Confirming payment')

@section('content')
<div class="container py-5" style="max-width:720px;margin:0 auto;">
    @include('customer.booking.partials.payment-processing')
</div>
@endsection

@section('script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const processing = window.YkPaymentProcessing;
    processing.show({
        title: 'Processing Your Payment',
        message: 'Please wait while we verify your payment and confirm your booking.',
        detail: 'Confirming your transaction with Cashfree…',
    });

    fetch(@json($verifyUrl), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': @json($csrfToken),
            'Accept': 'application/json',
        },
        body: JSON.stringify({ cashfree_order_id: @json($merchantOrderId) }),
    })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                processing.close();
                window.location.href = data.redirect || data.redirect_url || @json(route('user.booking.success'));
                return;
            }
            if (data.status === 'review' || data.payment_state === 'review' || data.can_pay === false && data.payment_state === 'review') {
                processing.show({
                    tone: 'pending',
                    title: data.payment_label || 'Payment Received, Booking Under Review',
                    message: data.message || 'Payment was received. Your booking is under review. Please do not pay again.',
                    actions: [
                        { label: 'View payment status', href: data.redirect || data.redirect_url || @json(route('user.my-bookings')), primary: true },
                        { label: 'My Bookings', href: @json(route('user.my-bookings')) },
                    ],
                });
                return;
            }
            if (data.status === 'pending' || data.payment_state === 'pending') {
                processing.show({
                    tone: 'pending',
                    title: 'Payment Pending',
                    message: data.message || 'Payment is still pending. Please wait for confirmation before paying again.',
                    actions: [
                        { label: 'Check My Bookings', href: @json(route('user.my-bookings')), primary: true },
                    ],
                });
                return;
            }
            processing.show({
                tone: 'error',
                title: data.payment_state === 'cancelled' ? 'Payment Cancelled' : (data.payment_state === 'expired' ? 'Checkout Expired' : 'Payment Failed'),
                message: data.message || 'We could not confirm this payment yet.',
                actions: data.can_pay === false
                    ? [{ label: 'My Bookings', href: @json(route('user.my-bookings')), primary: true }]
                    : [
                        { label: 'Retry payment', href: @json(route('user.booking')), primary: true },
                        { label: 'My Bookings', href: @json(route('user.my-bookings')) },
                    ],
            });
        })
        .catch(() => {
            processing.show({
                tone: 'pending',
                title: 'Payment Verification Pending',
                message: 'We could not reach our server to confirm payment. Please check My Bookings shortly.',
                actions: [
                    { label: 'Check My Bookings', href: @json(route('user.my-bookings')), primary: true },
                ],
            });
        });
});
</script>
@endsection
