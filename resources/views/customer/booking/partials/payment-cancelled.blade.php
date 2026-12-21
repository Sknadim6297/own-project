@php
    $c = $cancellation;
@endphp

@include('customer.booking.partials.booking-result.styles')

@push('styles')
<style>
    .ykb-hero--cancelled{background:linear-gradient(180deg,#FDF8EF 0,#fff 62%)}
    .ykb-pause__ripple{opacity:0}
    .ykb-chip--cancelled{border-color:#F1E1C4;background:var(--color-warning-surface,#FBF3E7);color:#7A5520}
    .ykb-status--cancelled{border:1px solid #F1E1C4;background:#FFFBF4;color:#6B4D1E}
    .ykb-status--cancelled i{color:#B47A1F}

    .ykb-pause__halo{animation:ykb-pop .35s cubic-bezier(.2,.8,.2,1) both}
    .ykb-pause__disc{animation:ykb-disc .42s .12s cubic-bezier(.34,1.4,.64,1) both}
    .ykb-pause__bar--first{animation:ykb-draw .2s .42s cubic-bezier(.65,0,.35,1) both}
    .ykb-pause__bar--second{animation:ykb-draw .2s .54s cubic-bezier(.65,0,.35,1) both}
    .ykb-pause__ripple{animation:ykb-ripple .5s .62s ease-out forwards}
</style>
@endpush

<div class="ykb">
    <section class="ykb-card ykb-hero ykb-hero--cancelled" aria-labelledby="ykb-title" aria-describedby="ykb-lead">
        <div class="ykb-icon ykb-pause" aria-hidden="true">
            <svg viewBox="0 0 112 112">
                <circle class="ykb-pause__halo" cx="56" cy="56" r="56" fill="#FBF1DF"/>
                <circle class="ykb-pause__ripple" cx="56" cy="56" r="38" fill="none" stroke="#B47A1F" stroke-width="3"/>
                <circle class="ykb-pause__disc" cx="56" cy="56" r="38" fill="#B47A1F"/>
                <path class="ykb-pause__bar--first" d="M47 43v26" fill="none" stroke="#fff" stroke-width="8" stroke-linecap="round" pathLength="100" stroke-dasharray="100"/>
                <path class="ykb-pause__bar--second" d="M65 43v26" fill="none" stroke="#fff" stroke-width="8" stroke-linecap="round" pathLength="100" stroke-dasharray="100"/>
            </svg>
        </div>
        <h1 id="ykb-title">Payment Cancelled</h1>
        <p class="ykb-hero__lead" id="ykb-lead">
            {{ $c['completed']
                ? 'You cancelled this checkout, but you completed the booking with a later payment.'
                : "You've cancelled your payment. Your consultation has not been confirmed." }}
        </p>
        <div class="ykb-chips" role="status">
            <span class="ykb-chip ykb-chip--cancelled"><i class="fa-solid fa-circle-pause" aria-hidden="true"></i> {{ $c['payment_status'] }}</span>
            @if ($c['completed'])
                <span class="ykb-chip ykb-chip--success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Booking #{{ $c['completed']['reference'] }} Confirmed</span>
            @endif
        </div>
    </section>

    <div class="ykb-grid">
        @include('customer.booking.partials.booking-result.appointment', ['title' => 'Booking Summary'])

        <section class="ykb-card ykb-payment" aria-labelledby="ykb-payment-title">
            <h2 class="ykb-card__title" id="ykb-payment-title"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Payment Summary</h2>
            @include('customer.booking.partials.booking-result.amounts', ['totalLabel' => 'Total booking amount'])
            <p class="ykb-status ykb-status--cancelled">
                <i class="fa-solid fa-circle-pause" aria-hidden="true"></i>
                <span>Payment status<strong>{{ $c['payment_status'] }}</strong></span>
            </p>
            @if ($c['is_mock'])
                <p class="ykb-status ykb-status--mock" role="note">
                    <i class="fa-solid fa-flask" aria-hidden="true"></i>
                    <span><strong>Development Mode — No Real Funds Captured</strong>This was a simulated local payment. No money was charged.</span>
                </p>
            @endif
        </section>

        @if ($c['completed'])
            @include('customer.booking.partials.booking-result.completed')
        @else
        <section class="ykb-card ykb-next" aria-labelledby="ykb-next-title">
            <h2 class="ykb-card__title" id="ykb-next-title"><i class="fa-regular fa-hourglass-half" aria-hidden="true"></i> Ready When You Are</h2>
            <ul class="ykb-steps">
                @if ($c['draft_restorable'])
                    <li><i class="fa-solid fa-bookmark" aria-hidden="true"></i><span><strong>Pick up where you left off</strong>Continue Booking brings back your expert, plan, appointment time and details whenever you're ready.</span></li>
                @else
                    <li><i class="fa-solid fa-bookmark" aria-hidden="true"></i><span><strong>Continue whenever you're ready</strong>Continue Booking takes you back to this expert so you can choose a time again.</span></li>
                @endif
                <li><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span><strong>Checked again before you pay</strong>We confirm the appointment availability and the current price before any new payment. Nothing is charged until you confirm.</span></li>
                <li><i class="fa-regular fa-calendar" aria-hidden="true"></i><span><strong>Your slot is not reserved</strong>This appointment is held for you only once a payment succeeds.</span></li>
            </ul>
            <div class="ykb-actions">
                <a class="ykb-btn ykb-btn--primary" href="{{ $c['return_url'] }}">
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i> Continue Booking
                </a>
                <a class="ykb-btn ykb-btn--outline" href="{{ route('professionals') }}">
                    <i class="fa-solid fa-user-doctor" aria-hidden="true"></i> Back to Experts
                </a>
                @if ($c['has_saved_booking'])
                    <a class="ykb-support" href="{{ route('user.my-bookings') }}">
                        <i class="fa-regular fa-bookmark" aria-hidden="true"></i> View Saved Bookings
                    </a>
                @endif
            </div>
        </section>
        @endif

        @include('customer.booking.partials.booking-result.transaction')
    </div>
</div>
