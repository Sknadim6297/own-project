@php
    $c = $confirmation;
@endphp

@include('customer.booking.partials.booking-result.styles')

@push('styles')
<style>
    .ykb-hero--confirmed{background:linear-gradient(180deg,#F4FBF7 0,#fff 62%)}
    .ykb-check__ripple{opacity:0}
    .ykb-status--paid{border:1px solid #CDEBDD;background:var(--color-success-surface);color:var(--yk-success)}

    .ykb-links{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:6px}
    .ykb-link{display:grid;justify-items:center;align-content:center;gap:6px;min-height:68px;padding:10px 6px;border:1px solid #EFE7EC;border-radius:var(--radius-card);background:var(--yk-background);color:var(--yk-heading);font-size:13px;font-weight:600;line-height:1.25;text-align:center;text-decoration:none;transition:border-color .15s ease,background-color .15s ease}
    .ykb-link i{color:var(--yk-primary);font-size:16px}
    .ykb-link:hover{border-color:var(--color-brand-200,#F0D4E2);background:var(--yk-primary-light);color:var(--yk-heading)}
    #main-content .ykb-link,#main-content .ykb-link:hover{color:var(--yk-heading)}
    @container (max-width:440px){
        .ykb-links{grid-template-columns:1fr}
        .ykb-link{grid-auto-flow:column;justify-content:start;gap:12px;min-height:48px;padding:10px 16px;font-size:14px;text-align:left}
    }

    .ykb-check__halo{animation:ykb-pop .35s cubic-bezier(.2,.8,.2,1) both}
    .ykb-check__disc{animation:ykb-disc .42s .12s cubic-bezier(.34,1.56,.64,1) both}
    .ykb-check__tick{animation:ykb-draw .38s .42s cubic-bezier(.65,0,.35,1) both}
    .ykb-check__ripple{animation:ykb-ripple .6s .5s ease-out forwards}
</style>
@endpush

<div class="ykb">
    <section class="ykb-card ykb-hero ykb-hero--confirmed" aria-labelledby="ykb-title" aria-describedby="ykb-lead">
        <div class="ykb-icon ykb-check" aria-hidden="true">
            <svg viewBox="0 0 112 112">
                <circle class="ykb-check__halo" cx="56" cy="56" r="56" fill="#EAF7F1"/>
                <circle class="ykb-check__ripple" cx="56" cy="56" r="38" fill="none" stroke="#1D8C65" stroke-width="3"/>
                <circle class="ykb-check__disc" cx="56" cy="56" r="38" fill="#1D8C65"/>
                <path class="ykb-check__tick" d="M39 57.5 51 69.5 74 45" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" pathLength="100" stroke-dasharray="100"/>
            </svg>
        </div>
        <h1 id="ykb-title">Booking Confirmed!</h1>
        <p class="ykb-hero__lead" id="ykb-lead">Your consultation has been successfully scheduled.{{ !empty($c['facts']['Remaining prepaid sessions']) ? ' '.$c['facts']['Remaining prepaid sessions'].' prepaid sessions remain on this plan and can be booked later with no extra payment.' : '' }}</p>
        <div class="ykb-chips" role="status">
            @if ($c['reference'])
                <span class="ykb-chip"><i class="fa-solid fa-ticket" aria-hidden="true"></i> Booking #{{ $c['reference'] }}</span>
            @endif
            <span class="ykb-chip ykb-chip--success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> {{ $c['status'] }}</span>
        </div>
    </section>

    <div class="ykb-grid">
        @include('customer.booking.partials.booking-result.appointment', ['title' => 'Appointment Details'])

        <section class="ykb-card ykb-payment" aria-labelledby="ykb-payment-title">
            <h2 class="ykb-card__title" id="ykb-payment-title"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Payment Summary</h2>
            @include('customer.booking.partials.booking-result.amounts', ['totalLabel' => 'Total amount'])
            @if ($c['is_mock'])
                <p class="ykb-status ykb-status--mock" role="note">
                    <i class="fa-solid fa-flask" aria-hidden="true"></i>
                    <span><strong>{{ $c['payment_status'] }}</strong>This is a local development booking. No payment was charged.</span>
                </p>
            @elseif ($c['payment_status'])
                <p class="ykb-status ykb-status--paid">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Payment status<strong>{{ $c['payment_status'] }}</strong></span>
                </p>
            @endif
            @if (!empty($c['is_sandbox']))
                <p class="ykb-status" role="note" style="border:1px solid #F1E1C4;background:#FBF3E7;color:#5E4116">
                    <i class="fa-solid fa-flask" aria-hidden="true"></i>
                    <span><strong>Test Payment — No Real Money Charged</strong> This sandbox booking is not live revenue.</span>
                </p>
            @endif
        </section>

        <section class="ykb-card ykb-next" aria-labelledby="ykb-next-title">
            <h2 class="ykb-card__title" id="ykb-next-title"><i class="fa-solid fa-compass" aria-hidden="true"></i> What's Next</h2>
            <div class="ykb-actions">
                <a class="ykb-btn ykb-btn--primary" href="{{ route('user.my-sessions') }}">
                    <i class="fa-regular fa-calendar-check" aria-hidden="true"></i> View My Sessions
                </a>
                <a class="ykb-btn ykb-btn--outline" href="{{ route('user.my-bookings') }}">
                    <i class="fa-regular fa-calendar" aria-hidden="true"></i> View My Bookings
                </a>
                @if ($c['invoice_url'])
                    <a class="ykb-btn ykb-btn--outline" href="{{ $c['invoice_url'] }}">
                        <i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Download Invoice
                    </a>
                @endif
                <nav class="ykb-links" aria-label="More account pages">
                    <a class="ykb-link" href="{{ route('user.upcoming-appointment.index') }}"><i class="fa-regular fa-clock" aria-hidden="true"></i> Upcoming Appointments</a>
                    <a class="ykb-link" href="{{ route('user.billing.index') }}"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i> Billing</a>
                    <a class="ykb-link" href="{{ route('user.dashboard') }}"><i class="fa-solid fa-house" aria-hidden="true"></i> Dashboard</a>
                </nav>
            </div>
        </section>

        @include('customer.booking.partials.booking-result.transaction')
    </div>
</div>
