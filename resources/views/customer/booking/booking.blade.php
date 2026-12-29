@extends('customer.layout.booking')

@section('title', config('yuktione.name', 'YuktiOne') . ' | Booking Checkout')

@section('styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <style>
        .yre-booking-shell{max-width:960px;margin:0 auto;padding:8px 0 48px;font-family:var(--font-sans);color:var(--yk-heading)}
        .yre-booking-shell *,.yre-booking-shell *::before,.yre-booking-shell *::after{box-sizing:border-box}
        .yre-booking-card{max-width:560px;margin:16px auto 0;background:var(--yk-surface);border:1px solid #EFE7EC;border-radius:var(--radius-panel);padding:24px;box-shadow:var(--shadow-card);color:var(--yk-heading)}
        .yre-booking-card h2{margin:0 0 18px;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--yk-body)}
        .yre-expert{display:flex;gap:16px;align-items:center;padding-bottom:18px;border-bottom:1px solid var(--color-divider)}
        .yre-avatar{width:64px;height:64px;flex:none;border-radius:16px;overflow:hidden;display:grid;place-items:center;background:var(--yk-primary-light);color:var(--yk-primary);font-size:22px;font-weight:700}
        .yre-avatar img{width:100%;height:100%;object-fit:cover;display:block}
        .yre-expert-details{display:grid;gap:4px;min-width:0}.yre-expert-details strong{font-size:18px;font-weight:700;line-height:1.3;overflow-wrap:anywhere}.yre-expert-details span{font-size:14px;color:var(--yk-body);line-height:1.45}.yre-expert-details .yre-more-sessions{font-size:13px;font-weight:600;color:var(--yk-primary)}
        .yre-credit{display:flex;gap:12px;align-items:center;margin:18px 0;padding:12px 14px;border:1px solid #CDEBDD;border-radius:var(--radius-control);background:var(--color-success-surface)}.yre-credit>div{flex:1}.yre-credit strong{display:block;font-size:14px;font-weight:700}.yre-credit small{font-size:13px;color:var(--yk-body)}
        .yre-switch{width:46px;height:26px;border:0;border-radius:999px;background:#c9c5cd;position:relative;flex:none;opacity:1!important;cursor:not-allowed}.yre-switch:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff}
        .yre-row{display:flex;justify-content:space-between;gap:16px;padding:6px 0;font-size:15px;color:var(--yk-body)}.yre-row span:last-child{font-weight:600;color:var(--yk-heading);font-variant-numeric:tabular-nums;white-space:nowrap}
        .yre-total{flex-wrap:wrap;align-items:baseline;margin-top:12px;padding-top:16px;border-top:1px dashed var(--color-brand-200,#F0D4E2);font-size:15px;font-weight:600;color:var(--yk-heading)}.yre-row.yre-total span:last-child{font-size:clamp(1.625rem,1.4rem + 1vw,2rem);font-weight:700;line-height:1;color:var(--yk-primary);letter-spacing:-.01em}
        .yre-phone-label{display:block;margin:18px 0 6px;font-size:14px;font-weight:600}.yre-phone{display:block;width:100%;height:48px;border:1px solid var(--yk-border,#E8DDE3);border-radius:var(--radius-control);padding:0 14px;font:500 15px var(--font-sans);color:var(--yk-heading);background:#fff}
        .yre-phone:focus,.yre-question textarea:focus{outline:none;border-color:var(--yk-primary);box-shadow:0 0 0 3px rgb(138 15 77 / .18)}
        .yre-pay,.yre-save,.yre-change{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;padding:12px 18px;border-radius:999px;font:600 15px/1.2 var(--font-sans);text-decoration:none;cursor:pointer;transition:background-color .15s ease,border-color .15s ease,color .15s ease}
        .yre-pay{margin-top:18px;border:1px solid var(--yk-primary);background:var(--yk-primary);color:#fff;box-shadow:0 10px 22px -14px rgb(138 15 77 / .8)}.yre-pay:hover:not(:disabled){background:#6E0B3C;border-color:#6E0B3C;color:#fff}
        .yre-save{margin-top:10px;border:1px solid var(--yk-primary);background:#fff;color:var(--yk-primary)}.yre-save:hover:not(:disabled){background:var(--yk-primary-light);color:var(--yk-primary)}
        .yre-change{min-height:44px;margin-top:6px;border:1px solid transparent;background:none;color:var(--yk-primary);font-size:14px}.yre-change:hover{background:var(--yk-primary-light);color:var(--yk-primary)}
        .yre-pay:focus-visible,.yre-save:focus-visible,.yre-change:focus-visible,.yre-notice a:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
        #main-content .yre-pay,#main-content .yre-pay:hover{color:#fff}
        #main-content .yre-pay,#main-content .yre-save,#main-content .yre-change{text-decoration:none}
        .yre-question{min-width:0;margin:14px 0;padding:0;border:0}.yre-question legend{font-size:14px;font-weight:600}.yre-question label{display:block;margin:6px 0;font-size:14px}.yre-question textarea{width:100%;min-height:4rem;padding:10px 12px;border:1px solid var(--yk-border,#E8DDE3);border-radius:var(--radius-control);font:500 15px var(--font-sans)}
        .yre-fine{text-align:center;color:var(--yk-body);font-size:12px;line-height:1.5;margin:14px 0 0}
        .yre-notice{margin:18px 0 0;padding:12px 14px;border:1px solid #F1E1C4;border-radius:var(--radius-control);background:var(--color-warning-surface,#FBF3E7);color:#5E4116;font-size:14px;line-height:1.45}
        .yre-notice strong{display:block;margin-bottom:2px}
        .yre-notice a{display:inline-flex;align-items:center;min-height:44px;color:var(--yk-primary);font-weight:700}
        .yre-notice--info{border-color:var(--yk-border,#E8DDE3);background:var(--yk-primary-light,#F8EAF1);color:var(--yk-heading)}
        .yre-pay:disabled,.yre-save:disabled{opacity:.65;cursor:not-allowed}
        .yre-empty{text-align:center}.yre-empty h2{margin-bottom:8px;font-size:18px;letter-spacing:0;text-transform:none;color:var(--yk-heading)}.yre-empty p{margin:0;color:var(--yk-body);font-size:14px;line-height:1.5}
        @media(max-width:420px){.yre-booking-card{padding:18px}.yre-avatar{width:56px;height:56px}}
        @media (prefers-reduced-motion:reduce){.yre-booking-shell *{transition:none!important}}
    </style>
@endsection

@section('content')
<div class="yre-booking-shell">
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    @if(is_array($bookingData ?? null) && is_array($bookingQuote ?? null))
        @php
            $professionalId = $bookingData['professional_id'] ?? null;
            $professional = \App\Models\Professional::with('profile')->where('id', $professionalId)->first();

            $professionalService = null;
            $serviceName = 'N/A';
            $subServiceName = null;

            if ($professional) {
                $professionalService = \App\Models\ProfessionalService::with('service')
                    ->where('professional_id', $professional->id)
                    ->first();

                if ($professionalService) {
                    if ($professionalService->service && $professionalService->service->name) {
                        $serviceName = $professionalService->service->name;
                    } elseif ($professionalService->service_name) {
                        $serviceName = $professionalService->service_name;
                    }
                }
            }

            if ($mockService ?? null) {
                $serviceName = $mockService->name;
            } elseif ($serviceName === 'N/A') {
                $serviceName = session('selected_service_name') ?? 'N/A';
            }

            if (!empty($bookingData['sub_service_name'])) {
                $subServiceName = $bookingData['sub_service_name'];
            } elseif (!empty($bookingData['sub_service_id'])) {
                $subService = \App\Models\SubService::find($bookingData['sub_service_id']);
                if ($subService) {
                    $subServiceName = $subService->name;
                }
            } else {
                $subServiceName = session('selected_sub_service_name');
            }

            $baseAmount = $bookingQuote['base_amount'];
            $cgst = $bookingQuote['cgst'];
            $sgst = $bookingQuote['sgst'];
            $igst = $bookingQuote['igst'];
            $totalWithGst = $bookingQuote['total'];
            $user = Auth::guard('user')->user();
        @endphp

        @php
            $sessions = collect($bookingData['bookings'] ?? []);
            $firstSession = $sessions->first() ?? [];
            $creditAvailablePaise = (int) ($creditAvailablePaise ?? 0);
            $creditAvailable = $creditAvailablePaise / 100;
            $planLabel = isset($bookingData['plan_type']) ? ucwords(str_replace('_', ' ', $bookingData['plan_type'])) : 'Consultation';
            $checkoutRate = !empty($bookingData['rate_id']) ? \App\Models\Rate::find($bookingData['rate_id']) : null;
            $payOnceCheckout = app(\App\Services\Booking\SessionPlanPurchaseService::class)->checkoutPresentation($checkoutRate, $sessions->count());
            $bookingDateLabel = !empty($firstSession['date']) ? \Carbon\Carbon::parse($firstSession['date'])->format('D j M') : 'Schedule unavailable';
            $bookingTimeLabel = (string) ($firstSession['time_slot'] ?? '');
        @endphp

        <article class="yre-booking-card" aria-labelledby="yre-confirm-title">
            <h2 id="yre-confirm-title">Confirm your booking</h2>
            <div class="yre-expert">
                @php
                    $avatarUrl = \App\Helpers\ImageHelper::professionalPhotoUrl($professional?->profile?->photo);
                @endphp
                <div class="yre-avatar">
                    @if ($avatarUrl)
                        <img src="{{ $avatarUrl }}" alt="{{ $professional->name ?? 'Selected expert' }}" width="64" height="64" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">
                        <span hidden aria-hidden="true">{{ mb_strtoupper(mb_substr((string) ($professional->name ?? 'E'), 0, 1)) }}</span>
                    @else
                        <span aria-hidden="true">{{ mb_strtoupper(mb_substr((string) ($professional->name ?? 'E'), 0, 1)) }}</span>
                    @endif
                </div>
                <div class="yre-expert-details">
                    <strong>{{ $professional->name ?? 'Selected expert' }}</strong>
                    <span>{{ $serviceName }} &#183; {{ $planLabel }} &#183; {{ $bookingDateLabel }}{{ $bookingTimeLabel !== '' ? ', '.$bookingTimeLabel : '' }}</span>
                    @if(!empty($payOnceCheckout['pay_once']))
                        <span class="yre-more-sessions">Session 1 of {{ $payOnceCheckout['plan_total_sessions'] }} · {{ $payOnceCheckout['remaining_after_this'] }} remaining after payment{{ $payOnceCheckout['validity_label'] ? ' · valid '.$payOnceCheckout['validity_label'] : '' }}</span>
                    @elseif($sessions->count() > 1)
                        <span class="yre-more-sessions">{{ $sessions->count() }} scheduled sessions</span>
                    @endif
                </div>
            </div>

            @if($slotProblem ?? null)
                <div class="yre-notice" role="alert">
                    <strong>Please choose another time</strong>
                    {{ $slotProblem }} Your other booking details are kept.
                    <a href="{{ route('user.reset-booking') }}">Choose another time</a>
                </div>
            @endif
            @if($priceNotice ?? null)
                <div class="yre-notice yre-notice--info" role="status">
                    <strong>Updated price</strong>
                    {{ $priceNotice }}
                </div>
            @endif

            <div class="yre-credit" aria-describedby="yre-credit-note">
                <div>
                    <strong>Use your credit</strong>
                    <small id="yre-credit-note">You have &#8377;{{ number_format($creditAvailable, 0) }} credit</small>
                </div>
                <button class="yre-switch" type="button" aria-pressed="false" aria-label="Credit use is not available yet" disabled></button>
            </div>

            <div class="yre-row"><span>{{ !empty($payOnceCheckout['pay_once']) ? 'Plan total' : 'Session fee' }}</span><span>&#8377;{{ number_format((float) $baseAmount, 2) }}</span></div>
            <div class="yre-row"><span>CGST (9%)</span><span>&#8377;{{ number_format((float) $cgst, 2) }}</span></div>
            <div class="yre-row"><span>SGST (9%)</span><span>&#8377;{{ number_format((float) $sgst, 2) }}</span></div>
            <div class="yre-row yre-total"><span>You pay</span><span>&#8377;{{ number_format((float) $totalWithGst, 2) }}</span></div>

            @if($mockService ?? null)
            <form id="mock-booking-details" method="POST" action="{{ route('user.booking.mock.save-draft') }}">
                @csrf
                <input type="hidden" name="draft_id" value="{{ $bookingData['draft_id'] }}">
                @if($errors->any())
                    <p class="mt-3 text-sm text-error" role="alert">{{ $errors->first() }}</p>
                @endif
                @if($mockQuestions->isNotEmpty())
                    <h2 class="mt-4">Service questionnaire</h2>
                    @foreach($mockQuestions as $question)
                        @php
                            $uid = 'question-'.$question->id;
                            $saved = $bookingData['mock_details']['answers'][$question->id] ?? [];
                            $selected = old('answers.'.$question->id, $saved['answer'] ?? '');
                        @endphp
                        <fieldset class="yre-question">
                            <legend>{{ $question->question }}</legend>
                            @if($question->question_type === 'text')
                                <textarea name="answers[{{ $question->id }}]" aria-label="{{ $question->question }}" maxlength="255" required>{{ $selected }}</textarea>
                            @else
                                @foreach($question->formatted_options as $option)
                                    @if(filled($option))
                                        <label><input type="radio" name="answers[{{ $question->id }}]" value="{{ $option }}" @checked($selected === (string) $option) required> {{ $option }}</label>
                                    @endif
                                @endforeach
                                @if($question->has_other_option)
                                    <label><input type="radio" name="answers[{{ $question->id }}]" value="__other__" @checked($selected === '__other__') required> Other</label>
                                    <label for="{{ $uid }}-other">If Other, please specify</label>
                                    <input id="{{ $uid }}-other" class="yre-phone" name="other[{{ $question->id }}]" value="{{ old('other.'.$question->id, $saved['other'] ?? '') }}" maxlength="255">
                                @endif
                            @endif
                        </fieldset>
                    @endforeach
                @endif
            @endif
            <label class="yre-phone-label" for="phone">Contact number for this booking</label>
            <input class="yre-phone" type="tel" id="phone" name="phone" value="{{ ($mockService ?? null) ? old('phone', $bookingData['mock_details']['phone'] ?? '') : old('phone', session('customer_phone', auth('user')->user()->phone ?? '')) }}" placeholder="10-digit mobile number" maxlength="10" pattern="[0-9]{10}" autocomplete="tel" inputmode="numeric" @required($mockService ?? false) oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
            @include('components.yuktione.cashfree-sandbox-notice')
            <button type="button" class="yre-pay booking" @disabled($slotProblem ?? null)>Pay and book</button>
            @if($mockService ?? null)
                <button type="submit" class="yre-save">Save booking</button>
            </form>
            @endif
            <a class="yre-change" href="{{ route('user.reset-booking') }}">Change booking</a>
            <p class="yre-fine">Up to &#8377;100 credit can be used per session. Credit use remains unavailable until the payment and reward policies are approved.</p>
        </article>
        @if (in_array(config('services.consultation_gateway.driver'), ['razorpay', 'cashfree'], true))
            @include('customer.booking.partials.payment-processing')
        @endif
    @else
        <article class="yre-booking-card yre-empty">
            <h2>No booking data available</h2>
            <p>{{ $bookingError ?? 'Select a service and professional before you can proceed with booking.' }}</p>
            <a href="{{ route('professionals') }}" class="yre-pay">View Professionals</a>
            <a href="{{ route('user.dashboard') }}" class="yre-save">Back to Dashboard</a>
        </article>
    @endif
</div>
@endsection

@section('script')
@if (config('services.consultation_gateway.driver') === 'razorpay')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
@endif
@if (config('services.consultation_gateway.driver') === 'cashfree')
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
@endif
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Check if booking elements exist before initializing
    const bookingBtn = document.querySelector('.booking');
    const mockForm = document.getElementById('mock-booking-details');
    const csrfToken = document.querySelector('meta[name="csrf-token"]');
    
    if (!bookingBtn || !csrfToken) {
        console.log('Booking elements not found - user may not have booking data');
        return;
    }
    
    const csrfTokenValue = csrfToken.getAttribute('content');

    if (mockForm) {
        const label = bookingBtn.innerHTML;
        const payable = !bookingBtn.disabled;
        const saveBtn = mockForm.querySelector('.yre-save');
        const saveLabel = saveBtn ? saveBtn.innerHTML : '';
        mockForm.addEventListener('submit', event => {
            if (saveBtn.disabled) {
                event.preventDefault();
                return;
            }
            saveBtn.disabled = true;
            saveBtn.setAttribute('aria-busy', 'true');
            saveBtn.innerHTML = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Saving…';
            bookingBtn.disabled = true;
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                bookingBtn.innerHTML = label;
                bookingBtn.disabled = !payable;
                saveBtn.disabled = false;
                saveBtn.removeAttribute('aria-busy');
                saveBtn.innerHTML = saveLabel;
            }
        });
    }

    let cashfreeCheckoutLock = false;
    let cashfreePollTimer = null;
    let cashfreePollDeadline = 0;
    let cashfreeActiveOrderId = null;
    let cashfreeActiveAmount = 0;
    let cashfreeCheckoutPayload = null;
    let cashfreeOriginalText = '';
    let cashfreeVerifyInFlight = false;
    let cashfreeCheckoutSeen = false;

    function stopCashfreePolling() {
        if (cashfreePollTimer) {
            clearInterval(cashfreePollTimer);
            cashfreePollTimer = null;
        }
        cashfreePollDeadline = 0;
    }

    function cashfreeFetch(url, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfTokenValue,
                'Accept': 'application/json',
            },
            body: JSON.stringify(body),
        }).then(res => res.json());
    }

    function cashfreeCheckoutVisible() {
        return Boolean(document.querySelector('iframe[src*="cashfree"], iframe[id*="cashfree"], [id*="cashfree-modal"], .cashfree-checkout'));
    }

    function startCashfreeCheckout(data, originalText) {
        const processing = window.YkPaymentProcessing;
        if (!processing) return;
        const amountPaise = Number(data.amount || cashfreeActiveAmount || 0);
        const amountLabel = amountPaise ? new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(amountPaise / 100) : '';
        const merchantOrderId = data.order_id;
        cashfreeActiveOrderId = merchantOrderId;
        cashfreeActiveAmount = amountPaise;
        cashfreeCheckoutPayload = data;
        cashfreeOriginalText = originalText || cashfreeOriginalText || bookingBtn.innerHTML;

        const showUnpaid = (message) => {
            cashfreeCheckoutLock = false;
            bookingBtn.disabled = false;
            bookingBtn.innerHTML = originalText || bookingBtn.innerHTML;
            processing.show({
                tone: 'pending',
                title: 'Payment Not Completed',
                message: message || 'This checkout is still unpaid. Continue payment to confirm the booking.',
                amount: amountLabel,
                actions: [
                    { label: 'Continue payment', primary: true, onClick: function () { bookingBtn.click(); } },
                    { label: 'My Bookings', href: @json(route('user.my-bookings')) },
                ],
            });
        };

        const finishPaid = () => {
            if (cashfreeVerifyInFlight) return;
            cashfreeVerifyInFlight = true;
            stopCashfreePolling();
            processing.show({
                title: 'Processing Your Payment',
                message: 'Please wait while we verify your payment and confirm your booking.',
                detail: 'Verifying with Cashfree…',
                amount: amountLabel,
                dev: @json(\App\Services\Payments\PaymentGatewaySupport::isSandboxEnvironment()),
            });
            cashfreeFetch("{{ route('user.booking.verify-payment') }}", { cashfree_order_id: merchantOrderId })
                .then(verifyData => {
                    if (verifyData && verifyData.status === 'success') {
                        processing.close();
                        window.location.href = verifyData.redirect || verifyData.redirect_url || "{{ route('user.booking.success') }}";
                        return;
                    }
                    cashfreeVerifyInFlight = false;
                    cashfreeCheckoutLock = false;
                    bookingBtn.disabled = false;
                    processing.show({
                        tone: verifyData && verifyData.payment_state === 'pending' ? 'pending' : 'error',
                        title: verifyData && verifyData.payment_state === 'pending' ? 'Payment Verification Pending' : 'Payment Not Confirmed',
                        message: (verifyData && verifyData.message) || 'We could not confirm this payment yet.',
                        amount: amountLabel,
                        actions: [
                            { label: 'Check My Bookings', href: @json(route('user.my-bookings')), primary: true },
                        ],
                    });
                })
                .catch(() => {
                    cashfreeVerifyInFlight = false;
                    processing.show({
                        tone: 'pending',
                        title: 'Payment Verification Pending',
                        message: 'We could not reach our server to confirm payment. Please check My Bookings shortly.',
                        actions: [
                            { label: 'Check My Bookings', href: @json(route('user.my-bookings')), primary: true },
                        ],
                    });
                });
        };

        const applyStatus = (statusData, fromPoll) => {
            const state = statusData && statusData.payment_state;
            if (state === 'paid' || (statusData && statusData.status === 'success' && state === 'paid')) {
                finishPaid();
                return true;
            }
            if (state === 'expired') {
                stopCashfreePolling();
                cashfreeCheckoutLock = false;
                bookingBtn.disabled = false;
                processing.show({
                    tone: 'error',
                    title: 'Checkout Expired',
                    message: statusData.message || 'This checkout expired before payment was completed.',
                    actions: [
                        { label: 'Retry payment', href: @json(route('user.booking')), primary: true },
                    ],
                });
                return true;
            }
            if (cashfreeCheckoutVisible()) {
                cashfreeCheckoutSeen = true;
            }
            const checkoutClosed = cashfreeCheckoutSeen && !cashfreeCheckoutVisible();
            if ((state === 'failed' || state === 'dropped' || state === 'unpaid') && (!fromPoll || checkoutClosed)) {
                stopCashfreePolling();
                showUnpaid(statusData.message);
                return true;
            }
            if (cashfreePollDeadline && Date.now() > cashfreePollDeadline) {
                stopCashfreePolling();
                cashfreeCheckoutLock = false;
                bookingBtn.disabled = false;
                if (state === 'pending') {
                    processing.show({
                        tone: 'pending',
                        title: 'Payment Verification Pending',
                        message: statusData.message || 'Payment is still being confirmed. Please check My Bookings before paying again.',
                        actions: [
                            { label: 'Check My Bookings', href: @json(route('user.my-bookings')), primary: true },
                        ],
                    });
                } else {
                    showUnpaid(statusData && statusData.message);
                }
                return true;
            }
            return false;
        };

        const pollStatus = (fromPoll) => {
            if (!cashfreeActiveOrderId || cashfreeVerifyInFlight) return;
            cashfreeFetch("{{ route('user.booking.cashfree.status') }}", { cashfree_order_id: cashfreeActiveOrderId })
                .then(statusData => applyStatus(statusData, fromPoll))
                .catch(() => {});
        };

        const startPolling = () => {
            stopCashfreePolling();
            cashfreePollDeadline = Date.now() + 8 * 60 * 1000;
            cashfreePollTimer = setInterval(() => pollStatus(true), 5000);
            pollStatus(true);
        };

        if (data.checkout_state === 'paid') {
            finishPaid();
            return;
        }
        if (data.checkout_state === 'expired') {
            applyStatus({ payment_state: 'expired', message: 'This checkout expired before payment was completed.' }, false);
            return;
        }
        if (data.checkout_state === 'pending') {
            cashfreeCheckoutLock = true;
            bookingBtn.disabled = true;
            processing.show({
                tone: 'pending',
                title: 'Payment Verification Pending',
                message: 'Payment is still being confirmed with Cashfree.',
                amount: amountLabel,
            });
            startPolling();
            return;
        }

        if (cashfreeCheckoutLock) {
            startPolling();
            return;
        }
        cashfreeCheckoutLock = true;
        cashfreeCheckoutSeen = false;

        processing.show({
            title: 'Opening Secure Checkout',
            message: 'Cashfree will open in a secure window.',
            detail: 'Complete payment without closing this page.',
            amount: amountLabel,
            dev: @json(\App\Services\Payments\PaymentGatewaySupport::isSandboxEnvironment()),
        });

        const cashfree = Cashfree({ mode: data.cashfree_mode || 'sandbox' });
        const checkoutPromise = cashfree.checkout({
            paymentSessionId: data.payment_session_id,
            redirectTarget: '_modal',
        });
        processing.close();
        startPolling();

        checkoutPromise.then((result) => {
            if (result && result.redirect) {
                processing.show({
                    title: 'Processing Your Payment',
                    message: 'Please wait while Cashfree returns you to YuktiOne.',
                    detail: 'Confirming your transaction with Cashfree…',
                    amount: amountLabel,
                });
                return;
            }
            pollStatus(false);
        }).catch(() => {
            pollStatus(false);
        });
    }

    function recoverCashfreeCheckout() {
        if (!cashfreeActiveOrderId || cashfreeVerifyInFlight) return;
        cashfreeFetch("{{ route('user.booking.cashfree.status') }}", { cashfree_order_id: cashfreeActiveOrderId })
            .then(statusData => {
                const state = statusData && statusData.payment_state;
                if (state === 'stale') {
                    cashfreeActiveOrderId = null;
                    return;
                }
                if (state === 'paid') {
                    startCashfreeCheckout({
                        order_id: cashfreeActiveOrderId,
                        amount: cashfreeActiveAmount,
                        checkout_state: 'paid',
                    }, cashfreeOriginalText || bookingBtn.innerHTML);
                    return;
                }
                if (cashfreeCheckoutLock) {
                    return;
                }
                if (state === 'expired') {
                    startCashfreeCheckout({
                        order_id: cashfreeActiveOrderId,
                        amount: cashfreeActiveAmount,
                        checkout_state: 'expired',
                    }, cashfreeOriginalText || bookingBtn.innerHTML);
                    return;
                }
                if (state === 'pending') {
                    startCashfreeCheckout({
                        order_id: cashfreeActiveOrderId,
                        amount: cashfreeActiveAmount,
                        checkout_state: 'pending',
                    }, cashfreeOriginalText || bookingBtn.innerHTML);
                    return;
                }
                if (state === 'unpaid' || state === 'dropped' || state === 'failed') {
                    cashfreeCheckoutLock = false;
                    bookingBtn.disabled = false;
                    if (cashfreeOriginalText) bookingBtn.innerHTML = cashfreeOriginalText;
                    window.YkPaymentProcessing && window.YkPaymentProcessing.show({
                        tone: 'pending',
                        title: 'Payment Not Completed',
                        message: (statusData && statusData.message) || 'This checkout is still unpaid. Continue payment to confirm the booking.',
                        actions: [
                            { label: 'Continue payment', primary: true, onClick: function () { bookingBtn.click(); } },
                            { label: 'My Bookings', href: @json(route('user.my-bookings')) },
                        ],
                    });
                }
            })
            .catch(() => {});
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) recoverCashfreeCheckout();
    });
    window.addEventListener('focus', recoverCashfreeCheckout);
    window.addEventListener('pagehide', stopCashfreePolling);
    window.addEventListener('beforeunload', stopCashfreePolling);

    const recoveredCashfreeOrderId = @json(session('checkout_merchant_order_id'));
    if (recoveredCashfreeOrderId) {
        cashfreeActiveOrderId = recoveredCashfreeOrderId;
        recoverCashfreeCheckout();
    }

    if (bookingBtn) {
        bookingBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (bookingBtn.disabled || cashfreeCheckoutLock || (mockForm && !mockForm.reportValidity())) return;

            const phoneElement = document.getElementById('phone');
            if (!phoneElement) {
                console.error('Phone input element not found');
                return;
            }
            
            const phone = phoneElement.value;

            if (!phone || phone.length !== 10) {
                if (typeof toastr !== 'undefined') {
                    toastr.warning('Please enter a valid 10-digit phone number.');
                } else {
                    alert('Please enter a valid 10-digit phone number.');
                }
                return;
            }

            // Show loading state on button
            const originalText = bookingBtn.innerHTML;
            bookingBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Processing...';
            bookingBtn.disabled = true;

            // First, initiate payment
            fetch("{{ route('user.booking.initiate-payment') }}", {
                method: 'POST',
                headers: {
                    ...(!mockForm && { 'Content-Type': 'application/json' }),
                    'X-CSRF-TOKEN': csrfTokenValue,
                    'Accept': 'application/json',
                },
                body: mockForm ? new URLSearchParams(new FormData(mockForm)) : JSON.stringify({ phone: phone })
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    if (data.gateway === 'mock') {
                        window.location.assign(data.checkout_url);
                        return;
                    }
                    if (data.gateway === 'cashfree') {
                        bookingBtn.innerHTML = originalText;
                        bookingBtn.disabled = true;
                        startCashfreeCheckout(data, originalText);
                        return;
                    }
                    // Reset button before showing Razorpay
                    bookingBtn.innerHTML = originalText;
                    bookingBtn.disabled = false;
                    
                    // Initialize Razorpay
                    const options = {
                        key: data.key,
                        amount: data.amount,
                        currency: "INR",
                        name: @json(config('yuktione.name', 'YuktiOne')),
                        description: "Booking Payment",
                        order_id: data.order_id,
                        handler: function (response) {
                            console.debug('PAYMENT: Razorpay payment handler called', response);
                            
                            const processing = window.YkPaymentProcessing;
                            processing.show({
                                title: 'Processing Your Payment',
                                message: 'Please wait while we verify your payment and confirm your booking.',
                                detail: 'Verifying the transaction signature with our secure server…',
                                amount: new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(data.amount / 100),
                            });
                            
                            console.debug('PAYMENT: Starting payment verification...');
                            
                            // Verify payment
                            fetch("{{ route('user.booking.verify-payment') }}", {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfTokenValue,
                                    'Accept': 'application/json',
                                },
                                body: JSON.stringify({
                                    razorpay_payment_id: response.razorpay_payment_id,
                                    razorpay_order_id: response.razorpay_order_id,
                                    razorpay_signature: response.razorpay_signature
                                })
                            })
                            .then(res => {
                                console.debug('PAYMENT: Raw verification response:', res);
                                return res.json();
                            })
                            .then(data => {
                                console.debug('PAYMENT: Payment verification response:', data);
                                if (data.status === 'success') {
                                    console.debug('PAYMENT: Verification successful, checking MCQ questions...');
                                    console.debug('PAYMENT: Response data:', JSON.stringify(data));
                                    
                                    // Important: Close the payment processing loader first
                                    processing.close();
                                    
                                    // Wait a brief moment before starting MCQ flow to ensure clean state
                                    setTimeout(() => {
                                        try {
                                            // Check for MCQ questions after successful payment
                                            checkAndShowMCQQuestions(data);
                                        } catch (mcqError) {
                                            console.error('PAYMENT: MCQ check failed, using emergency fallback:', mcqError);
                                            // Emergency fallback - show success modal then redirect
                                            Swal.fire({
                                                title: 'Booking Confirmed!',
                                                text: 'Your payment was successful and booking is confirmed.',
                                                icon: 'success',
                                                timer: 3000,
                                                timerProgressBar: true,
                                                allowOutsideClick: false,
                                                showConfirmButton: false
                                            }).then(() => {
                                                console.debug('PAYMENT: Emergency redirect to:', data.redirect_url);
                                                window.location.href = data.redirect_url || "{{ route('user.booking.success') }}";
                                            });
                                        }
                                    }, 300); // Small delay for clean state transition
                                } else {
                                    console.error('PAYMENT: Verification failed:', data);
                                    // Close the loader before showing error
                                    processing.close();
                                    
                                    // Handle authentication errors in payment verification
                                    if (data.redirect) {
                                        Swal.fire({
                                            title: 'Session Expired',
                                            text: data.message,
                                            icon: 'warning',
                                            confirmButtonText: 'Login Again',
                                            confirmButtonColor: '#8A0F4D'
                                        }).then(() => {
                                            window.location.href = data.redirect;
                                        });
                                    } else {
                                        if (typeof toastr !== 'undefined') {
                                            toastr.error(data.message);
                                        } else {
                                            alert(data.message);
                                        }
                                    }
                                }
                            })
                            .catch(error => {
                                console.error('PAYMENT: Payment verification error:', error);
                                console.error('PAYMENT: Error details:', error.message, error.stack);
                                
                                if (error.response) {
                                    processing.close();
                                    error.response.json().then(errorData => {
                                        console.error('PAYMENT: Server error response:', errorData);
                                        if (errorData.redirect) {
                                            if (window.YuktioneAuthGate && typeof window.YuktioneAuthGate.show === 'function') {
                                                window.YuktioneAuthGate.show({
                                                    title: 'Sign in to continue',
                                                    message: 'Please sign in to complete your booking payment.',
                                                    returnUrl: window.location.href,
                                                });
                                            } else {
                                                window.location.href = errorData.redirect.includes('return_to=') || errorData.redirect.includes('redirect=')
                                                    ? errorData.redirect
                                                    : (errorData.redirect + (errorData.redirect.includes('?') ? '&' : '?') + 'return_to=' + encodeURIComponent(window.location.href));
                                            }
                                        } else {
                                            if (typeof toastr !== 'undefined') {
                                                toastr.error(errorData.message || 'Payment verification failed');
                                            } else {
                                                alert(errorData.message || 'Payment verification failed');
                                            }
                                        }
                                    }).catch(() => {
                                        if (typeof toastr !== 'undefined') {
                                            toastr.error('Payment verification failed');
                                        } else {
                                            alert('Payment verification failed');
                                        }
                                    });
                                } else {
                                    processing.show({
                                        tone: 'pending',
                                        title: 'Payment Verification Pending',
                                        message: 'We could not confirm this payment with our server yet. Please do not make another payment. Check My Bookings shortly, or contact support if an amount was deducted.',
                                        warn: false,
                                        actions: [
                                            { label: 'Go to My Bookings', href: @json(route('user.my-bookings')), primary: true },
                                            { label: 'Contact Support', href: @json('mailto:'.config('yuktione.email', 'info@yuktione.in')) },
                                        ],
                                    });
                                }
                            });
                        },
                        prefill: {
                            name: data.name,
                            email: data.email,
                            contact: data.phone
                        },
                        theme: {
                            color: "#8A0F4D"
                        }
                    };
                    const rzp = new Razorpay(options);
                    
                    // Show loading state when opening Razorpay
                    rzp.on('payment.created', function(response) {
                        console.log('Payment created:', response);
                    });
                    
                    // Show brief loading when opening payment modal
                    setTimeout(() => {
                        rzp.open();
                    }, 300); // Small delay to show button feedback
                    
                    // Enhanced payment failure handling
                    rzp.on('payment.failed', function (response) {
                        // Log failure and send notifications
                        fetch("{{ route('user.booking.payment.failed') }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfTokenValue,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({
                                razorpay_payment_id: response.error.metadata?.payment_id || null,
                                razorpay_order_id: response.error.metadata?.order_id || null,
                                error_code: response.error.code,
                                error_description: response.error.description,
                                error_source: response.error.source,
                                error_step: response.error.step,
                                error_reason: response.error.reason,
                                send_notifications: true
                            })
                        })
                        .then(res => res.json())
                        .then(data => {
                            showAppointmentPaymentFailureDialog(response.error, data);
                        })
                        .catch((error) => {
                            console.error('Error logging payment failure:', error);
                            showAppointmentPaymentFailureDialog(response.error, null);
                        });
                    });
                } else {
                    // Reset button before showing error
                    bookingBtn.innerHTML = originalText;
                    bookingBtn.disabled = false;
                    
                    // Handle authentication errors specifically
                    if (data.redirect) {
                        if (window.YuktioneAuthGate && typeof window.YuktioneAuthGate.show === 'function') {
                            window.YuktioneAuthGate.show({
                                title: 'Sign in to continue',
                                message: 'Please sign in to complete your booking payment.',
                                returnUrl: window.location.href,
                            });
                        } else {
                            window.location.href = data.redirect.includes('return_to=') || data.redirect.includes('redirect=')
                                ? data.redirect
                                : (data.redirect + (data.redirect.includes('?') ? '&' : '?') + 'return_to=' + encodeURIComponent(window.location.href));
                        }
                    } else if (window.YuktioneToast) {
                        window.YuktioneToast.error(data.message);
                    } else if (typeof toastr !== 'undefined') {
                        toastr.error(data.message);
                    }
                }
            })
            .catch(error => {
                console.error('Payment initiation error:', error);
                
                // Reset button before showing error
                bookingBtn.innerHTML = originalText;
                bookingBtn.disabled = false;
                
                // Handle different types of errors
                if (error.response) {
                    // Server responded with error status
                    error.response.json().then(errorData => {
                        if (errorData.redirect) {
                            if (window.YuktioneAuthGate && typeof window.YuktioneAuthGate.show === 'function') {
                                window.YuktioneAuthGate.show({
                                    title: 'Sign in to continue',
                                    message: 'Please sign in to complete your booking payment.',
                                    returnUrl: window.location.href,
                                });
                            } else {
                                window.location.href = errorData.redirect.includes('return_to=') || errorData.redirect.includes('redirect=')
                                    ? errorData.redirect
                                    : (errorData.redirect + (errorData.redirect.includes('?') ? '&' : '?') + 'return_to=' + encodeURIComponent(window.location.href));
                            }
                        } else if (window.YuktioneToast) {
                            window.YuktioneToast.error(errorData.message || 'Payment initiation failed');
                        } else {
                            toastr.error(errorData.message || 'Payment initiation failed');
                        }
                    }).catch(() => {
                        toastr.error('Payment initiation failed. Please try again.');
                    });
                } else {
                    toastr.error("We couldn't reach our server, so no payment was started. Please check your connection and try again.");
                }
            });
        });
    }

    // Enhanced appointment payment failure handling functions
    function showAppointmentPaymentFailureDialog(error, logData) {
        const errorMessage = getAppointmentErrorMessage(error.code, error.description);
        const isRetryable = isAppointmentRetryableError(error.code);
        
        Swal.fire({
            title: 'Appointment Payment Failed',
            html: `
                <div style="text-align: left; margin: 20px 0;">
                    <p style="margin-bottom: 15px;"><strong>Reason:</strong> ${errorMessage}</p>
                    ${logData?.reference_id ? `<p style="margin-bottom: 15px;"><strong>Reference ID:</strong> ${logData.reference_id}</p>` : ''}
                    <p style="margin-bottom: 15px; color: #666; font-size: 14px;">
                        <i class="fa fa-shield"></i> Your consultation has not been confirmed. If your bank shows a debit for this attempt, contact support with the reference ID before paying again.
                    </p>
                    ${logData?.notifications_sent ? 
                        '<p style="margin-bottom: 15px; color: #8A0F4D; font-size: 14px;"><i class="fa fa-check"></i> Your assigned professional and our support team have been notified.</p>' : 
                        ''
                    }
                </div>
            `,
            icon: 'error',
            showCancelButton: true,
            confirmButtonText: isRetryable ? '<i class="fa fa-refresh"></i> Retry Payment' : '<i class="fa fa-phone"></i> Contact Support',
            cancelButtonText: '<i class="fa fa-arrow-left"></i> Modify Booking',
            confirmButtonColor: isRetryable ? '#dc3545' : '#8A0F4D',
            cancelButtonColor: '#6c757d',
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                if (isRetryable) {
                    // Show loading and retry payment
                    Swal.fire({
                        title: 'Retrying Payment...',
                        text: 'Please wait while we process your payment.',
                        icon: 'info',
                        allowOutsideClick: false,
                        didOpen: () => { Swal.showLoading(); }
                    });
                    
                    setTimeout(() => {
                        Swal.close();
                        bookingBtn.click();
                    }, 1500);
                } else {
                    showAppointmentContactSupportDialog();
                }
            } else {
                // Go back to modify booking
                window.location.href = "{{ route('user.reset-booking') }}";
            }
        });
    }

    function showAppointmentContactSupportDialog() {
        Swal.fire({
            title: 'Get Help with Your Appointment',
            html: `
                <div style="text-align: left; margin: 20px 0;">
                    <p style="margin-bottom: 15px;">Our team will help you complete your appointment booking.</p>
                    <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 15px 0;">
                        <p style="margin: 5px 0;"><strong><i class="fa fa-phone"></i> Call:</strong> {{ config('yuktione.phone_display', '+91 96050 08040') }}</p>
                        <p style="margin: 5px 0;"><strong><i class="fa fa-envelope"></i> Email:</strong> {{ config('yuktione.email', 'info@yuktione.in') }}</p>
                        <p style="margin: 5px 0;"><strong><i class="fa fa-clock"></i> Hours:</strong> {{ config('yuktione.hours', 'Monday to Friday, 9am–6pm. Saturday, 9am–2pm.') }}</p>
                    </div>
                    <p style="margin-bottom: 15px; color: #8A0F4D; font-size: 14px;">
                        <i class="fa fa-user-md"></i> Your assigned professional has been notified about the payment issue.
                    </p>
                </div>
            `,
            icon: 'info',
            showCancelButton: true,
            confirmButtonText: '<i class="fa fa-refresh"></i> Try Again',
            cancelButtonText: '<i class="fa fa-home"></i> Go to Dashboard',
            confirmButtonColor: '#8A0F4D',
            cancelButtonColor: '#6c757d'
        }).then((result) => {
            if (result.isConfirmed) {
                bookingBtn.click();
            } else {
                window.location.href = "{{ route('user.dashboard') }}";
            }
        });
    }

    function getAppointmentErrorMessage(errorCode, errorDescription) {
        const errorMessages = {
            'BAD_REQUEST_ERROR': 'Invalid payment details. Please verify your information.',
            'GATEWAY_ERROR': 'Payment gateway temporarily unavailable. Please try again.',
            'NETWORK_ERROR': 'Network connection issue. Please check your internet.',
            'SERVER_ERROR': 'Server error. Please try again after some time.',
            'PAYMENT_DECLINED': 'Payment declined by bank. Contact your bank or try another method.',
            'INSUFFICIENT_FUNDS': 'Insufficient funds. Please check your account balance.',
            'INVALID_CARD': 'Invalid card details. Please check your card information.',
            'CARD_EXPIRED': 'Card has expired. Please use a different card.',
            'CVV_MISMATCH': 'CVV mismatch. Please check your security code.',
            'OTP_VERIFICATION_FAILED': 'OTP verification failed. Please try again.',
            'PAYMENT_CANCELLED': 'Payment was cancelled.',
            'PAYMENT_TIMEOUT': 'Payment session timed out. Please try again.'
        };

        return errorMessages[errorCode] || errorDescription || 'An unexpected error occurred.';
    }

    function isAppointmentRetryableError(errorCode) {
        const retryableErrors = [
            'NETWORK_ERROR',
            'SERVER_ERROR', 
            'GATEWAY_ERROR',
            'PAYMENT_TIMEOUT',
            'OTP_VERIFICATION_FAILED'
        ];
        
        return retryableErrors.includes(errorCode);
    }

    // MCQ Functions
    function checkAndShowMCQQuestions(bookingData) {
        console.debug('MCQ: checkAndShowMCQQuestions called', bookingData);
        console.debug('MCQ: bookingData keys:', Object.keys(bookingData));
        console.debug('MCQ: professional_id:', bookingData.professional_id);
        console.debug('MCQ: redirect_url:', bookingData.redirect_url);
        
        // Use professional_id from the payment response instead of session
        if (!bookingData.professional_id) {
            console.debug('MCQ: No professional_id in response, proceeding to success page');
            // No professional_id in response, proceed to success page
            proceedToSuccessPage(bookingData);
            return;
        }

        console.debug('MCQ: Fetching MCQ questions for professional_id:', bookingData.professional_id);
        // Fetch MCQ questions for the service
        fetch("{{ route('get.mcq.questions') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfTokenValue,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                professional_id: bookingData.professional_id
            })
        })
        .then(res => {
            console.debug('MCQ: MCQ fetch response status:', res.status);
            if (!res.ok) {
                throw new Error(`HTTP ${res.status}: ${res.statusText}`);
            }
            return res.json();
        })
        .then(data => {
            console.debug('MCQ: MCQ fetch response data:', data);
            if (data.status === 'success' && data.mcq_questions && data.mcq_questions.length > 0) {
                console.debug('MCQ: Found', data.mcq_questions.length, 'MCQ questions, showing modal');
                // Show MCQ modal
                showMCQModal(data.mcq_questions, data.service_id, bookingData);
            } else {
                console.debug('MCQ: No MCQ questions found, proceeding to success page');
                // No MCQ questions, show success modal and proceed
                showSuccessModal('Booking confirmed successfully!');
                setTimeout(() => {
                    proceedToSuccessPage(bookingData);
                }, 2000);
            }
        })
        .catch(error => {
            console.error('MCQ: Error fetching MCQ questions:', error);
            console.error('MCQ: Full error details:', error.message, error.stack);
            // Show default success modal and proceed to success page
            showSuccessModal('Booking confirmed successfully!');
            setTimeout(() => {
                console.debug('MCQ: Error fallback - proceeding to success page');
                proceedToSuccessPage(bookingData);
            }, 2000);
        });
    }

    function showSuccessModal(message) {
        console.debug('MCQ: showSuccessModal called with message:', message);
        Swal.fire({
            title: 'Success!',
            text: message,
            icon: 'success',
            timer: 3000,
            timerProgressBar: true,
            allowOutsideClick: false,
            showConfirmButton: false,
            showClass: {
                popup: 'animate__animated animate__bounceIn animate__faster'
            },
            hideClass: {
                popup: 'animate__animated animate__fadeOutUp animate__faster'
            }
        });
    }

    function proceedToSuccessPage(bookingData) {
        console.debug('MCQ: proceedToSuccessPage called', bookingData);
        console.debug('MCQ: redirect_url:', bookingData.redirect_url);
        
        // Ensure we have a redirect URL
        const redirectUrl = bookingData.redirect_url || "{{ route('user.booking.success') }}";
        console.debug('MCQ: Final redirect URL:', redirectUrl);
        
        // Show final success message before redirect
        Swal.fire({
            title: 'Booking Confirmed!',
            text: 'Redirecting to success page...',
            icon: 'success',
            timer: 2000,
            timerProgressBar: true,
            allowOutsideClick: false,
            showConfirmButton: false,
            showClass: {
                popup: 'animate__animated animate__bounceIn animate__faster'
            },
            hideClass: {
                popup: 'animate__animated animate__fadeOutUp animate__faster'
            }
        }).then(() => {
            console.debug('MCQ: Executing redirect to:', redirectUrl);
            // Force redirect
            window.location.href = redirectUrl;
        });
    }

    let currentQuestionIndex = 0;
    let mcqQuestions = [];
    let mcqAnswers = [];
    let mcqServiceId = null;
    let mcqBookingData = null;

    function showMCQModal(questions, serviceId, bookingData) {
        console.debug('MCQ: showMCQModal called', { questionsCount: (questions || []).length, serviceId, bookingData });
        mcqQuestions = questions;
        mcqServiceId = serviceId;
        mcqBookingData = bookingData;
        currentQuestionIndex = 0;
        mcqAnswers = [];

        // Create modal HTML
        const modalHtml = `
            <div class="modal fade" id="mcqModal" tabindex="-1" role="dialog" aria-labelledby="mcqModalLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">
                <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="mcqModalLabel">
                                <i class="fa fa-clipboard-list"></i> Service Feedback Questions
                            </h5>
                        </div>
                        <div class="modal-body">
                            <div class="progress mb-4">
                                <div class="progress-bar progress-bar-striped progress-bar-animated" 
                                     role="progressbar" style="width: 0%" id="mcqProgress">
                                </div>
                            </div>
                            <div id="mcqQuestionContainer">
                                <!-- Question content will be dynamically inserted here -->
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" id="mcqSkipBtn">
                                <i class="fa fa-skip-forward"></i> Skip Questions
                            </button>
                            <div class="navigation-buttons">
                                <button type="button" class="btn btn-secondary" id="mcqPrevBtn" style="display: none;">
                                    <i class="fa fa-arrow-left"></i> Previous
                                </button>
                                <button type="button" class="btn btn-primary" id="mcqNextBtn">
                                    Next <i class="fa fa-arrow-right"></i>
                                </button>
                                <button type="button" class="btn btn-success" id="mcqSubmitBtn" style="display: none;">
                                    <i class="fa fa-check"></i> Submit Answers
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Remove existing modal if any
        const existingModal = document.getElementById('mcqModal');
        if (existingModal) {
            existingModal.remove();
        }

        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHtml);

        // Show first question
        showCurrentQuestion();

        // Add event listeners for buttons
        document.getElementById('mcqPrevBtn').addEventListener('click', previousQuestion);
        document.getElementById('mcqNextBtn').addEventListener('click', nextQuestion);
        document.getElementById('mcqSubmitBtn').addEventListener('click', submitMCQAnswers);
        document.getElementById('mcqSkipBtn').addEventListener('click', skipMCQQuestions);

        // Show modal - try different modal initialization methods
        const modalElement = document.getElementById('mcqModal');
        let modal;
        
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            // Bootstrap 5
            modal = new bootstrap.Modal(modalElement);
        } else if (typeof $ !== 'undefined' && $.fn.modal) {
            // Bootstrap 4 with jQuery
            $(modalElement).modal('show');
            console.debug('MCQ: jQuery modal shown');
            return;
        } else {
            // Fallback - manual show
            modalElement.style.display = 'block';
            modalElement.classList.add('show');
            document.body.classList.add('modal-open');
            console.debug('MCQ: fallback modal shown');
            return;
        }
        
        modal.show();
        console.debug('MCQ: bootstrap modal shown');
    }

    function showCurrentQuestion() {
        if (currentQuestionIndex >= mcqQuestions.length) return;

        const question = mcqQuestions[currentQuestionIndex];
        const progress = ((currentQuestionIndex + 1) / mcqQuestions.length) * 100;
        
        // Update progress bar
        document.getElementById('mcqProgress').style.width = progress + '%';
        document.getElementById('mcqProgress').textContent = `${currentQuestionIndex + 1} of ${mcqQuestions.length}`;

        let questionHtml = `
            <div class="question-card">
                <h6 class="mb-3">
                    <span class="badge bg-primary me-2">${currentQuestionIndex + 1}</span>
                    ${question.question}
                </h6>
        `;

        if (question.question_type === 'mcq') {
            questionHtml += '<div class="options-container">';
            
            if (question.formatted_options && Array.isArray(question.formatted_options)) {
                question.formatted_options.forEach((option, index) => {
                    questionHtml += `
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="mcq_answer_${question.id}" 
                                   id="option_${question.id}_${index}" value="${option}">
                            <label class="form-check-label" for="option_${question.id}_${index}">
                                ${option}
                            </label>
                        </div>
                    `;
                });
            }

            if (question.has_other_option) {
                questionHtml += `
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="mcq_answer_${question.id}" 
                               id="option_${question.id}_other" value="Other">
                        <label class="form-check-label" for="option_${question.id}_other">
                            Other
                        </label>
                    </div>
                    <div class="mt-2" id="other_text_${question.id}" style="display: none;">
                        <input type="text" class="form-control" placeholder="Please specify..." 
                               id="other_input_${question.id}">
                    </div>
                `;
            }

            questionHtml += '</div>';
        } else {
            // Text question
            questionHtml += `
                <div class="form-group">
                    <textarea class="form-control" rows="4" id="text_answer_${question.id}" 
                              placeholder="Please enter your answer..."></textarea>
                </div>
            `;
        }

        questionHtml += '</div>';

        document.getElementById('mcqQuestionContainer').innerHTML = questionHtml;

        // Add event listener for "Other" option if it exists
        if (question.has_other_option) {
            const otherRadio = document.getElementById(`option_${question.id}_other`);
            const otherTextDiv = document.getElementById(`other_text_${question.id}`);
            const allRadios = document.querySelectorAll(`input[name="mcq_answer_${question.id}"]`);

            allRadios.forEach(radio => {
                radio.addEventListener('change', function() {
                    if (this.value === 'Other') {
                        otherTextDiv.style.display = 'block';
                    } else {
                        otherTextDiv.style.display = 'none';
                    }
                });
            });
        }

        // Update button visibility
        updateMCQButtons();

        // Restore previous answer if exists
        if (mcqAnswers[currentQuestionIndex]) {
            const savedAnswer = mcqAnswers[currentQuestionIndex];
            if (question.question_type === 'mcq') {
                const radio = document.querySelector(`input[name="mcq_answer_${question.id}"][value="${savedAnswer.answer}"]`);
                if (radio) {
                    radio.checked = true;
                    if (savedAnswer.answer === 'Other' && savedAnswer.other_answer) {
                        document.getElementById(`other_text_${question.id}`).style.display = 'block';
                        document.getElementById(`other_input_${question.id}`).value = savedAnswer.other_answer;
                    }
                }
            } else {
                document.getElementById(`text_answer_${question.id}`).value = savedAnswer.answer;
            }
        }
    }

    function updateMCQButtons() {
        const prevBtn = document.getElementById('mcqPrevBtn');
        const nextBtn = document.getElementById('mcqNextBtn');
        const submitBtn = document.getElementById('mcqSubmitBtn');

        // Show/hide previous button
        prevBtn.style.display = currentQuestionIndex > 0 ? 'inline-block' : 'none';

        // Show/hide next and submit buttons
        if (currentQuestionIndex === mcqQuestions.length - 1) {
            nextBtn.style.display = 'none';
            submitBtn.style.display = 'inline-block';
        } else {
            nextBtn.style.display = 'inline-block';
            submitBtn.style.display = 'none';
        }
    }

    function previousQuestion() {
        console.log('Previous button clicked, current index:', currentQuestionIndex);
        if (currentQuestionIndex > 0) {
            saveCurrentAnswer();
            currentQuestionIndex--;
            showCurrentQuestion();
        }
    }

    function nextQuestion() {
        console.log('Next button clicked, current index:', currentQuestionIndex);
        if (currentQuestionIndex < mcqQuestions.length - 1) {
            if (saveCurrentAnswer()) {
                currentQuestionIndex++;
                showCurrentQuestion();
            }
        }
    }

    function saveCurrentAnswer() {
        const question = mcqQuestions[currentQuestionIndex];
        console.log('Saving answer for question:', question);
        let answer = '';
        let otherAnswer = '';

        if (question.question_type === 'mcq') {
            const selectedRadio = document.querySelector(`input[name="mcq_answer_${question.id}"]:checked`);
            console.log('Selected radio:', selectedRadio);
            if (!selectedRadio) {
                if (typeof toastr !== 'undefined') {
                    toastr.warning('Please select an answer before proceeding.');
                } else {
                    alert('Please select an answer before proceeding.');
                }
                return false;
            }
            
            answer = selectedRadio.value;
            
            if (answer === 'Other') {
                const otherInput = document.getElementById(`other_input_${question.id}`);
                if (!otherInput || !otherInput.value.trim()) {
                    if (typeof toastr !== 'undefined') {
                        toastr.warning('Please specify your other answer.');
                    } else {
                        alert('Please specify your other answer.');
                    }
                    return false;
                }
                otherAnswer = otherInput.value.trim();
            }
        } else {
            const textArea = document.getElementById(`text_answer_${question.id}`);
            if (!textArea || !textArea.value.trim()) {
                if (typeof toastr !== 'undefined') {
                    toastr.warning('Please enter your answer before proceeding.');
                } else {
                    alert('Please enter your answer before proceeding.');
                }
                return false;
            }
            answer = textArea.value.trim();
        }

        // Save or update answer
        mcqAnswers[currentQuestionIndex] = {
            mcq_id: question.id,
            question: question.question,
            answer: answer,
            other_answer: otherAnswer
        };

        console.log('Answer saved:', mcqAnswers[currentQuestionIndex]);
        return true;
    }

    function submitMCQAnswers() {
        // Save the last answer
        if (!saveCurrentAnswer()) {
            return;
        }

        // Show loading
        const submitBtn = document.getElementById('mcqSubmitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Submitting...';
        submitBtn.disabled = true;

        // Submit answers
        fetch("{{ route('user.mcq.submit') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfTokenValue,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                service_id: mcqServiceId,
                answers: mcqAnswers
            })
        })
        .then(res => res.json())
        .then(data => {
            console.debug('MCQ: Submit MCQ response:', data);
            if (data.status === 'success') {
                console.debug('MCQ: submitMCQAnswers successful response', data);
                // Close MCQ modal
                const modalElement = document.getElementById('mcqModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const modal = bootstrap.Modal.getInstance(modalElement);
                    if (modal) modal.hide();
                } else if (typeof $ !== 'undefined' && $.fn.modal) {
                    $(modalElement).modal('hide');
                } else {
                    modalElement.style.display = 'none';
                    modalElement.classList.remove('show');
                    document.body.classList.remove('modal-open');
                    // Remove modal backdrop if exists
                    const backdrop = document.querySelector('.modal-backdrop');
                    if (backdrop) backdrop.remove();
                }
                
                // Show thank you message and proceed to success page
                Swal.fire({
                    title: 'Thank You!',
                    text: 'Your feedback has been submitted successfully.',
                    icon: 'success',
                    timer: 2000,
                    timerProgressBar: true,
                    allowOutsideClick: false,
                    showConfirmButton: false
                }).then(() => {
                    console.debug('MCQ: proceeding to success page with mcqBookingData', mcqBookingData);
                    proceedToSuccessPage(mcqBookingData);
                });
            } else {
                console.error('MCQ: Failed to submit answers:', data.message);
                // Reset button and show error
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                if (typeof toastr !== 'undefined') {
                    toastr.error(data.message || 'Failed to submit answers. Please try again.');
                } else {
                    alert(data.message || 'Failed to submit answers. Please try again.');
                }
            }
        })
        .catch(error => {
            console.error('MCQ: Error submitting MCQ answers:', error);
            console.error('MCQ: Full submission error details:', error.message, error.stack);
            // Reset button and show error
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
            if (typeof toastr !== 'undefined') {
                toastr.error('Failed to submit answers. Please try again.');
            } else {
                alert('Failed to submit answers. Please try again.');
            }
            // Alternatively, proceed to success page anyway after showing error
            // setTimeout(() => proceedToSuccessPage(mcqBookingData), 3000);
        });
    }

    function skipMCQQuestions() {
        console.debug('MCQ: Skip button clicked');
        
        // Show confirmation modal
        Swal.fire({
            title: 'Skip Questions?',
            text: 'You can always provide feedback later. Your booking will be confirmed.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '<i class="fa fa-check"></i> Yes, Skip',
            cancelButtonText: '<i class="fa fa-times"></i> Continue Questions',
            confirmButtonColor: '#8A0F4D',
            cancelButtonColor: '#6B6B7A',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                console.debug('MCQ: User confirmed skip, closing modal and proceeding to success');
                
                // Close MCQ modal
                const modalElement = document.getElementById('mcqModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const modal = bootstrap.Modal.getInstance(modalElement);
                    if (modal) modal.hide();
                } else if (typeof $ !== 'undefined' && $.fn.modal) {
                    $(modalElement).modal('hide');
                } else {
                    modalElement.style.display = 'none';
                    modalElement.classList.remove('show');
                    document.body.classList.remove('modal-open');
                    // Remove modal backdrop if exists
                    const backdrop = document.querySelector('.modal-backdrop');
                    if (backdrop) backdrop.remove();
                }
                
                // Show brief message and proceed to success page
                Swal.fire({
                    title: 'Booking Confirmed!',
                    text: 'Your payment was successful and booking is confirmed.',
                    icon: 'success',
                    timer: 2000,
                    timerProgressBar: true,
                    allowOutsideClick: false,
                    showConfirmButton: false
                }).then(() => {
                    console.debug('MCQ: Skip - proceeding to success page with mcqBookingData', mcqBookingData);
                    proceedToSuccessPage(mcqBookingData);
                });
            }
        });
    }
});
</script>

<!-- YuktiOne booking interaction styles -->
<style>
.payment-failure-popup {
    font-family: "DM Sans", sans-serif;
}

.payment-failure-confirm,
.payment-failure-cancel {
    border-radius: 0.75rem !important;
    font-weight: 600 !important;
    padding: 10px 20px !important;
}

.swal2-icon.swal2-error {
    border-color: #C85B65 !important;
    color: #C85B65 !important;
}

.swal2-icon.swal2-warning {
    border-color: #B78538 !important;
    color: #B78538 !important;
}

.swal2-icon.swal2-info {
    border-color: #8A0F4D !important;
    color: #8A0F4D !important;
}

.btn_1[disabled] {
    cursor: not-allowed;
    opacity: 0.7;
}

.btn_1 .fa-spinner {
    animation: yk-spin 1s linear infinite;
}

@keyframes yk-spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.btn_1 {
    transition: background-color 0.2s ease, border-color 0.2s ease;
}

.loading-overlay {
    align-items: center;
    backdrop-filter: blur(2px);
    background: rgba(247, 250, 251, 0.92);
    display: none;
    height: 100%;
    justify-content: center;
    left: 0;
    position: fixed;
    top: 0;
    width: 100%;
    z-index: 9999;
}

.loading-overlay.show {
    display: flex;
}

.loading-spinner {
    animation: yk-spin 1s linear infinite;
    border: 4px solid #D9D9DE;
    border-radius: 50%;
    border-top-color: #8A0F4D;
    height: 50px;
    width: 50px;
}

#mcqModal .modal-content {
    background: #ffffff;
    border: 1px solid #D9D9DE;
    border-radius: 1.25rem;
    box-shadow: 0 18px 42px -20px rgb(110 11 60 / 0.24);
    overflow: hidden;
}

#mcqModal .modal-header {
    background: #F8EAF1;
    border-bottom: 1px solid #D9D9DE;
    color: #1F1F1F;
    padding: 1.25rem 1.5rem;
}

#mcqModal .modal-title {
    align-items: center;
    color: #1F1F1F;
    display: flex;
    font-size: 1.125rem;
    font-weight: 700;
    gap: 0.75rem;
}

#mcqModal .modal-title i {
    color: #8A0F4D;
}

#mcqModal .modal-body {
    background: #ffffff;
    padding: 1.5rem;
}

#mcqModal .modal-footer {
    align-items: center;
    background: #FFF8FB;
    border-top: 1px solid #D9D9DE;
    display: flex;
    gap: 0.75rem;
    justify-content: space-between;
    padding: 1rem 1.5rem;
}

#mcqModal .modal-footer .navigation-buttons {
    align-items: center;
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.question-card {
    background: #ffffff;
    border: 1px solid #D9D9DE;
    border-radius: 1rem;
    box-shadow: 0 2px 8px rgb(110 11 60 / 0.05);
    margin-bottom: 1rem;
    padding: 1.25rem;
}

.question-card h6 {
    color: #1F1F1F;
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.5;
    margin-bottom: 1rem;
}

.question-card .badge {
    background: #F8EAF1;
    border-radius: 999px;
    color: #6E0B3C;
    font-size: 0.8125rem;
    font-weight: 600;
    padding: 0.35rem 0.7rem;
}

.options-container {
    display: grid;
    gap: 0.75rem;
}

.options-container .form-check {
    background: #FFF8FB;
    border: 1px solid #D9D9DE;
    border-radius: 0.75rem;
    cursor: pointer;
    margin-bottom: 0;
    padding: 0.9rem 1rem;
    transition: border-color 0.2s ease, background-color 0.2s ease;
}

.options-container .form-check:hover {
    background: #F8EAF1;
    border-color: #8A0F4D;
}

.options-container .form-check-label {
    color: #6B6B7A;
    cursor: pointer;
    font-size: 0.95rem;
    font-weight: 500;
    margin-left: 0.5rem;
}

.options-container .form-check-input {
    accent-color: #8A0F4D;
}

.options-container .form-check-input:checked + .form-check-label {
    color: #1F1F1F;
    font-weight: 600;
}

.options-container .form-check:has(.form-check-input:checked) {
    background: #F8EAF1;
    border-color: #8A0F4D;
}

.progress {
    background: #D9D9DE;
    border-radius: 999px;
    height: 0.5rem;
    overflow: hidden;
}

.progress-bar {
    background: #8A0F4D;
    border-radius: 999px;
    color: #fff;
    font-size: 0.65rem;
    font-weight: 600;
    line-height: 0.5rem;
    text-align: center;
    transition: width 0.3s ease;
}

#mcqModal .btn {
    border-radius: 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
    letter-spacing: 0;
    min-height: 2.75rem;
    padding: 0.625rem 1.1rem;
    text-transform: none;
}

#mcqModal .btn-primary {
    background: #8A0F4D;
    border-color: #8A0F4D;
    color: #fff;
}

#mcqModal .btn-primary:hover {
    background: #6E0B3C;
    border-color: #6E0B3C;
}

#mcqModal .btn-secondary {
    background: #F6EEF9;
    border-color: #D9D9DE;
    color: #1F1F1F;
}

#mcqModal .btn-secondary:hover {
    background: #d9e6f5;
    color: #1F1F1F;
}

#mcqModal .btn-success {
    background: #1D8C65;
    border-color: #1D8C65;
    color: #fff;
}

#mcqModal .btn-success:hover {
    background: #177553;
    border-color: #177553;
}

#mcqModal .btn-outline-secondary {
    background: transparent;
    border: 1px solid #D9D9DE;
    color: #6B6B7A;
}

#mcqModal .btn-outline-secondary:hover {
    background: #FFF8FB;
    border-color: #8A0F4D;
    color: #8A0F4D;
}

#mcqModal textarea.form-control,
#mcqModal input[type="text"].form-control {
    background: #ffffff;
    border: 1px solid #D9D9DE;
    border-radius: 0.75rem;
    box-shadow: none;
    font-size: 0.95rem;
    padding: 0.75rem 0.9rem;
}

#mcqModal textarea.form-control:focus,
#mcqModal input[type="text"].form-control:focus {
    border-color: #8A0F4D;
    box-shadow: 0 0 0 3px rgb(54 135 127 / 0.12);
    transform: none;
}

@media (max-width: 768px) {
    #mcqModal .modal-content {
        margin: 0.75rem;
    }

    #mcqModal .modal-header,
    #mcqModal .modal-body,
    #mcqModal .modal-footer {
        padding: 1rem;
    }

    #mcqModal .modal-footer {
        align-items: stretch;
        flex-direction: column;
    }

    #mcqModal .modal-footer .navigation-buttons,
    #mcqModal .btn {
        width: 100%;
    }
}
</style>

@endsection
