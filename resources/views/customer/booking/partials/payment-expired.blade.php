@php
    $c = $expiry;
    $expired = $checkout->status === 'expired';
@endphp

@include('customer.booking.partials.booking-result.styles')

@push('styles')
<style>
    .ykb-hero--expired{background:linear-gradient(180deg,#F4F6F9 0,#fff 62%)}
    .ykb-chip--expired{border-color:#D9DEE7;background:#F1F3F7;color:#475569}
    .ykb-status--expired{border:1px solid #D9DEE7;background:#F7F8FA;color:#3F4B5C}
    .ykb-status--expired i{color:#5B6B82}

    .ykb-clock__ripple{opacity:0}
    .ykb-clock__halo{animation:ykb-pop .35s cubic-bezier(.2,.8,.2,1) both}
    .ykb-clock__disc{animation:ykb-disc .42s .12s cubic-bezier(.34,1.4,.64,1) both}
    .ykb-clock__face{animation:ykb-draw .3s .4s cubic-bezier(.65,0,.35,1) both}
    .ykb-clock__hand{animation:ykb-draw .2s .62s cubic-bezier(.65,0,.35,1) both}
    .ykb-clock__ripple{animation:ykb-ripple .5s .7s ease-out forwards}
</style>
@endpush

<div class="ykb">
    <section class="ykb-card ykb-hero ykb-hero--expired" aria-labelledby="ykb-title" aria-describedby="ykb-lead">
        <div class="ykb-icon ykb-clock" aria-hidden="true">
            <svg viewBox="0 0 112 112">
                <circle class="ykb-clock__halo" cx="56" cy="56" r="56" fill="#EDF0F5"/>
                <circle class="ykb-clock__ripple" cx="56" cy="56" r="38" fill="none" stroke="#5B6B82" stroke-width="3"/>
                <circle class="ykb-clock__disc" cx="56" cy="56" r="38" fill="#5B6B82"/>
                <circle class="ykb-clock__face" cx="56" cy="56" r="21" fill="none" stroke="#fff" stroke-width="6" pathLength="100" stroke-dasharray="100"/>
                <path class="ykb-clock__hand" d="M56 45v11l7 6" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" pathLength="100" stroke-dasharray="100"/>
            </svg>
        </div>
        <h1 id="ykb-title">{{ $expired ? 'Checkout Expired' : 'Checkout No Longer Active' }}</h1>
        <p class="ykb-hero__lead" id="ykb-lead">
            @if ($c['completed'])
                This checkout is no longer active, but you completed the booking with a later payment.
            @elseif ($expired)
                This checkout expired before payment was completed, so no booking was created and nothing was charged.
            @else
                This checkout can no longer be used for payment. Please check My Bookings for your latest booking status.
            @endif
        </p>
        <div class="ykb-chips" role="status">
            <span class="ykb-chip ykb-chip--expired"><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ $c['payment_status'] }}</span>
            @if ($c['completed'])
                <span class="ykb-chip ykb-chip--success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Booking #{{ $c['completed']['reference'] }} Confirmed</span>
            @endif
        </div>
    </section>

    <div class="ykb-grid">
        @include('customer.booking.partials.booking-result.appointment', ['title' => 'Booking Summary'])

        <section class="ykb-card ykb-payment" aria-labelledby="ykb-payment-title">
            <h2 class="ykb-card__title" id="ykb-payment-title"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Payment Summary</h2>
            @include('customer.booking.partials.booking-result.amounts', ['totalLabel' => 'Amount quoted at checkout'])
            <p class="ykb-status ykb-status--expired">
                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                <span>Payment status<strong>{{ $c['payment_status'] }}</strong></span>
            </p>
            @if ($c['is_mock'])
                <p class="ykb-status ykb-status--mock" role="note">
                    <i class="fa-solid fa-flask" aria-hidden="true"></i>
                    <span><strong>Development Mode — No Real Funds Captured</strong>This was a simulated local checkout. No money was charged.</span>
                </p>
            @endif
        </section>

        @if ($c['completed'])
            @include('customer.booking.partials.booking-result.completed')
        @else
        <section class="ykb-card ykb-next" aria-labelledby="ykb-next-title">
            <h2 class="ykb-card__title" id="ykb-next-title"><i class="fa-solid fa-route" aria-hidden="true"></i> What Happens Next?</h2>
            <ul class="ykb-steps">
                <li><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i><span><strong>Start a new checkout</strong>Return to your booking to review your selection and pay again when you're ready.</span></li>
                <li><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span><strong>Everything is checked again</strong>Before you pay, we check the appointment availability and the current price again.</span></li>
                <li><i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i><span><strong>Your slot is not reserved</strong>This appointment is held for you only once a payment succeeds.</span></li>
            </ul>
            <div class="ykb-actions">
                <a class="ykb-btn ykb-btn--primary" href="{{ $c['return_url'] }}">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Return to Booking
                </a>
                <a class="ykb-btn ykb-btn--outline" href="{{ route('user.my-bookings') }}">
                    <i class="fa-solid fa-list-check" aria-hidden="true"></i> View My Bookings
                </a>
                <a class="ykb-support" href="{{ route('user.admin-chat.index') }}">
                    <i class="fa-regular fa-comments" aria-hidden="true"></i> Contact Support
                </a>
            </div>
        </section>
        @endif

        @include('customer.booking.partials.booking-result.transaction')
    </div>
</div>
