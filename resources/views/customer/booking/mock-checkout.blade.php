@extends('customer.layout.booking')

@section('title', $booking ? 'YuktiOne | Booking Confirmed' : (match ($checkout->status) { 'failed' => 'YuktiOne | Payment Unsuccessful', 'cancelled' => 'YuktiOne | Payment Cancelled', 'expired' => 'YuktiOne | Checkout Expired', 'open' => 'YuktiOne | Development Checkout', default => 'YuktiOne | Checkout Status' }))

@if ($checkout->status === 'open')
@section('styles')
    <style>
        .ykc{container-type:inline-size;max-width:1120px;margin:0 auto;padding:8px 0 48px;color:var(--yk-heading);font-family:var(--font-sans)}
        .ykc *,.ykc *::before,.ykc *::after{box-sizing:border-box}
        .ykc-head{margin-bottom:24px}
        .ykc-head__bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px}
        .ykc-back{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:0 4px;color:var(--yk-primary);font-size:14px;font-weight:600;text-decoration:none;border-radius:var(--radius-control)}
        .ykc-back:hover{color:var(--yk-primary-hover)}
        .ykc-secure{display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border:1px solid #CDEBDD;border-radius:999px;background:var(--color-success-surface);color:var(--yk-success);font-size:13px;font-weight:600}
        .ykc-head h1{margin:0;font-size:clamp(1.5rem,1.2rem + 1.2vw,2rem);font-weight:700;line-height:1.2;letter-spacing:-.01em;color:var(--yk-heading)}
        .ykc-head p{margin:8px 0 0;max-width:620px;color:var(--yk-body);font-size:15px;line-height:1.55}

        .ykc-grid{display:grid;gap:20px;align-items:start}
        .ykc-main{display:grid;gap:20px;min-width:0}
        .ykc-card{min-width:0;background:var(--yk-surface);border:1px solid #EFE7EC;border-radius:var(--radius-panel);box-shadow:var(--shadow-card);padding:24px}
        .ykc-card__title{display:flex;align-items:center;gap:10px;margin:0 0 18px;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--yk-body)}
        .ykc-card__title i{color:var(--yk-primary)}

        .ykc-expert{display:flex;gap:18px;align-items:center}
        .ykc-photo{position:relative;flex:none;width:84px;height:84px;border-radius:20px;overflow:hidden;background:var(--yk-primary-light);display:grid;place-items:center;color:var(--yk-primary);font-size:26px;font-weight:700}
        .ykc-photo img{width:100%;height:100%;object-fit:cover;display:block}
        .ykc-expert__name{margin:0;font-size:20px;font-weight:700;line-height:1.3;color:var(--yk-heading);overflow-wrap:anywhere}
        .ykc-expert__service{margin:4px 0 0;color:var(--yk-primary);font-size:14px;font-weight:600}
        .ykc-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px;margin:20px 0 0;padding:18px 0 0;border-top:1px solid var(--color-divider)}
        .ykc-fact{min-width:0}
        .ykc-fact dt{font-size:12px;font-weight:600;color:var(--yk-body);text-transform:uppercase;letter-spacing:.05em}
        .ykc-fact dd{margin:4px 0 0;font-size:15px;font-weight:600;color:var(--yk-heading);overflow-wrap:anywhere}

        .ykc-slots{display:grid;gap:12px;margin:0;padding:0;list-style:none}
        .ykc-slot{display:grid;gap:12px;padding:16px;border:1px solid #EFE7EC;border-radius:var(--radius-card);background:var(--yk-background)}
        .ykc-slot__label{font-size:12px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--yk-primary)}
        .ykc-slot__row{display:flex;gap:12px;align-items:flex-start;min-width:0}
        .ykc-slot__icon{flex:none;width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--yk-surface);border:1px solid #EFE7EC;color:var(--yk-primary)}
        .ykc-slot__row strong{display:block;font-size:15px;font-weight:600;color:var(--yk-heading)}
        .ykc-slot__row div span{display:block;margin-top:2px;font-size:13px;color:var(--yk-body)}

        .ykc-summary{display:grid;gap:20px;min-width:0}
        .ykc-rows{margin:0;display:grid;gap:12px}
        .ykc-row{display:flex;justify-content:space-between;gap:16px;font-size:15px}
        .ykc-row dt{color:var(--yk-body)}
        .ykc-row dd{margin:0;font-weight:600;color:var(--yk-heading);font-variant-numeric:tabular-nums;white-space:nowrap}
        .ykc-total{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:8px 16px;margin-top:18px;padding-top:18px;border-top:1px dashed var(--color-brand-200)}
        .ykc-total span{flex:1 1 9rem;font-size:15px;font-weight:600;color:var(--yk-heading)}
        .ykc-total small{display:block;font-size:12px;font-weight:500;color:var(--yk-body)}
        .ykc-total strong{font-size:clamp(1.625rem,1.4rem + 1vw,2rem);font-weight:700;line-height:1;color:var(--yk-primary);font-variant-numeric:tabular-nums;letter-spacing:-.01em;white-space:nowrap}

        .ykc-dev{display:flex;gap:10px;align-items:flex-start;margin:0 0 16px;padding:12px 14px;border:1px solid #F1E1C4;border-radius:var(--radius-control);background:var(--color-warning-surface);color:#7A5520;font-size:13px;line-height:1.45}
        .ykc-dev i{margin-top:2px;color:var(--color-warning)}
        .ykc-dev strong{display:block;font-size:14px;color:#5E4116}
        .ykc-notice{display:flex;gap:10px;align-items:flex-start;margin:0 0 16px;padding:12px 14px;border:1px solid var(--yk-border,#E8DDE3);border-radius:var(--radius-control);background:var(--yk-primary-light,#F8EAF1);color:var(--yk-heading,#1F1F1F);font-size:14px;font-weight:500}
        .ykc-notice i{margin-top:2px;color:var(--yk-primary,#8A0F4D)}
        .ykc-notice strong{display:block;margin-bottom:2px}
        .ykc-notice a{display:inline-flex;align-items:center;min-height:44px;font-weight:700}
        .ykc-notice--warn{border-color:#F1E1C4;background:var(--color-warning-surface,#FBF3E7);color:#5E4116}
        .ykc-notice--warn i{color:var(--color-warning,#B47A1F)}
        .ykc-alert{display:flex;gap:10px;align-items:flex-start;margin:0 0 16px;padding:12px 14px;border:1px solid #F3C9CF;border-radius:var(--radius-control);background:var(--color-error-surface);color:#9B3640;font-size:14px;font-weight:500}
        .ykc-actions{display:grid;gap:10px}
        .ykc-actions__secondary{display:grid;gap:10px}
        .ykc-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;padding:12px 18px;border-radius:999px;font:600 15px/1.2 var(--font-sans);cursor:pointer;transition:background-color .15s ease,border-color .15s ease,color .15s ease,box-shadow .15s ease}
        .ykc-btn:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
        .ykc-btn:disabled{cursor:not-allowed;opacity:.65}
        .ykc-btn--primary{border:1px solid var(--yk-primary);background:var(--yk-primary);color:#fff;box-shadow:0 10px 22px -14px rgb(138 15 77 / .8)}
        .ykc-btn--primary:hover:not(:disabled){background:#6E0B3C;border-color:#6E0B3C}
        .ykc-btn--outline{border:1px solid var(--yk-primary);background:#fff;color:var(--yk-primary)}
        .ykc-btn--outline:hover:not(:disabled){background:var(--yk-primary-light)}
        .ykc-btn--ghost{border:1px solid var(--yk-border);background:#fff;color:var(--yk-heading)}
        .ykc-btn--ghost:hover:not(:disabled){border-color:var(--yk-body);background:#FAFAFB}
        .ykc-note{display:flex;gap:8px;align-items:flex-start;margin:14px 0 0;font-size:12px;line-height:1.5;color:var(--yk-body)}
        .ykc-note i{margin-top:2px;color:var(--yk-success)}

        .ykc-tx{border:1px solid #EFE7EC;border-radius:var(--radius-card);background:var(--yk-surface)}
        .ykc-tx summary{display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:48px;padding:12px 16px;font-size:14px;font-weight:600;color:var(--yk-heading);cursor:pointer;list-style:none;border-radius:var(--radius-card)}
        .ykc-tx summary::-webkit-details-marker{display:none}
        .ykc-tx summary:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
        .ykc-tx summary .fa-chevron-down{font-size:12px;color:var(--yk-body);transition:transform .15s ease}
        .ykc-tx[open] summary .fa-chevron-down{transform:rotate(180deg)}
        .ykc-tx dl{margin:0;padding:0 16px 16px;display:grid;gap:10px}
        .ykc-tx dt{font-size:12px;color:var(--yk-body)}
        .ykc-tx dd{margin:2px 0 0;font-size:14px;font-weight:500;line-height:1.4;color:var(--yk-heading);overflow-wrap:anywhere}
        .ykc-tx dd.ykc-tx-code{font:500 13px/1.4 ui-monospace,SFMono-Regular,Consolas,monospace}

        @container (min-width:560px){
            .ykc-photo{width:96px;height:96px}
            .ykc-actions__secondary{grid-template-columns:1fr 1fr}
        }
        @container (min-width:880px){
            .ykc-grid{grid-template-columns:minmax(0,1fr) minmax(320px,380px);gap:24px}
            .ykc-summary{position:sticky;top:96px}
            .ykc-actions__secondary{grid-template-columns:1fr}
        }
        @media (max-width:420px){
            .ykc-card{padding:18px}
            .ykc-expert{align-items:flex-start;gap:14px}
            .ykc-photo{width:68px;height:68px;border-radius:16px;font-size:22px}
            .ykc-expert__name{font-size:18px}
        }
        @media (prefers-reduced-motion:reduce){.ykc *{transition:none!important}}
    </style>
@endsection
@endif

@section('content')
    @php
        $quote = $checkout->quote_snapshot;
        $gst = $quote['gst_details'];
    @endphp
    @if ($checkout->status === 'open')
        @php
            $bookingData = $quote['booking_data'];
            $professional = \App\Models\Professional::with('profile')->find($bookingData['professional_id'] ?? null);
            $rate = \App\Models\Rate::find($bookingData['rate_id'] ?? null);
            $expertName = trim((string) ($quote['professional_name'] ?? $professional?->name ?? 'Expert'));
            $initials = collect(preg_split('/\s+/', preg_replace('/\(.*?\)/', '', $expertName)))->filter()->take(2)
                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
            $photoUrl = \App\Helpers\ImageHelper::professionalPhotoUrl($professional?->profile?->photo);
            $planLabel = $rate?->session_type
                ? ucwords((string) $rate->session_type)
                : ucwords(str_replace('_', ' ', (string) ($bookingData['plan_type'] ?? 'Consultation')));
            $sessionCount = max(1, (int) ($rate?->num_sessions ?: count($bookingData['bookings'])));
            $payOnceCheckout = app(\App\Services\Booking\SessionPlanPurchaseService::class)->checkoutPresentation($rate, count($bookingData['bookings'] ?? []));
            $timezone = \App\Services\Mobile\ExpertBookingCatalog::SLOT_TIMEZONE;
            $tzLabel = \Carbon\Carbon::now($timezone)->format('T').' (GMT'.\Carbon\Carbon::now($timezone)->format('P').')';
            $sessions = collect($bookingData['bookings'])->map(function ($entry) use ($timezone) {
                $date = \Carbon\Carbon::parse($entry['date'], $timezone);
                $parts = array_map('trim', explode(' to ', (string) $entry['time_slot']));
                $start = $end = null;
                try {
                    $start = \Carbon\Carbon::createFromFormat('h:i A', $parts[0], $timezone);
                    $end = isset($parts[1]) ? \Carbon\Carbon::createFromFormat('h:i A', $parts[1], $timezone) : null;
                } catch (\Throwable $e) {
                }

                return [
                    'date' => $date->format('l, j F Y'),
                    'time' => $start && $end ? $start->format('g:i A').' – '.$end->format('g:i A') : (string) $entry['time_slot'],
                    'minutes' => $start && $end && $end->gt($start) ? $start->diffInMinutes($end) : null,
                ];
            });
            $durations = $sessions->pluck('minutes')->filter()->unique();
            $durationLabel = $durations->count() === 1 ? $durations->first().' minutes' : null;
            $money = fn ($amount) => '₹'.number_format((float) $amount, 2);
            $taxRows = collect(['cgst' => 'CGST (9%)', 'sgst' => 'SGST (9%)', 'igst' => 'IGST'])
                ->filter(fn ($label, $key) => (float) ($gst[$key] ?? 0) > 0);
            $expiresAt = $checkout->created_at->copy()->addMinutes(\App\Services\Payments\PaymentGatewaySupport::ORDER_TTL_MINUTES)->setTimezone($timezone);
        @endphp

        <div class="ykc">
            <header class="ykc-head">
                <div class="ykc-head__bar">
                    <a class="ykc-back" href="{{ \App\Support\BookingConfirmation::returnUrl($checkout) }}">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Booking
                    </a>
                    <span class="ykc-secure"><i class="fa-solid fa-lock" aria-hidden="true"></i> Secure Checkout</span>
                </div>
                <h1>Complete Your Booking</h1>
                <p>Review your consultation and appointment details, then complete the payment to confirm your session.</p>
            </header>

            <div class="ykc-grid">
                <div class="ykc-main">
                    <section class="ykc-card" aria-labelledby="ykc-expert-title">
                        <h2 class="ykc-card__title" id="ykc-expert-title"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i> Your Expert</h2>
                        <div class="ykc-expert">
                            <div class="ykc-photo">
                                @if ($photoUrl)
                                    <img src="{{ $photoUrl }}" alt="{{ $expertName }}" width="96" height="96" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">
                                    <span hidden aria-hidden="true">{{ $initials }}</span>
                                @else
                                    <span aria-hidden="true">{{ $initials }}</span>
                                @endif
                            </div>
                            <div style="min-width:0">
                                <p class="ykc-expert__name">{{ $expertName }}</p>
                                <p class="ykc-expert__service">{{ $quote['service_name'] }}</p>
                            </div>
                        </div>
                        <dl class="ykc-facts">
                            <div class="ykc-fact"><dt>Consultation plan</dt><dd>{{ $planLabel }}</dd></div>
                            <div class="ykc-fact"><dt>Session type</dt><dd>{{ $sessionCount }} {{ \Illuminate\Support\Str::plural('session', $sessionCount) }}</dd></div>
                            @if (!empty($payOnceCheckout['pay_once']))
                                <div class="ykc-fact"><dt>This checkout</dt><dd>Session 1 of {{ $payOnceCheckout['plan_total_sessions'] }}</dd></div>
                                <div class="ykc-fact"><dt>Remaining sessions</dt><dd>{{ $payOnceCheckout['remaining_after_this'] }} bookable later, no extra payment</dd></div>
                                @if ($payOnceCheckout['validity_label'])
                                    <div class="ykc-fact"><dt>Plan validity</dt><dd>{{ $payOnceCheckout['validity_label'] }} from payment</dd></div>
                                @endif
                            @endif
                            @if ($durationLabel)
                                <div class="ykc-fact"><dt>Duration</dt><dd>{{ $durationLabel }}{{ $sessionCount > 1 ? ' each' : '' }}</dd></div>
                            @endif
                        </dl>
                    </section>

                    <section class="ykc-card" aria-labelledby="ykc-appointment-title">
                        <h2 class="ykc-card__title" id="ykc-appointment-title"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Appointment Details</h2>
                        <ul class="ykc-slots">
                            @foreach ($sessions as $session)
                                <li class="ykc-slot">
                                    @if ($sessions->count() > 1)
                                        <span class="ykc-slot__label">Session {{ $loop->iteration }}</span>
                                    @endif
                                    <div class="ykc-slot__row">
                                        <span class="ykc-slot__icon"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
                                        <div><strong>{{ $session['date'] }}</strong><span>Appointment date</span></div>
                                    </div>
                                    <div class="ykc-slot__row">
                                        <span class="ykc-slot__icon"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
                                        <div>
                                            <strong>{{ $session['time'] }}</strong>
                                            <span>{{ $tzLabel }}@if ($session['minutes']) · {{ $session['minutes'] }} minutes @endif</span>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </div>

                <aside class="ykc-summary" aria-label="Payment">
                    <section class="ykc-card" aria-labelledby="ykc-summary-title">
                        <h2 class="ykc-card__title" id="ykc-summary-title"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Payment Summary</h2>
                        <dl class="ykc-rows">
                            <div class="ykc-row"><dt>Consultation fee</dt><dd>{{ $money($gst['base_amount']) }}</dd></div>
                            @foreach ($taxRows as $key => $label)
                                <div class="ykc-row"><dt>{{ $label }}</dt><dd>{{ $money($gst[$key]) }}</dd></div>
                            @endforeach
                        </dl>
                        <div class="ykc-total">
                            <span>Total payable<small>Inclusive of all taxes</small></span>
                            <strong>{{ $money($gst['total_with_gst']) }}</strong>
                        </div>
                    </section>

                    <section class="ykc-card" aria-labelledby="ykc-pay-title">
                        <h2 class="ykc-card__title" id="ykc-pay-title"><i class="fa-solid fa-credit-card" aria-hidden="true"></i> Payment</h2>
                        <p class="ykc-dev" role="note">
                            <i class="fa-solid fa-flask" aria-hidden="true"></i>
                            <span><strong>Development Mode — No Real Payment</strong>Use the actions below to simulate the gateway result.</span>
                        </p>
                        @if (session('checkout_notice'))
                            <p class="ykc-notice" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ session('checkout_notice') }}</p>
                        @endif
                        @error('checkout')
                            <p class="ykc-alert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ $message }}</p>
                        @enderror
                        @if ($slotProblem)
                            <div class="ykc-notice ykc-notice--warn" role="alert">
                                <i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i>
                                <span><strong>Please choose another time</strong>{{ $slotProblem }} Payment is unavailable for this checkout and nothing has been charged.
                                    <a href="{{ \App\Support\BookingConfirmation::returnUrl($checkout) }}">Choose another time</a></span>
                            </div>
                        @endif
                        <form method="POST" class="ykc-actions" data-ykc-pay data-amount="{{ $money($gst['total_with_gst']) }}" data-status-url="{{ route('user.booking.mock.show', $checkout->public_id) }}">
                            @csrf
                            <button class="ykc-btn ykc-btn--primary" data-action="success" formaction="{{ route('user.booking.mock.resolve', [$checkout->public_id, 'success']) }}" @if ($slotProblem) disabled data-unavailable @endif>
                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Simulate Successful Payment
                            </button>
                            <div class="ykc-actions__secondary">
                                <button class="ykc-btn ykc-btn--outline" data-action="fail" formaction="{{ route('user.booking.mock.resolve', [$checkout->public_id, 'fail']) }}">Simulate Failed Payment</button>
                                <button class="ykc-btn ykc-btn--ghost" data-action="cancel" formaction="{{ route('user.booking.mock.resolve', [$checkout->public_id, 'cancel']) }}">Cancel Payment</button>
                            </div>
                        </form>
                        <p class="ykc-note"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> The amount is calculated on our server and your booking is confirmed only after the payment result is verified.</p>
                    </section>

                    <details class="ykc-tx">
                        <summary>Transaction Details <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
                        <dl>
                            <div><dt>Order reference</dt><dd class="ykc-tx-code">{{ $checkout->mock_order_reference }}</dd></div>
                            <div><dt>Checkout reference</dt><dd class="ykc-tx-code">{{ $checkout->public_id }}</dd></div>
                            <div><dt>Started</dt><dd>{{ $checkout->created_at->copy()->setTimezone($timezone)->format('j M Y, g:i A') }} {{ $expiresAt->format('T') }}</dd></div>
                            <div><dt>Valid until</dt><dd>{{ $expiresAt->format('j M Y, g:i A T') }}</dd></div>
                        </dl>
                    </details>
                </aside>
            </div>
        </div>
        @include('customer.booking.partials.payment-processing')
    @elseif ($booking)
        @include('customer.booking.partials.booking-confirmed', ['confirmation' => \App\Support\BookingConfirmation::fromMockCheckout($checkout, $booking)])
    @elseif ($checkout->status === 'failed')
        @include('customer.booking.partials.payment-failed', ['failure' => \App\Support\BookingConfirmation::fromFailedMockCheckout($checkout)])
    @elseif ($checkout->status === 'cancelled')
        @include('customer.booking.partials.payment-cancelled', ['cancellation' => \App\Support\BookingConfirmation::fromCancelledMockCheckout($checkout)])
    @else
        @include('customer.booking.partials.payment-expired', ['expiry' => \App\Support\BookingConfirmation::fromExpiredMockCheckout($checkout)])
    @endif
@endsection

@if ($checkout->status === 'open')
@push('scripts')
<script>
(function () {
    var form = document.querySelector('[data-ykc-pay]');
    var overlay = window.YkPaymentProcessing;
    if (!form || !overlay || !window.fetch) return;

    var buttons = Array.prototype.slice.call(form.querySelectorAll('button[data-action]'));
    var statusUrl = form.dataset.statusUrl;
    var REQUEST_TIMEOUT_MS = 30000;
    var RECOVERY_ATTEMPTS = 4;
    var RECOVERY_INTERVAL_MS = 2500;
    var busy = false;

    var copy = {
        success: {
            title: 'Processing Your Payment',
            message: 'Please wait while we verify your payment and confirm your booking.',
            detail: 'Verifying the transaction securely with our server…',
            amount: form.dataset.amount,
        },
        fail: {
            title: 'Recording Payment Failure',
            message: 'Please wait while we record the simulated payment failure. No booking will be created.',
            detail: 'Updating your checkout status…',
        },
        cancel: {
            title: 'Cancelling Payment',
            message: 'Please wait while we cancel this checkout. No amount will be charged.',
            detail: 'Updating your checkout status…',
        },
    };

    function guardUnload(event) { event.preventDefault(); event.returnValue = ''; }

    function setBusy(value) {
        busy = value;
        buttons.forEach(function (button) { button.disabled = value || button.hasAttribute('data-unavailable'); });
        if (value) window.addEventListener('beforeunload', guardUnload);
        else window.removeEventListener('beforeunload', guardUnload);
    }

    function leave(url) {
        window.removeEventListener('beforeunload', guardUnload);
        window.location.replace(url);
    }

    function restore() {
        overlay.close();
        setBusy(false);
        buttons[0].focus();
    }

    function notCompleted(message, reload) {
        overlay.show({
            tone: 'error',
            title: 'Payment Not Completed',
            message: message,
            dev: true,
            actions: [reload
                ? { label: 'Refresh Page', primary: true, onClick: function () { leave(statusUrl); } }
                : { label: 'Return to Checkout', primary: true, onClick: restore }],
        });
    }

    var uncertainAction = null;
    window.addEventListener('online', function () {
        if (uncertainAction) recover(uncertainAction);
    });

    function stillUncertain(action) {
        uncertainAction = action;
        overlay.show({
            tone: 'pending',
            title: action === 'success' ? 'Payment Verification Pending' : 'Status Update Pending',
            message: action === 'success'
                ? 'We could not confirm the result of this payment yet. Please do not make another payment. Check the status again in a moment.'
                : 'We could not confirm that this checkout was updated. Check the status again in a moment.',
            warn: false,
            dev: true,
            actions: [
                { label: 'Check Status Again', primary: true, onClick: function () { recover(action); } },
                { label: 'Go to My Bookings', href: @json(route('user.my-bookings')) },
            ],
        });
    }

    function recover(action) {
        uncertainAction = null;
        overlay.show({
            tone: 'pending',
            title: action === 'success' ? 'Confirming Payment Status' : 'Confirming Checkout Status',
            message: 'We are checking the latest status of this checkout with our server.',
            detail: action === 'success' ? 'Please do not make another payment while we check.' : 'This will only take a moment.',
            dev: true,
        });

        var attempt = 0;
        (function poll() {
            attempt++;
            fetch(statusUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } })
                .then(function (response) {
                    if (!response.ok) throw new Error('status ' + response.status);
                    if (response.redirected && response.url.split('#')[0] !== statusUrl) return leave(response.url);
                    return response.text().then(function (html) {
                        var page = new DOMParser().parseFromString(html, 'text/html');
                        if (!page.querySelector('[data-ykc-pay]')) return leave(statusUrl);
                        notCompleted('We could not reach our server, so this ' + (action === 'success' ? 'payment was not processed and no amount was charged' : 'request was not completed') + '. You can try again.');
                    });
                })
                .catch(function () {
                    if (attempt < RECOVERY_ATTEMPTS) setTimeout(poll, RECOVERY_INTERVAL_MS);
                    else stillUncertain(action);
                });
        })();
    }

    function submit(button) {
        if (busy) return;
        var action = button.dataset.action;
        setBusy(true);
        overlay.show(Object.assign({ tone: 'processing', dev: true }, copy[action]));

        var controller = new AbortController();
        var timer = setTimeout(function () { controller.abort(); }, REQUEST_TIMEOUT_MS);

        fetch(button.formAction, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'text/html' },
            signal: controller.signal,
        })
            .then(function (response) {
                clearTimeout(timer);
                if (response.status === 419) return notCompleted('Your session has expired, so this request was not processed. Refresh the page and try again.', true);
                if (response.status === 429) return notCompleted('Too many attempts were made in a short time, so this request was not processed. Please wait a minute and try again.');
                if (!response.ok) return recover(action);
                if (response.url.split('#')[0] !== statusUrl) return leave(response.url);
                return response.text().then(function (html) {
                    var page = new DOMParser().parseFromString(html, 'text/html');
                    var error = page.querySelector('[data-ykc-pay]') && page.querySelector('.ykc-alert');
                    if (error) return notCompleted(error.textContent.trim());
                    leave(statusUrl);
                });
            })
            .catch(function () {
                clearTimeout(timer);
                recover(action);
            });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (event.submitter && event.submitter.dataset.action) submit(event.submitter);
    });

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) { overlay.close(); setBusy(false); }
    });
})();
</script>
@endpush
@endif
