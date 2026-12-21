@php
    $c = $failure;
@endphp

@include('customer.booking.partials.booking-result.styles')

@push('styles')
<style>
    .ykb-hero--failed{background:linear-gradient(180deg,#FDF3F4 0,#fff 62%)}
    .ykb-cross__ripple{opacity:0}
    .ykb-chip--failed{border-color:#F3C9CF;background:var(--color-error-surface,#FDECEF);color:#A8404B}
    .ykb-reason{display:flex;gap:10px;align-items:flex-start;max-width:520px;margin:18px 0 0;padding:12px 16px;border:1px solid #F3D6DA;border-radius:var(--radius-control);background:#FFF8F9;color:var(--yk-body);font-size:14px;line-height:1.5;text-align:left}
    .ykb-reason i{margin-top:3px;color:#C85B65}
    .ykb-reason strong{color:var(--yk-heading)}
    .ykb-status--failed{border:1px solid #F3C9CF;background:var(--color-error-surface,#FDECEF);color:#8F3540}
    .ykb-status--failed i{color:#C85B65}

    .ykb-alert{display:flex;gap:10px;align-items:flex-start;margin:0 0 16px;padding:12px 14px;border:1px solid #F3C9CF;border-radius:var(--radius-control);background:var(--color-error-surface,#FDECEF);color:#8F3540;font-size:14px;font-weight:500}
    .ykb-alert i{margin-top:3px}
    .ykb-actions form{display:contents}
    .ykb-btn:disabled{cursor:progress;opacity:.7}

    .ykb-cross__halo{animation:ykb-pop .35s cubic-bezier(.2,.8,.2,1) both}
    .ykb-cross__disc{animation:ykb-disc .42s .12s cubic-bezier(.34,1.4,.64,1) both}
    .ykb-cross__stroke--first{animation:ykb-draw .2s .42s cubic-bezier(.65,0,.35,1) both}
    .ykb-cross__stroke--second{animation:ykb-draw .2s .6s cubic-bezier(.65,0,.35,1) both}
    .ykb-cross__ripple{animation:ykb-ripple .5s .66s ease-out forwards}
</style>
@endpush

<div class="ykb">
    <section class="ykb-card ykb-hero ykb-hero--failed" aria-labelledby="ykb-title" aria-describedby="ykb-lead">
        <div class="ykb-icon ykb-cross" aria-hidden="true">
            <svg viewBox="0 0 112 112">
                <circle class="ykb-cross__halo" cx="56" cy="56" r="56" fill="#FCEBED"/>
                <circle class="ykb-cross__ripple" cx="56" cy="56" r="38" fill="none" stroke="#C85B65" stroke-width="3"/>
                <circle class="ykb-cross__disc" cx="56" cy="56" r="38" fill="#C85B65"/>
                <path class="ykb-cross__stroke--first" d="M44 44 68 68" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" pathLength="100" stroke-dasharray="100"/>
                <path class="ykb-cross__stroke--second" d="M68 44 44 68" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" pathLength="100" stroke-dasharray="100"/>
            </svg>
        </div>
        <h1 id="ykb-title">Payment Unsuccessful</h1>
        <p class="ykb-hero__lead" id="ykb-lead">
            {{ $c['completed']
                ? 'This payment attempt did not go through, but you completed the booking with a later payment.'
                : "We couldn't complete your payment. Your consultation has not been confirmed." }}
        </p>
        <div class="ykb-chips" role="status">
            <span class="ykb-chip ykb-chip--failed"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i> {{ $c['payment_status'] }}</span>
            @if ($c['completed'])
                <span class="ykb-chip ykb-chip--success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Booking #{{ $c['completed']['reference'] }} Confirmed</span>
            @endif
        </div>
        @if ($c['reason'])
            <p class="ykb-reason"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><strong>Reason:</strong> {{ $c['reason'] }}</span></p>
        @endif
    </section>

    <div class="ykb-grid">
        @include('customer.booking.partials.booking-result.appointment', ['title' => 'Booking Summary'])

        <section class="ykb-card ykb-payment" aria-labelledby="ykb-payment-title">
            <h2 class="ykb-card__title" id="ykb-payment-title"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Payment Summary</h2>
            @include('customer.booking.partials.booking-result.amounts', ['totalLabel' => 'Total attempted amount'])
            <p class="ykb-status ykb-status--failed">
                <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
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
            <h2 class="ykb-card__title" id="ykb-next-title"><i class="fa-solid fa-route" aria-hidden="true"></i> What Happens Next?</h2>
            <ul class="ykb-steps">
                <li><i class="fa-solid fa-rotate-right" aria-hidden="true"></i><span><strong>Try again or make changes</strong>You can retry the payment, or return to your booking to review your selection.</span></li>
                <li><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span><strong>Everything is checked again</strong>Before you pay, we check the appointment availability and the current price again. Nothing is charged until you confirm.</span></li>
                <li><i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i><span><strong>Your slot is not reserved</strong>This appointment is held for you only once a payment succeeds.</span></li>
            </ul>
            @error('checkout')
                <p class="ykb-alert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ $message }}</p>
            @enderror
            <div class="ykb-actions">
                <form method="POST" action="{{ $c['retry_url'] }}" data-ykb-retry>
                    @csrf
                    <button type="submit" class="ykb-btn ykb-btn--primary">
                        <i class="fa-solid fa-rotate-right" aria-hidden="true"></i> <span>Retry Payment</span>
                    </button>
                </form>
                <a class="ykb-btn ykb-btn--outline" href="{{ $c['return_url'] }}">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Return to Booking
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

@push('scripts')
<script>
(function () {
    var form = document.querySelector('[data-ykb-retry]');
    if (!form) return;
    var button = form.querySelector('button');
    var label = button.querySelector('span');
    var idle = label.textContent;
    form.addEventListener('submit', function (event) {
        if (button.disabled) { event.preventDefault(); return; }
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        label.textContent = 'Checking availability…';
    });
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        button.disabled = false;
        button.removeAttribute('aria-busy');
        label.textContent = idle;
    });
})();
</script>
@endpush
