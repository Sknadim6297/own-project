<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\BookingSummaryMail;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\McqAnswer;
use App\Models\PaymentFailureLog;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Models\ServiceMCQ;
use App\Models\User;
use App\Services\Mobile\ExpertBookingCatalog;
use App\Support\Experts\ExpertConsultationAccess;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use App\Services\Payments\RazorpayPaymentGuard;
use App\Services\Terms\TermsAcceptanceService;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Razorpay\Api\Api;

/**
 * Mobile consultation booking — the website flow (session-store → booking summary →
 * initiate-payment → verify-payment → MCQ) without PHP sessions. The server prices the plan
 * itself; the app never sends an amount. Pending orders live in the cache, keyed by the
 * Razorpay order id, and are bound to the customer who created them.
 */
class ExpertBookingController extends Controller
{
    private const ORDER_TTL_MINUTES = 120;

    public function __construct(
        private readonly ExpertBookingCatalog $catalog,
        private readonly TermsAcceptanceService $terms,
        private readonly ConsultationPaymentGateway $payments,
    ) {
    }

    /** Booking summary page: plan, sessions and the GST breakdown, priced on the server. */
    public function checkout(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        if ($blocked = $this->termsBlock($user)) {
            return $blocked;
        }
        [$professional, $rate, $picks] = $this->selection($request);

        return response()->json([
            'status' => 'success',
            'checkout' => $this->summary($professional, $rate, $picks) + [
                'customer' => ['name' => $user->name, 'email' => $user->email, 'phone' => $this->phoneOf($user)],
            ],
        ]);
    }

    /** Website initiatePayment: creates the Razorpay order for the server-computed total. */
    public function order(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        if ($blocked = $this->termsBlock($user)) {
            return $blocked;
        }
        $driver = config('services.consultation_gateway.driver');
        if (! in_array($driver, [PaymentGatewaySupport::DRIVER_CASHFREE, PaymentGatewaySupport::DRIVER_RAZORPAY], true)) {
            return response()->json([
                'status' => 'error',
                'message' => app(\App\Services\Payments\MockConsultationGateway::class)->available()
                    ? 'Development checkout is available on the local website only.'
                    : 'Payments are not available right now.',
            ], 503);
        }
        $request->validate(['phone' => ['required', 'string', 'regex:/^\d{10}$/']], [
            'phone.regex' => 'Enter a 10-digit mobile number.',
        ]);
        [$professional, $rate, $picks] = $this->selection($request);
        $summary = $this->summary($professional, $rate, $picks);

        if (! $this->payments->configured()) {
            Log::error('Mobile booking: payment gateway not configured');

            return response()->json([
                'status' => 'error',
                'message' => 'Payments are not available right now. Please try again later.',
            ], 503);
        }

        if (\App\Support\Catalogue\YuktiOneSessionPlans::isFreeHandRate($rate)) {
            try {
                $booking = app(\App\Services\Booking\ConsultationBookingCompleter::class)->completeFreeHand(
                    $user,
                    $professional,
                    $rate,
                    $picks,
                    (string) $request->input('phone'),
                    $summary['service_name'] ?? null,
                );
                app(\App\Services\Booking\ConsultationBookingCompleter::class)->afterConfirm($booking);

                return $this->confirmed($booking->fresh('timedates'));
            } catch (\RuntimeException $exception) {
                if ($exception->getMessage() === 'slot_conflict') {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'That time was just taken. Please choose another slot.',
                    ], 409);
                }
                throw $exception;
            }
        }

        $paise = (int) round($summary['amounts']['total'] * 100);
        if (! $summary['payable']) {
            return response()->json([
                'status' => 'error',
                'message' => "This plan can't be booked online yet. Please choose another plan.",
            ], 422);
        }

        $intent = [
            'source' => 'mobile_consultation',
            'user_id' => $user->id,
            'professional_id' => $professional->id,
            'rate_id' => $rate->id,
            'plan_type' => $summary['plan_type'],
            'bookings' => $picks,
            'amounts' => $summary['amounts'],
            'service_name' => $summary['service_name'],
            'phone' => $request->input('phone'),
            'paise' => $paise,
        ];

        if (PaymentGatewaySupport::cashfreeSelected()) {
            $capturedReview = \App\Models\CashfreePaymentOrder::query()
                ->where('user_id', $user->id)
                ->whereIn('source', ['web_consultation', 'mobile_consultation'])
                ->whereIn('status', ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'])
                ->latest('id')
                ->first();
            if ($capturedReview) {
                $state = \App\Services\Payments\CashfreePaymentStatus::present($capturedReview->status);

                return response()->json([
                    'status' => 'review',
                    'can_pay' => false,
                    'payment_label' => $state['label'],
                    'message' => $state['message'],
                ], 409);
            }

            try {
                $merchantOrderId = 'ymb_'.$user->id.'_'.bin2hex(random_bytes(4));
                $order = $this->payments->cashfree()->createOrder(
                    $merchantOrderId,
                    $paise,
                    [
                        'customer_id' => 'user_'.$user->id,
                        'customer_name' => (string) $user->name,
                        'customer_email' => (string) $user->email,
                        'customer_phone' => (string) $request->input('phone'),
                    ],
                    ['notify_url' => url('/webhooks/cashfree')],
                    ['source' => 'mobile_app', 'professional_id' => (string) $professional->id],
                );
            } catch (\Throwable $e) {
                Log::error('Mobile booking: Cashfree order failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

                return response()->json(['status' => 'error', 'message' => "We couldn't start the payment. Please try again."], 502);
            }

            Cache::put($this->orderKey($merchantOrderId), $intent, now()->addMinutes(self::ORDER_TTL_MINUTES));
            $this->payments->rememberOrder($merchantOrderId, $intent, self::ORDER_TTL_MINUTES);

            return response()->json([
                'status' => 'success',
                'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
                'order' => [
                    'id' => $merchantOrderId,
                    'amount' => $paise,
                    'currency' => 'INR',
                    'payment_session_id' => $order['payment_session_id'] ?? null,
                    'cashfree_mode' => $this->payments->cashfreeCheckoutMode(),
                    'name' => 'YuktiOne',
                    'description' => "{$summary['plan_label']} session with {$professional->name}",
                    'prefill' => ['name' => $user->name, 'email' => $user->email, 'contact' => $request->input('phone')],
                ],
            ]);
        }

        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        try {
            $order = (new Api($key, $secret))->order->create([
                'amount' => $paise,
                'currency' => 'INR',
                'payment_capture' => 1,
                'notes' => ['source' => 'mobile_app', 'professional_id' => (string) $professional->id, 'user_id' => (string) $user->id],
            ]);
        } catch (\Throwable $e) {
            Log::error('Mobile booking: Razorpay order failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json(['status' => 'error', 'message' => "We couldn't start the payment. Please try again."], 502);
        }

        Cache::put($this->orderKey($order->id), $intent, now()->addMinutes(self::ORDER_TTL_MINUTES));
        $this->payments->rememberOrder($order->id, $intent, self::ORDER_TTL_MINUTES);

        return response()->json([
            'status' => 'success',
            'gateway' => PaymentGatewaySupport::DRIVER_RAZORPAY,
            'order' => [
                'id' => $order->id,
                'amount' => $paise,
                'currency' => 'INR',
                'key' => $key,
                'name' => 'YuktiOne',
                'description' => "{$summary['plan_label']} session with {$professional->name}",
                'prefill' => ['name' => $user->name, 'email' => $user->email, 'contact' => $request->input('phone')],
            ],
        ]);
    }

    /** Website verifyPayment: checks the signature, then saves the booking exactly like the website. */
    public function verify(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $isCashfree = $request->filled('cashfree_order_id');
        $data = $request->validate($isCashfree ? [
            'cashfree_order_id' => ['required', 'string', 'max:64'],
        ] : [
            'razorpay_order_id' => ['required', 'string', 'max:64'],
            'razorpay_payment_id' => ['required', 'string', 'max:64'],
            'razorpay_signature' => ['required', 'string', 'max:256'],
        ]);

        $orderRef = $isCashfree ? (string) $data['cashfree_order_id'] : (string) $data['razorpay_order_id'];
        $existing = $isCashfree
            ? Booking::where('gateway_merchant_order_id', $orderRef)->where('user_id', $user->id)->first()
            : Booking::where('payment_id', $data['razorpay_payment_id'])->where('user_id', $user->id)->first();
        if ($existing) {
            return $this->confirmed($existing);
        }

        if ($isCashfree) {
            $result = app(\App\Services\Payments\CashfreePaymentReconciler::class)->reconcile($orderRef, [
                'user_id' => (int) $user->id,
            ]);
            if (($result['status'] ?? '') === 'finalized' && ! empty($result['record_id'])) {
                $booking = Booking::whereKey($result['record_id'])->where('user_id', $user->id)->first();
                if ($booking) {
                    return $this->confirmed($booking);
                }
            }

            $state = \App\Services\Payments\CashfreePaymentStatus::forMerchantOrder($orderRef);
            if (($result['status'] ?? '') === 'recovery_required' || ($state['code'] ?? '') === 'review') {
                return response()->json([
                    'status' => 'review',
                    'payment_state' => 'review',
                    'payment_label' => $state['label'],
                    'can_pay' => false,
                    'message' => $state['message'],
                    'reconciliation' => $result['reason'] ?? 'recovery_required',
                ], 409);
            }

            return response()->json([
                'status' => ($state['code'] ?? '') === 'pending' ? 'pending' : 'error',
                'payment_state' => $state['code'] ?? 'pending',
                'payment_label' => $state['label'] ?? 'Payment Pending',
                'can_pay' => (bool) ($state['can_pay'] ?? false),
                'message' => $result['message'] ?? $state['message'] ?? "We couldn't verify this payment. If money was deducted, please contact support with your payment ID.",
                'reconciliation' => $result['reason'] ?? ($result['status'] ?? null),
            ], ($result['status'] ?? '') === 'unpaid' ? 422 : 409);
        }

        $intent = Cache::get($this->orderKey($orderRef)) ?? $this->payments->recallOrder($orderRef);
        if (! is_array($intent) || (int) $intent['user_id'] !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => "We couldn't find this payment's booking. If money was deducted, please contact support with your payment ID.",
            ], 404);
        }

        $verifiedPaymentId = null;
        try {
            $expectedPaise = (int) ($intent['paise'] ?? 0);
            if ($isCashfree) {
                $verifiedPaymentId = $this->payments->cashfree()->capturedPaymentEvidence($orderRef, $expectedPaise)->paymentId;
            } else {
                $this->payments->verifyRazorpayCheckoutSignature($data);
                if ($expectedPaise > 0) {
                    $this->payments->assertRazorpayCapturedOrderPayment($data['razorpay_payment_id'], $orderRef, $expectedPaise);
                }
                $verifiedPaymentId = (string) $data['razorpay_payment_id'];
            }
        } catch (\Throwable $e) {
            Log::warning('Mobile booking: payment verification failed', [
                'user_id' => $user->id,
                'order' => $orderRef,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => "We couldn't verify this payment. If money was deducted, please contact support with your payment ID.",
            ], 422);
        }

        $lock = Cache::lock('v1-booking-verify:'.$orderRef, 30);
        if (! $lock->get()) {
            return response()->json(['status' => 'error', 'message' => 'This payment is already being confirmed. Please wait a moment.'], 409);
        }

        try {
            $existing = Booking::where('payment_id', $verifiedPaymentId)->where('user_id', $user->id)->first();
            if ($existing) {
                return $this->confirmed($existing);
            }

            $professional = Professional::with(['profile', 'professionalServices.service'])->findOrFail($intent['professional_id']);
            if ($professional->status !== 'accepted' || ! $professional->active) {
                Log::error('Mobile booking: expert unavailable after payment', [
                    'order' => $orderRef,
                    'professional_id' => $professional->id,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'This expert is no longer available. If money was deducted, please contact support with your payment ID.',
                    'payment_id' => $verifiedPaymentId,
                    'reconciliation' => 'expert_unavailable',
                ], 409);
            }

            $bookingBlock = app(\App\Support\Experts\ExpertEligibility::class)->bookingBlockReason($professional);
            if ($bookingBlock !== null) {
                Log::error('Mobile booking: consultation unavailable after payment', [
                    'order' => $orderRef,
                    'professional_id' => $professional->id,
                    'reason' => $bookingBlock,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => $bookingBlock.' If money was deducted, please contact support with your payment ID.',
                    'payment_id' => $verifiedPaymentId,
                    'reconciliation' => 'consultation_unavailable',
                ], 409);
            }

            $conflicts = [];
            foreach ($intent['bookings'] as $entry) {
                if (BookingTimedate::isSlotBooked($professional->id, $entry['date'], $entry['time_slot'])) {
                    $conflicts[] = $entry;
                }
            }
            if ($conflicts !== []) {
                // Paid callback must not create a conflicting booking. Support reconciles the payment.
                Log::error('Mobile booking: slot taken between order and payment — booking not created', [
                    'order' => $orderRef,
                    'payment_id' => $verifiedPaymentId,
                    'conflicts' => $conflicts,
                ]);
                try {
                    PaymentFailureLog::query()->create([
                        'user_id' => $user->id,
                        'professional_id' => $professional->id,
                        'booking_type' => 'consultation',
                        'razorpay_order_id' => $isCashfree ? null : $orderRef,
                        'razorpay_payment_id' => $isCashfree ? null : $verifiedPaymentId,
                        'error_code' => 'slot_conflict',
                        'error_description' => 'Slot taken after payment; booking not created',
                        'error_reason' => 'slot_conflict',
                        'amount' => (int) round(((float) ($intent['amounts']['total'] ?? 0)) * 100),
                        'currency' => 'INR',
                        'reference_id' => 'APT-CONFLICT-'.time().'-'.$user->id,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Mobile booking: could not log slot conflict', ['error' => $e->getMessage()]);
                }

                return response()->json([
                    'status' => 'error',
                    'message' => 'That time was booked by someone else while you were paying. Your payment needs support review — please contact YuktiOne with your payment ID. A duplicate booking was not created.',
                    'payment_id' => $verifiedPaymentId,
                    'reconciliation' => 'slot_conflict',
                ], 409);
            }

            $booking = DB::transaction(function () use ($intent, $user, $professional, $verifiedPaymentId, $orderRef, $isCashfree) {
                // Re-check inside the transaction against concurrent confirms.
                foreach ($intent['bookings'] as $entry) {
                    if (BookingTimedate::isSlotBooked($professional->id, $entry['date'], $entry['time_slot'])) {
                        throw new HttpResponseException(response()->json([
                            'status' => 'error',
                            'message' => 'That time was just taken. Your payment needs support review — a duplicate booking was not created.',
                            'payment_id' => $verifiedPaymentId,
                            'reconciliation' => 'slot_conflict',
                        ], 409));
                    }
                }

                $amounts = $intent['amounts'];
                $first = Carbon::parse($intent['bookings'][0]['date']);

                $booking = new Booking();
                $booking->user_id = $user->id;
                $booking->professional_id = $professional->id;
                $booking->plan_type = $intent['plan_type'];
                $booking->customer_phone = $intent['phone'];
                $booking->service_name = $intent['service_name'] ?? 'N/A';
                $booking->session_type = 'online';
                $booking->customer_name = $user->name;
                $booking->customer_email = $user->email;
                $booking->amount = $amounts['total'];
                $booking->base_amount = $amounts['base_amount'];
                $booking->cgst_amount = $amounts['cgst'];
                $booking->sgst_amount = $amounts['sgst'];
                $booking->igst_amount = $amounts['igst'];
                $booking->payment_id = $verifiedPaymentId;
                $booking->payment_status = 'paid';
                $booking->payment_gateway = $isCashfree ? PaymentGatewaySupport::DRIVER_CASHFREE : PaymentGatewaySupport::DRIVER_RAZORPAY;
                $booking->is_sandbox_payment = $isCashfree && PaymentGatewaySupport::isSandboxEnvironment();
                if ($isCashfree) {
                    $booking->gateway_merchant_order_id = $orderRef;
                } else {
                    $booking->razorpay_order_id = $orderRef;
                }
                $booking->month = $first->format('M');
                $booking->booking_date = $first->format('Y-m-d');
                $booking->days = json_encode(array_map(fn ($b) => Carbon::parse($b['date'])->day, $intent['bookings']));
                $booking->time_slot = json_encode(array_column($intent['bookings'], 'time_slot'));
                $booking->save();

                foreach ($intent['bookings'] as $entry) {
                    BookingTimedate::create([
                        'booking_id' => $booking->id,
                        'date' => Carbon::parse($entry['date'])->format('Y-m-d'),
                        'time_slot' => $entry['time_slot'],
                        'status' => 'pending',
                    ]);
                }

                $rate = app(\App\Services\Booking\SessionPlanPurchaseService::class)->rateForBooking(
                    $booking,
                    isset($intent['rate_id']) ? (int) $intent['rate_id'] : null
                );
                app(\App\Services\Booking\SessionPlanPurchaseService::class)->attachPaidFirstSession(
                    $booking,
                    $rate,
                    count($intent['bookings']),
                    [
                        'payment_reference' => $orderRef,
                        'merchant_order_id' => $isCashfree ? $orderRef : null,
                        'payment_id' => $verifiedPaymentId,
                        'paid_amount' => $booking->amount,
                        'is_sandbox' => (bool) $booking->is_sandbox_payment,
                    ]
                );

                try {
                    app(\App\Services\Meetings\MeetingSessionService::class)
                        ->provisionBooking($booking->fresh('timedates'), false);
                } catch (\Throwable $e) {
                    Log::error('Mobile booking: meeting link provisioning failed', [
                        'booking_id' => $booking->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                return $booking->fresh('timedates');
            });

            Cache::forget($this->orderKey($orderRef));
            $this->payments->forgetOrder($orderRef);
            $this->sendEmails($booking, $professional);

            return $this->confirmed($booking);
        } catch (HttpResponseException $e) {
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /** Customer cancels upcoming consultation timedates (releases slots). No invented refund. */
    public function cancel(Request $request, int $booking): JsonResponse
    {
        $user = $this->customer($request);
        $row = Booking::with('timedates')->whereKey($booking)->where('user_id', $user->id)->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $today = Carbon::today(ExpertBookingCatalog::SLOT_TIMEZONE)->toDateString();

        if ($request->filled('reason')) {
            Log::info('API customer cancelled booking', [
                'booking_id' => $row->id,
                'user_id' => $user->id,
                'reason' => $request->input('reason'),
            ]);
        }

        $coordinator = app(\App\Services\Booking\ConsultationCancellationCoordinator::class);
        $result = $coordinator->cancelUpcoming($row, $today, $request->input('reason'));

        if ($result['duplicate'] ?? false) {
            return response()->json([
                'status' => 'error',
                'message' => 'This appointment was already cancelled.',
                'entitlement' => $result['entitlement'],
            ], 409);
        }

        if (($result['released_slots'] ?? 0) < 1) {
            return response()->json(['status' => 'error', 'message' => 'No upcoming appointment to cancel.'], 404);
        }
        $message = 'Appointment cancelled successfully.';
        if (($result['entitlement']['outcome'] ?? null) === 'restored') {
            $message = 'Appointment cancelled. This session was returned to your prepaid plan. No refund is issued.';
        } elseif (($result['entitlement']['outcome'] ?? null) === 'forfeited' && \App\Support\Booking\PrepaidEntitlementPolicy::enabled()) {
            $message = 'Appointment cancelled. This session is used up under the late-cancellation policy.';
        }

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'booking_id' => $row->id,
            'released_slots' => $result['released_slots'],
            'entitlement' => $result['entitlement'],
        ]);
    }

    /** Website paymentFailed: logs the failure for the support team. */
    public function paymentFailed(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'cashfree_order_id' => ['required_without:razorpay_order_id', 'string', 'max:64'],
            'razorpay_order_id' => ['required_without:cashfree_order_id', 'string', 'max:64'],
            'razorpay_payment_id' => ['nullable', 'string', 'max:64'],
            'error_code' => ['nullable', 'string', 'max:120'],
            'error_description' => ['nullable', 'string', 'max:500'],
            'error_source' => ['nullable', 'string', 'max:120'],
            'error_step' => ['nullable', 'string', 'max:120'],
            'error_reason' => ['nullable', 'string', 'max:120'],
        ]);

        $orderRef = (string) ($data['cashfree_order_id'] ?? $data['razorpay_order_id']);
        $intent = Cache::get($this->orderKey($orderRef));
        if (! is_array($intent) || (int) $intent['user_id'] !== (int) $user->id) {
            return response()->json(['status' => 'error', 'message' => 'Order not found.'], 404);
        }

        try {
            PaymentFailureLog::create([
                'user_id' => $user->id,
                'professional_id' => $intent['professional_id'],
                'booking_type' => 'appointment',
                'amount' => $intent['paise'],
                'razorpay_payment_id' => $data['razorpay_payment_id'] ?? null,
                'razorpay_order_id' => $orderRef,
                'error_code' => $data['error_code'] ?? null,
                'error_description' => $data['error_description'] ?? null,
                'error_source' => $data['error_source'] ?? null,
                'error_step' => $data['error_step'] ?? null,
                'error_reason' => $data['error_reason'] ?? null,
                'phone' => $intent['phone'],
                'reference_id' => 'APT-FAIL-'.time().'-'.$user->id,
                'booking_data' => json_encode($intent),
            ]);
        } catch (\Throwable $e) {
            Log::error('Mobile booking: could not log payment failure', ['error' => $e->getMessage()]);
        }

        return response()->json(['status' => 'success']);
    }

    /** Website getMCQQuestions: the post-payment questionnaire for the expert's service. */
    public function questions(Request $request, int $booking): JsonResponse
    {
        $user = $this->customer($request);
        $owned = $this->ownedBooking($user, $booking);
        $serviceId = ProfessionalService::where('professional_id', $owned->professional_id)->value('service_id');

        $questions = $serviceId
            ? ServiceMCQ::getQuestionsForService($serviceId)->map(fn (ServiceMCQ $question) => [
                'id' => $question->id,
                'question' => strip_tags((string) $question->question),
                'type' => $question->question_type === 'text' ? 'text' : 'mcq',
                'options' => collect($question->formatted_options ?? [])
                    ->map(fn ($option) => trim(strip_tags((string) $option)))
                    ->filter()
                    ->values()
                    ->all(),
                'has_other' => (bool) $question->has_other_option,
            ])->values()->all()
            : [];

        return response()->json([
            'status' => 'success',
            'service_id' => $serviceId,
            'questions' => $questions,
        ]);
    }

    /** Website submitMCQAnswers, linked to the booking straight away. */
    public function answers(Request $request, int $booking): JsonResponse
    {
        $user = $this->customer($request);
        $owned = $this->ownedBooking($user, $booking);
        $data = $request->validate([
            'answers' => ['required', 'array', 'min:1', 'max:50'],
            'answers.*.mcq_id' => ['required', 'integer'],
            'answers.*.answer' => ['required', 'string', 'max:1000'],
            'answers.*.other_answer' => ['nullable', 'string', 'max:1000'],
        ]);

        $serviceId = ProfessionalService::where('professional_id', $owned->professional_id)->value('service_id');
        if (! $serviceId) {
            return response()->json(['status' => 'error', 'message' => 'This booking has no questionnaire.'], 422);
        }
        $questions = ServiceMCQ::getQuestionsForService($serviceId)->keyBy('id');

        foreach ($data['answers'] as $answer) {
            $question = $questions->get((int) $answer['mcq_id']);
            if (! $question) {
                continue;
            }
            $other = isset($answer['other_answer']) ? trim($answer['other_answer']) : null;
            $selected = trim($answer['answer']);
            if ($selected === 'Other' && $other) {
                $selected = $other;
            }
            McqAnswer::updateOrCreate(
                ['user_id' => $user->id, 'service_mcq_id' => $question->id, 'service_id' => $serviceId],
                [
                    'question' => strip_tags((string) $question->question),
                    'selected_answer' => $selected,
                    'other_answer' => $other ?: null,
                    'booking_id' => $owned->id,
                ]
            );
        }

        return response()->json(['status' => 'success', 'message' => 'Thank you, your answers were shared with your expert.']);
    }

    /** Saved questionnaire rows for this customer and service. Same updateOrCreate key as the website. */
    public function savedAnswers(Request $request, int $booking): JsonResponse
    {
        $user = $this->customer($request);
        $owned = $this->ownedBooking($user, $booking);
        $serviceId = ProfessionalService::where('professional_id', $owned->professional_id)->value('service_id');
        $rows = $serviceId
            ? McqAnswer::query()
                ->where('user_id', $user->id)
                ->where('service_id', $serviceId)
                ->orderBy('id')
                ->get()
            : collect();

        return response()->json([
            'status' => 'success',
            'answers' => $rows->map(fn (McqAnswer $row) => [
                'mcq_id' => $row->service_mcq_id,
                'question' => $row->question,
                'selected_answer' => $row->selected_answer,
                'other_answer' => $row->other_answer,
                'booking_id' => $row->booking_id,
                'updated_at' => optional($row->updated_at)->toIso8601String(),
            ])->values(),
        ]);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            $this->fail(403, 'Please sign in with a customer account to book.');
        }

        return $user;
    }

    private function ownedBooking(User $user, int $booking): Booking
    {
        $owned = Booking::where('id', $booking)->where('user_id', $user->id)->first();
        if (! $owned) {
            $this->fail(404, 'Booking not found.');
        }

        return $owned;
    }

    private function fail(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json(['status' => 'error', 'message' => $message], $status));
    }

    private function termsBlock(User $user): ?JsonResponse
    {
        if ($this->terms->hasAcceptedCurrent($user)) {
            return null;
        }

        return response()->json([
            'status' => 'terms_required',
            'message' => 'Please accept the latest Terms & Conditions on the YuktiOne website before booking.',
        ], 403);
    }

    /** @return array{0: Professional, 1: Rate, 2: list<array{date: string, time_slot: string}>} */
    private function selection(Request $request): array
    {
        $data = $request->validate([
            'professional_id' => ['required', 'integer'],
            'rate_id' => ['required', 'integer'],
            'slots' => ['required', 'array', 'min:1', 'max:31'],
            'slots.*.date' => ['required', 'date_format:Y-m-d'],
            'slots.*.time_slot' => ['required', 'string', 'max:40'],
        ]);

        $professional = Professional::with(['profile', 'professionalServices.service'])
            ->find($data['professional_id']);
        $eligibility = app(\App\Support\Experts\ExpertEligibility::class);
        if (! $professional || ! $eligibility->isPubliclyVisible($professional)) {
            $this->fail(404, 'This expert is not taking bookings right now.');
        }

        $bookingBlock = $eligibility->bookingBlockReason($professional);
        if ($bookingBlock !== null) {
            $this->fail(422, $bookingBlock);
        }

        $rate = $this->catalog->rates($professional->id)->firstWhere('id', (int) $data['rate_id']);
        if (! $rate instanceof Rate) {
            $this->fail(422, 'This plan is no longer available. Please choose another plan.');
        }

        return [$professional, $rate, $this->catalog->validatePicks($professional->id, $rate, $data['slots'])];
    }

    private function summary(Professional $professional, Rate $rate, array $picks): array
    {
        $service = app(ExpertConsultationAccess::class)->canonicalProfessionalService($professional);
        $amounts = $this->catalog->amounts($rate);

        return [
            'professional' => [
                'id' => $professional->id,
                'name' => $professional->name,
                'specialization' => app(\App\Services\CategoryCatalog::class)->legacyCompatibleSpecializationLabel($professional),
            ],
            'service_name' => $service?->service?->name ?: ($service?->service_name ?: null),
            'rate_id' => $rate->id,
            'plan_type' => $this->catalog->planType($rate),
            'plan_label' => ucfirst((string) $rate->session_type),
            'num_sessions' => (int) $rate->num_sessions,
            'checkout_slots' => app(\App\Services\Booking\SessionPlanPurchaseService::class)->isPayOnceCheckout($rate, count($picks)) ? 1 : (int) $rate->num_sessions,
            'pay_once' => app(\App\Services\Booking\SessionPlanPurchaseService::class)->isPayOnceCheckout($rate, count($picks)),
            'validity_label' => \App\Support\Catalogue\YuktiOneSessionPlans::validityLabel($rate->session_type),
            'remaining_sessions_after_checkout' => app(\App\Services\Booking\SessionPlanPurchaseService::class)->isPayOnceCheckout($rate, count($picks))
                ? max(0, (int) $rate->num_sessions - 1)
                : 0,
            'session_mode' => 'online',
            'bookings' => array_map(fn ($pick) => [
                'date' => $pick['date'],
                'time_slot' => BookingTimedate::normalizeTimeSlot($pick['time_slot']),
            ], $picks),
            'amounts' => $amounts,
            'currency' => 'INR',
            'free_hand' => \App\Support\Catalogue\YuktiOneSessionPlans::isFreeHandRate($rate),
            'payable' => \App\Support\Catalogue\YuktiOneSessionPlans::isFreeHandRate($rate) || $amounts['total'] >= 1,
        ] + \App\Support\Catalogue\YuktiOneSessionPlans::present($rate);
    }

    private function confirmed(Booking $booking): JsonResponse
    {
        $booking->loadMissing('timedates');
        $serviceId = ProfessionalService::where('professional_id', $booking->professional_id)->value('service_id');
        $hasQuestions = $serviceId ? ServiceMCQ::where('service_id', $serviceId)->whereIn('question_type', ['mcq', 'text'])->exists() : false;

        return response()->json([
            'status' => 'success',
            'message' => 'Payment successful and booking confirmed.',
            'booking' => [
                'id' => $booking->id,
                'professional' => ['id' => $booking->professional_id, 'name' => Professional::whereKey($booking->professional_id)->value('name')],
                'service_name' => $booking->service_name,
                'plan_type' => $booking->plan_type,
                'sessions' => $booking->timedates->map(fn ($slot) => [
                    'date' => substr((string) $slot->date, 0, 10),
                    'time_slot' => BookingTimedate::normalizeTimeSlot($slot->time_slot),
                ])->values()->all(),
                'amounts' => [
                    'base_amount' => (float) $booking->base_amount,
                    'cgst' => (float) $booking->cgst_amount,
                    'sgst' => (float) $booking->sgst_amount,
                    'igst' => (float) $booking->igst_amount,
                    'total' => (float) $booking->amount,
                ],
                'payment_id' => $booking->payment_id,
                'has_questions' => $hasQuestions,
                'plan_purchase' => ($purchase = $booking->session_plan_purchase_id
                    ? \App\Models\SessionPlanPurchase::query()->with('professional:id,name')->find($booking->session_plan_purchase_id)
                    : null)
                    ? app(\App\Services\Booking\SessionPlanPurchaseService::class)->present($purchase)
                    : null,
            ],
        ]);
    }

    private function sendEmails(Booking $booking, Professional $professional): void
    {
        app(\App\Services\Booking\BookingConfirmationMailer::class)->send($booking->fresh(['timedates', 'professional']) ?? $booking);
    }

    private function phoneOf(User $user): ?string
    {
        $phone = preg_replace('/\D/', '', (string) ($user->phone ?? ''));

        return strlen($phone) >= 10 ? substr($phone, -10) : null;
    }

    private function orderKey(string $orderId): string
    {
        return 'v1-booking-order:'.$orderId;
    }
}
