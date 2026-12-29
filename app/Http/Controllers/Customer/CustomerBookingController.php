<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Rate;
use Razorpay\Api\Api;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\McqAnswer;
use App\Models\BookingTimedate;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Mail\BookingSummaryMail;
use App\Mail\PaymentFailureMail;
use App\Models\PaymentFailureLog;
use App\Models\ProfessionalService;
use App\Notifications\PaymentFailureNotification;
use App\Services\Mobile\ExpertBookingCatalog;
use App\Services\Payments\ConsultationCheckoutIntents;
use App\Services\Payments\MockConsultationGateway;
use App\Services\Payments\MockConsultationQuestionnaire;
use App\Models\ConsultationCheckoutIntent;
use App\Models\User;
use App\Support\SavedConsultationDraft;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerBookingController extends Controller
{
    public function __construct(private readonly ConsultationPaymentGateway $payments)
    {
        $this->middleware('auth:user');
    }

    public function initiatePayment(Request $request)
    {
        $checkoutIntent = null;
        $checkoutIntents = app(ConsultationCheckoutIntents::class);
        $mock = app(MockConsultationGateway::class);
        $driver = config('services.consultation_gateway.driver');

        if (! in_array($driver, [PaymentGatewaySupport::DRIVER_CASHFREE, PaymentGatewaySupport::DRIVER_RAZORPAY, MockConsultationGateway::NAME], true)
            || ($mock->selected() && ! $mock->available())) {
            return response()->json(['status' => 'error', 'message' => 'Payment gateway unavailable.'], 503);
        }

        try {
            // Check if user is authenticated
            if (!Auth::guard('user')->check()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Authentication failed. Please login to continue.',
                    'redirect' => route('user.login')
                ], 401);
            }

            $request->validate([
                'phone' => 'required|string|min:10|max:10',
            ]);

            $bookingData = session('booking_data');
            if (!$bookingData) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No booking data found. Please start the booking process again.'
                ], 400);
            }

            $user = Auth::guard('user')->user();
            if (!$user) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'User authentication failed. Please login again.',
                    'redirect' => route('user.login')
                ], 401);
            }

            $catalog = app(ExpertBookingCatalog::class);
            $professionalId = (int) ($bookingData['professional_id'] ?? 0);
            $professionalForOrder = \App\Models\Professional::with(['professionalServices.service'])->find($professionalId);
            if (! $professionalForOrder) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This expert is no longer available. Please choose another expert.',
                ], 422);
            }
            $orderBlock = app(\App\Support\Experts\ExpertEligibility::class)->bookingBlockReason($professionalForOrder);
            if ($orderBlock !== null) {
                return response()->json([
                    'status' => 'error',
                    'message' => $orderBlock,
                ], 422);
            }
            $rates = $catalog->rates($professionalId);
            $rate = null;
            if (! empty($bookingData['rate_id'])) {
                $rate = $rates->firstWhere('id', (int) $bookingData['rate_id']);
            } else {
                $requestedPlan = strtolower(str_replace(' ', '_', (string) ($bookingData['plan_type'] ?? '')));
                $rate = $rates->first(fn ($candidate) => $catalog->planType($candidate) === $requestedPlan);
            }
            if (! $rate instanceof Rate) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Selected consultation plan is no longer available. Please start the booking again.',
                ], 422);
            }

            if (! is_numeric($rate->final_rate)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The selected consultation price is unavailable. Please start the booking again.',
                ], 422);
            }

            // Recalculate payable amount on the server from the published rate.
            $amounts = $catalog->amounts($rate);
            $baseAmount = $amounts['base_amount'];
            $cgst = $amounts['cgst'];
            $sgst = $amounts['sgst'];
            $igst = $amounts['igst'];
            $totalWithGst = $amounts['total'];

            if ($totalWithGst < 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => "This plan can't be booked online yet. Please choose another plan.",
                ], 422);
            }

            $bookingData['rate_id'] = $rate->id;
            $bookingData['plan_type'] = $catalog->planType($rate);
            $bookingData['total_amount'] = $baseAmount;
            try {
                $bookingData['bookings'] = $catalog->validatePicks($professionalId, $rate, $bookingData['bookings'] ?? []);
            } catch (\Illuminate\Validation\ValidationException $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Please choose another available time.',
                ], 422);
            }
            session(['booking_data' => $bookingData]);

            // Store GST details in session for later use
            session(['booking_gst_details' => [
                'base_amount' => $baseAmount,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'igst' => $igst,
                'total_with_gst' => $totalWithGst
            ]]);

            $amount = (int) round($totalWithGst * 100); // Convert to paise for Razorpay

            if ($mock->selected()) {
                $bookingData['bookings'] = $catalog->validatePicks($professionalId, $rate, $bookingData['bookings'] ?? []);
                $details = $this->validatedMockBookingDetails($request, $bookingData);
                session()->put('booking_data.mock_details', $details + ['quoted_total' => $totalWithGst]);
                if ((SavedConsultationDraft::get((int) $user->id)['draft_id'] ?? null) === $bookingData['draft_id']) {
                    SavedConsultationDraft::remember((int) $user->id, session('booking_data'));
                }
                unset($bookingData['mock_details']);
                $quote = [
                    'booking_data' => $bookingData,
                    'professional_name' => $professionalForOrder->name,
                    'service_name' => $details['service_name'],
                    'service_id' => $details['service_id'],
                    'questionnaire' => $details['answers'],
                    'gst_details' => $amounts + ['total_with_gst' => $totalWithGst],
                    'phone' => $details['phone'],
                ];
                // Repeated Pay and book for an unchanged selection reopens the same unpaid checkout.
                $intent = DB::transaction(function () use ($user, $amount, $quote, $checkoutIntents) {
                    User::query()->whereKey($user->id)->lockForUpdate()->first();
                    $existing = ConsultationCheckoutIntent::query()
                        ->where('user_id', $user->id)
                        ->where('status', 'open')
                        ->whereNotNull('mock_order_reference')
                        ->where('quote_snapshot->booking_data->draft_id', $quote['booking_data']['draft_id'])
                        ->where('created_at', '>=', now()->subMinutes(PaymentGatewaySupport::ORDER_TTL_MINUTES))
                        ->latest('id')
                        ->get()
                        ->first(fn ($open) => (int) $open->expected_amount_paise === $amount && $open->quote_snapshot == $quote);

                    return $existing ?? $checkoutIntents->beginMock((int) $user->id, $amount, $quote);
                }, 3);

                return response()->json([
                    'status' => 'success',
                    'gateway' => MockConsultationGateway::NAME,
                    'checkout_url' => route('user.booking.mock.show', $intent->public_id),
                ]);
            }
            
            if ($driver === PaymentGatewaySupport::DRIVER_RAZORPAY) {
                return $this->initiateLegacyRazorpayPayment(
                    $checkoutIntents,
                    $user,
                    $amount,
                    $professionalId,
                    $rate,
                    $bookingData,
                    $amounts,
                    $request->phone
                );
            }

            if (! $this->payments->configured()) {
                Log::error('Cashfree configuration missing', ['user_id' => $user->id]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'Payment gateway configuration error. Please contact support.',
                ], 500);
            }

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
                    'redirect' => route('user.booking.payment-review', $capturedReview->merchant_order_id),
                ], 409);
            }

            $reusable = $this->reusableCashfreeCheckout((int) $user->id, $amount, $bookingData);
            if ($reusable) {
                session([
                    'checkout_merchant_order_id' => $reusable['order_id'],
                    'customer_phone' => $request->phone,
                ]);
                $this->payments->rememberOrder($reusable['order_id'], [
                    'source' => 'web_consultation',
                    'user_id' => $user->id,
                    'professional_id' => $professionalId,
                    'rate_id' => $rate->id,
                    'plan_type' => $bookingData['plan_type'],
                    'bookings' => $bookingData['bookings'],
                    'booking_data' => $bookingData,
                    'gst_details' => [
                        'base_amount' => $amounts['base_amount'],
                        'cgst' => $amounts['cgst'],
                        'sgst' => $amounts['sgst'],
                        'igst' => $amounts['igst'],
                        'total_with_gst' => $amounts['total'],
                    ],
                    'amounts' => $amounts,
                    'paise' => $amount,
                    'phone' => $request->phone,
                ]);

                return response()->json([
                    'status' => 'success',
                    'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
                    'cashfree_mode' => $this->payments->cashfreeCheckoutMode(),
                    'payment_session_id' => $reusable['payment_session_id'],
                    'order_id' => $reusable['order_id'],
                    'amount' => $amount,
                    'reused' => true,
                    'checkout_state' => $reusable['checkout_state'],
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $request->phone,
                ]);
            }

            $checkoutIntent = $checkoutIntents->begin((int) $user->id, $amount, [
                'professional_id' => $professionalId,
                'rate_id' => (int) $rate->id,
                'plan_type' => $bookingData['plan_type'],
                'booking_data' => $bookingData,
                'gst_details' => [
                    'base_amount' => $amounts['base_amount'],
                    'cgst' => $amounts['cgst'],
                    'sgst' => $amounts['sgst'],
                    'igst' => $amounts['igst'],
                    'total_with_gst' => $amounts['total'],
                ],
                'phone' => $request->phone,
                'benefits_applied' => false,
            ]);

            $merchantOrderId = PaymentGatewaySupport::merchantOrderIdForIntent((string) $checkoutIntent->public_id);
            $returnUrl = route('user.booking.cashfree.return', ['order_id' => $merchantOrderId]);
            $notifyUrl = url('/webhooks/cashfree');

            $order = $this->payments->cashfree()->createOrder(
                $merchantOrderId,
                $amount,
                [
                    'customer_id' => 'user_'.$user->id,
                    'customer_name' => (string) $user->name,
                    'customer_email' => (string) $user->email,
                    'customer_phone' => $request->phone,
                ],
                [
                    'return_url' => $returnUrl,
                    'notify_url' => $notifyUrl,
                ],
                [
                    'source' => 'web_consultation',
                    'user_id' => (string) $user->id,
                    'consultation_checkout_intent' => (string) $checkoutIntent->public_id,
                ],
                'checkout-intent-'.$checkoutIntent->public_id,
            );

            $paymentSessionId = (string) ($order['payment_session_id'] ?? '');
            if ($paymentSessionId === '') {
                $checkoutIntents->markCreationFailed($checkoutIntent);

                return response()->json([
                    'status' => 'error',
                    'message' => 'The payment gateway could not create this order. Please try again.',
                ], 503);
            }

            $checkoutIntents->attachCashfreeOrder(
                $checkoutIntent,
                $merchantOrderId,
                (string) ($order['cf_order_id'] ?? ''),
                $paymentSessionId,
                isset($order['order_expiry_time']) ? Carbon::parse($order['order_expiry_time']) : null,
            );

            session([
                'checkout_merchant_order_id' => $merchantOrderId,
                'customer_phone' => $request->phone,
            ]);

            $this->payments->rememberOrder($merchantOrderId, [
                'source' => 'web_consultation',
                'user_id' => $user->id,
                'professional_id' => $professionalId,
                'rate_id' => $rate->id,
                'plan_type' => $bookingData['plan_type'],
                'bookings' => $bookingData['bookings'],
                'booking_data' => $bookingData,
                'gst_details' => [
                    'base_amount' => $amounts['base_amount'],
                    'cgst' => $amounts['cgst'],
                    'sgst' => $amounts['sgst'],
                    'igst' => $amounts['igst'],
                    'total_with_gst' => $amounts['total'],
                ],
                'amounts' => $amounts,
                'paise' => $amount,
                'phone' => $request->phone,
            ]);

            return response()->json([
                'status' => 'success',
                'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
                'cashfree_mode' => $this->payments->cashfreeCheckoutMode(),
                'payment_session_id' => $paymentSessionId,
                'order_id' => $merchantOrderId,
                'amount' => $amount,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $request->phone,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => collect($e->errors())->flatten()->first() ?? 'Check your booking details.',
            ], 422);
        } catch (\Razorpay\Api\Errors\BadRequestError $e) {
            if ($checkoutIntent) {
                $checkoutIntents->markCreationFailed($checkoutIntent);
            }

            $authenticationFailed = (int) $e->getCode() === 401
                || str_contains(strtolower($e->getMessage()), 'authentication failed');

            Log::error('Razorpay order creation rejected', [
                'user_id' => Auth::guard('user')->id(),
                'authentication_failed' => $authenticationFailed,
                'gateway_status' => (int) $e->getCode(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => $authenticationFailed
                    ? 'Payment gateway credentials were rejected. Please contact support.'
                    : 'The payment gateway could not create this order. Please try again.',
            ], 503);
        } catch (\Exception $e) {
            if ($checkoutIntent) {
                $checkoutIntents->markCreationFailed($checkoutIntent);
            }

            Log::error('Payment initiation failed: ' . $e->getMessage(), [
                'user_id' => Auth::guard('user')->id(),
                'stack_trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Payment initiation failed. Please try again or contact support.'
            ], 500);
        }
    }

    public function saveMockBookingDraft(Request $request)
    {
        app(MockConsultationGateway::class)->requireAvailable();
        $details = $this->validatedMockBookingDetails($request, session('booking_data') ?? []);
        session()->put('booking_data.mock_details', $details + ['quoted_total' => session('booking_gst_details.total_with_gst')]);
        SavedConsultationDraft::remember((int) Auth::guard('user')->id(), session('booking_data'));

        return redirect()->route('user.my-bookings')
            ->with('success', 'Booking saved. Your appointment is confirmed only after payment.');
    }

    private function validatedMockBookingDetails(Request $request, array $draft): array
    {
        $data = $request->validate([
            'draft_id' => ['required', 'uuid'],
            'phone' => ['required', 'digits:10'],
            'answers' => ['sometimes', 'array'],
            'answers.*' => ['nullable', 'string', 'max:255'],
            'other' => ['sometimes', 'array'],
            'other.*' => ['nullable', 'string', 'max:255'],
        ]);
        if (($draft['draft_id'] ?? null) !== $data['draft_id']
            || ($draft['draft_owner_id'] ?? null) !== (int) Auth::guard('user')->id()) {
            throw ValidationException::withMessages(['draft_id' => 'This booking selection has changed. Reopen the current booking and try again.']);
        }

        $professional = \App\Models\Professional::find($draft['professional_id']);
        $access = app(\App\Support\Experts\ExpertConsultationAccess::class);
        $service = $professional ? $access->resolvedConsultationService($professional) : null;
        if (! $service || app(\App\Support\Experts\ExpertEligibility::class)->bookingBlockReason($professional) !== null) {
            throw ValidationException::withMessages(['draft_id' => 'This consultation is no longer available.']);
        }

        $questionnaire = app(MockConsultationQuestionnaire::class);

        return [
            'phone' => $data['phone'],
            'service_id' => $service->id,
            'service_name' => $service->name,
            'answers' => $questionnaire->validateAnswers($questionnaire->questions($service->id), $data['answers'] ?? [], $data['other'] ?? []),
        ];
    }

    public function showMockPayment(string $intent)
    {
        $checkout = app(ConsultationCheckoutIntents::class)->ownedMock($intent, (int) Auth::guard('user')->id());
        if ($checkout->status === 'open' && $checkout->created_at->lt(now()->subMinutes(PaymentGatewaySupport::ORDER_TTL_MINUTES))) {
            DB::transaction(function () use ($checkout): void {
                $locked = ConsultationCheckoutIntent::query()->lockForUpdate()->findOrFail($checkout->id);
                if ($locked->status === 'open') {
                    $locked->status = 'expired';
                    $locked->save();
                }
            });
            $checkout->refresh();
        }
        $booking = $checkout->status === 'confirmed'
            ? Booking::where('consultation_checkout_intent_id', $checkout->id)->where('is_mock_payment', true)->first()
            : null;
        $slotProblem = null;
        if ($checkout->status === 'open') {
            $bookingData = $checkout->quote_snapshot['booking_data'] ?? [];
            $catalog = app(ExpertBookingCatalog::class);
            $rate = $catalog->rates((int) ($bookingData['professional_id'] ?? 0))->firstWhere('id', (int) ($bookingData['rate_id'] ?? 0));
            try {
                if ($rate) {
                    $catalog->validatePicks((int) $bookingData['professional_id'], $rate, $bookingData['bookings'] ?? []);
                }
            } catch (ValidationException $e) {
                $slotProblem = collect($e->errors())->flatten()->first();
            }
        }

        return response()->view('customer.booking.mock-checkout', compact('checkout', 'booking', 'slotProblem'))
            ->header('Cache-Control', 'no-store');
    }

    public function resolveMockPayment(Request $request, string $intent, string $action)
    {
        $intents = app(ConsultationCheckoutIntents::class);
        $user = Auth::guard('user')->user();

        try {
            $completedDraft = DB::transaction(function () use ($request, $intent, $action, $intents, $user): ?string {
                $checkout = $intents->ownedMock($intent, (int) $user->id, true);
                if ($checkout->status !== 'open') {
                    return $checkout->status === 'confirmed' ? ($checkout->quote_snapshot['booking_data']['draft_id'] ?? null) : null;
                }

                if ($action !== 'success') {
                    $checkout->status = $action === 'fail' ? 'failed' : 'cancelled';
                    $checkout->save();
                    return null;
                }

                if ($checkout->created_at->lt(now()->subMinutes(PaymentGatewaySupport::ORDER_TTL_MINUTES))) {
                    $checkout->status = 'expired';
                    $checkout->save();
                    return null;
                }

                $quote = $checkout->quote_snapshot;
                $bookingData = $quote['booking_data'];
                $professional = \App\Models\Professional::query()->lockForUpdate()->findOrFail($bookingData['professional_id']);
                $catalog = app(ExpertBookingCatalog::class);
                $rate = $catalog->rates($professional->id)->firstWhere('id', (int) $bookingData['rate_id']);
                $gst = $quote['gst_details'];
                if (! $rate || $checkout->currency !== 'INR' || $checkout->expected_amount_paise < 100
                    || (int) round($gst['total_with_gst'] * 100) !== $checkout->expected_amount_paise
                    || $catalog->amounts($rate) + ['total_with_gst' => $gst['total_with_gst']] != $gst) {
                    throw ValidationException::withMessages(['checkout' => 'The consultation price changed. Start a new checkout.']);
                }

                $bookingData['bookings'] = $catalog->validatePicks($professional->id, $rate, $bookingData['bookings']);
                $checkout->mock_payment_reference = 'mock_pay_'.Str::uuid();
                $result = $this->completeVerifiedWebBooking($request, $user, $bookingData, $gst, $quote['phone'], null, $checkout);
                if ($result->getStatusCode() !== 200) {
                    throw ValidationException::withMessages(['checkout' => $result->getData()->message]);
                }
                if (isset($quote['service_id'])) {
                    $booking = Booking::findOrFail($result->getData()->booking_id);
                    app(MockConsultationQuestionnaire::class)->attach($booking, $quote['service_id'], $quote['questionnaire'] ?? []);
                }
                $checkout->status = 'confirmed';
                $checkout->booking_confirmed_at = now();
                $checkout->save();

                return $bookingData['draft_id'] ?? null;
            }, 3);
            if ($completedDraft && session('booking_data.draft_id') === $completedDraft) {
                session()->forget(['booking_data', 'booking_gst_details']);
            }
            SavedConsultationDraft::forget((int) $user->id, $completedDraft);
        } catch (ValidationException $e) {
            return redirect()->route('user.booking.mock.show', $intent)->withErrors([
                'checkout' => collect($e->errors())->flatten()->first(),
            ]);
        }

        return redirect()->route('user.booking.mock.show', $intent);
    }

    /**
     * Opens a fresh checkout for a definitively failed one after re-checking the expert,
     * plan price and slots. The failed checkout is never reopened and nothing is charged here.
     */
    public function retryMockPayment(string $intent)
    {
        $intents = app(ConsultationCheckoutIntents::class);
        $userId = (int) Auth::guard('user')->id();
        $failedPaise = null;

        try {
            $next = DB::transaction(function () use ($intent, $intents, $userId, &$failedPaise): ConsultationCheckoutIntent {
                $failed = $intents->ownedMock($intent, $userId, true);
                if ($failed->status !== 'failed') {
                    return $failed;
                }
                $failedPaise = (int) $failed->expected_amount_paise;
                if ($completed = $intents->confirmedReplacement($failed)) {
                    return $completed;
                }

                $earlierRetry = ConsultationCheckoutIntent::query()
                    ->where('user_id', $userId)
                    ->where('quote_snapshot->retry_of', $failed->public_id)
                    ->latest('id')
                    ->first();
                if ($earlierRetry && ($earlierRetry->status === 'confirmed' || ($earlierRetry->status === 'open'
                    && $earlierRetry->created_at->gte(now()->subMinutes(PaymentGatewaySupport::ORDER_TTL_MINUTES))))) {
                    return $earlierRetry;
                }

                $quote = $failed->quote_snapshot;
                $bookingData = $quote['booking_data'];
                $professional = \App\Models\Professional::find($bookingData['professional_id'] ?? null);
                $service = $professional ? app(\App\Support\Experts\ExpertConsultationAccess::class)->resolvedConsultationService($professional) : null;
                if (! $service || (int) $service->id !== (int) ($quote['service_id'] ?? 0)
                    || app(\App\Support\Experts\ExpertEligibility::class)->bookingBlockReason($professional) !== null) {
                    throw ValidationException::withMessages(['checkout' => 'This consultation is no longer available. Return to booking to choose another option.']);
                }

                $catalog = app(ExpertBookingCatalog::class);
                $rate = $catalog->rates($professional->id)->firstWhere('id', (int) ($bookingData['rate_id'] ?? 0));
                $amounts = $rate && is_numeric($rate->final_rate) ? $catalog->amounts($rate) : null;
                if (! $amounts || $amounts['total'] < 1) {
                    throw ValidationException::withMessages(['checkout' => 'The selected consultation plan is no longer available. Return to booking to choose another plan.']);
                }

                $bookingData['bookings'] = $catalog->validatePicks($professional->id, $rate, $bookingData['bookings'] ?? []);
                $bookingData['plan_type'] = $catalog->planType($rate);
                $bookingData['total_amount'] = $amounts['base_amount'];

                return $intents->beginMock($userId, (int) round($amounts['total'] * 100), [
                    'booking_data' => $bookingData,
                    'professional_name' => $professional->name,
                    'service_name' => $service->name,
                    'service_id' => $service->id,
                    'questionnaire' => $quote['questionnaire'] ?? [],
                    'gst_details' => $amounts + ['total_with_gst' => $amounts['total']],
                    'phone' => $quote['phone'],
                    'retry_of' => $failed->public_id,
                ]);
            }, 3);
        } catch (ValidationException $e) {
            return redirect()->route('user.booking.mock.show', $intent)->withErrors([
                'checkout' => collect($e->errors())->flatten()->first(),
            ]);
        }

        $redirect = redirect()->route('user.booking.mock.show', $next->public_id);
        if ($next->status === 'open' && $failedPaise !== null && (int) $next->expected_amount_paise !== $failedPaise) {
            $redirect->with('checkout_notice', 'The consultation price has changed since your last attempt. Please review the updated amount before paying.');
        }

        return $redirect;
    }

    public function cashfreeCheckoutStatus(Request $request)
    {
        $request->validate(['cashfree_order_id' => 'required|string|max:64']);
        $user = Auth::guard('user')->user();
        $orderRef = (string) $request->cashfree_order_id;
        $intent = app(ConsultationCheckoutIntents::class)->intentByOrderReference($orderRef);

        if (! $user || ! $intent || (int) $intent->user_id !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'This checkout could not be verified for your account.',
            ], 403);
        }

        $existingPaid = $this->findExistingPaidConsultationBooking($user, $orderRef, (string) ($intent->gateway_payment_id ?? ''));
        if ($existingPaid || $intent->status === 'confirmed') {
            $sessionBooking = session('booking_data');
            $intentQuote = is_array($intent->quote_snapshot['booking_data'] ?? null) ? $intent->quote_snapshot['booking_data'] : [];
            if (is_array($sessionBooking) && $intentQuote !== []
                && ! app(\App\Services\Mobile\ExpertBookingCatalog::class)->selectionMatches($intentQuote, $sessionBooking)) {
                return response()->json([
                    'status' => 'ok',
                    'payment_state' => 'stale',
                    'order_id' => $orderRef,
                    'message' => 'This payment belongs to a previous booking.',
                ]);
            }

            return response()->json([
                'status' => 'success',
                'payment_state' => 'paid',
                'order_id' => $orderRef,
                'booking_id' => $existingPaid?->id,
                'message' => 'Payment already confirmed',
            ]);
        }

        $snapshot = $this->cashfreeCheckoutSnapshot($orderRef, (int) $intent->expected_amount_paise);

        return response()->json([
            'status' => $snapshot['payment_state'] === 'paid' ? 'success' : 'ok',
            'payment_state' => $snapshot['payment_state'],
            'order_id' => $orderRef,
            'order_status' => $snapshot['order_status'],
            'message' => $snapshot['message'],
        ]);
    }

    public function cashfreeReturn(Request $request)
    {
        $merchantOrderId = (string) $request->query('order_id', '');
        if ($merchantOrderId === '') {
            return redirect()->route('user.booking')->with('error', 'Payment return reference missing. Check My Bookings or contact support.');
        }

        return view('customer.booking.cashfree-return', [
            'merchantOrderId' => $merchantOrderId,
            'verifyUrl' => route('user.booking.verify-payment'),
            'csrfToken' => csrf_token(),
        ]);
    }

    public function verifyPayment(Request $request)
    {
        try {
            Log::info('BOOKING: Payment verification started', [
                'order_id' => $request->cashfree_order_id ?? $request->razorpay_order_id,
                'user_id' => Auth::guard('user')->id(),
            ]);

            // Check if user is authenticated
            if (!Auth::guard('user')->check()) {
                Log::error('BOOKING: User not authenticated during payment verify');
                return response()->json([
                    'status' => 'error',
                    'message' => 'Authentication failed. Please login to continue.',
                    'redirect' => route('user.login')
                ], 401);
            }

            $user = Auth::guard('user')->user();
            if (!$user) {
                Log::error('BOOKING: User object is null during payment verify');
                return response()->json([
                    'status' => 'error',
                    'message' => 'User authentication failed. Please login again.',
                    'redirect' => route('user.login')
                ], 401);
            }

            $isCashfree = $request->filled('cashfree_order_id');
            if ($isCashfree) {
                $request->validate(['cashfree_order_id' => 'required|string|max:64']);
            } else {
                $request->validate([
                    'razorpay_order_id' => 'required|string|max:64',
                    'razorpay_payment_id' => 'required|string|max:64',
                    'razorpay_signature' => 'required|string|max:256',
                ]);
            }

            $orderRef = $isCashfree
                ? (string) $request->cashfree_order_id
                : (string) $request->razorpay_order_id;

            $checkoutIntents = app(ConsultationCheckoutIntents::class);
            $checkoutIntentForOrder = $checkoutIntents->intentByOrderReference($orderRef);
            $sessionBooking = session('booking_data');
            $intentQuote = is_array($checkoutIntentForOrder?->quote_snapshot['booking_data'] ?? null)
                ? $checkoutIntentForOrder->quote_snapshot['booking_data']
                : [];
            if (is_array($sessionBooking) && $intentQuote !== []
                && ! app(\App\Services\Mobile\ExpertBookingCatalog::class)->selectionMatches($intentQuote, $sessionBooking)
                && ($checkoutIntentForOrder?->status === 'confirmed' || $this->findExistingPaidConsultationBooking($user, $orderRef, (string) ($checkoutIntentForOrder->gateway_payment_id ?? '')))) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This payment belongs to a different booking. Start a fresh checkout for the new date and time.',
                ], 409);
            }

            $sessionOrderId = session('checkout_merchant_order_id') ?? session('razorpay_order_id');
            if ($sessionOrderId && $sessionOrderId !== $orderRef) {
                $recoverableReturn = $checkoutIntentForOrder
                    && (int) $checkoutIntentForOrder->user_id === (int) $user->id
                    && (
                        in_array($checkoutIntentForOrder->status, ['confirmed', 'captured_unconfirmed'], true)
                        || is_array($checkoutIntentForOrder->quote_snapshot)
                    );
                if (! $recoverableReturn) {
                    $this->payments->logRejected('web consultation order mismatch', [
                        'user_id' => $user->id,
                        'session_order' => $sessionOrderId,
                        'request_order' => $orderRef,
                    ]);

                    return response()->json([
                        'status' => 'error',
                        'message' => 'Payment order mismatch. Please restart checkout.',
                    ], 422);
                }
            }

            if (! $isCashfree) {
                $this->payments->verifyRazorpayCheckoutSignature([
                    'razorpay_order_id' => (string) $request->razorpay_order_id,
                    'razorpay_payment_id' => (string) $request->razorpay_payment_id,
                    'razorpay_signature' => (string) $request->razorpay_signature,
                ]);
            }

            $intent = $this->payments->recallOrder($orderRef);
            if (is_array($intent) && (int) ($intent['user_id'] ?? 0) !== (int) $user->id) {
                $this->payments->logRejected('web consultation ownership mismatch', [
                    'user_id' => $user->id,
                    'order' => $orderRef,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'This payment does not belong to your account.',
                ], 403);
            }

            $checkoutIntent = $checkoutIntentForOrder;
            if ($checkoutIntent && (int) $checkoutIntent->user_id !== (int) $user->id) {
                $checkoutIntent = null;
            }
            if ($isCashfree && $checkoutIntent && $checkoutIntent->status === 'confirmed') {
                $existingPaid = $this->findExistingPaidConsultationBooking(
                    $user,
                    $orderRef,
                    (string) ($checkoutIntent->gateway_payment_id ?? '')
                );
                if ($existingPaid) {
                    return $this->idempotentVerifySuccessResponse(
                        $existingPaid,
                        $orderRef,
                        (string) ($checkoutIntent->gateway_payment_id ?? $existingPaid->payment_id)
                    );
                }
            }
            if (! $checkoutIntent && ! is_array($intent)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This checkout could not be verified for your account. Please contact support if payment was captured.',
                    'reconciliation' => 'checkout_intent_missing',
                ], 409);
            }
            $durableQuote = $checkoutIntent?->quote_snapshot ?? [];
            $bookingData = $durableQuote['booking_data'] ?? session('booking_data');
            $gstDetails = $durableQuote['gst_details'] ?? session('booking_gst_details');
            $phone = $durableQuote['phone'] ?? session('customer_phone');

            if (!$bookingData) {
                Log::error('BOOKING: No booking data in session');
                throw new \Exception('No booking data found in session');
            }

            $expectedPaise = (int) ($checkoutIntent?->expected_amount_paise
                ?? $intent['paise']
                ?? (int) round(((float) ($gstDetails['total'] ?? $gstDetails['total_with_gst'] ?? 0)) * 100));
            if ($expectedPaise < 1) {
                throw new \RuntimeException('Payment intent amount is invalid.');
            }

            if ($isCashfree) {
                $result = app(\App\Services\Payments\CashfreePaymentReconciler::class)->reconcile($orderRef, [
                    'user_id' => (int) $user->id,
                ]);
                if (($result['status'] ?? '') === 'unpaid') {
                    return $this->cashfreeUnpaidVerifyResponse($orderRef, (string) ($result['message'] ?? 'Payment is not confirmed yet.'));
                }
                if (($result['status'] ?? '') === 'busy') {
                    return response()->json([
                        'status' => 'error',
                        'message' => $result['message'] ?? 'This payment is already being confirmed. Please wait a moment.',
                    ], 409);
                }
                if (($result['status'] ?? '') === 'recovery_required') {
                    $state = \App\Services\Payments\CashfreePaymentStatus::present('recovery_required');

                    return response()->json([
                        'status' => 'review',
                        'payment_state' => 'review',
                        'payment_label' => $state['label'],
                        'can_pay' => false,
                        'message' => $state['message'],
                        'payment_id' => $result['payment_id'] ?? null,
                        'reconciliation' => $result['reason'] ?? 'recovery_required',
                        'redirect' => route('user.booking.payment-review', $orderRef),
                        'redirect_url' => route('user.booking.payment-review', $orderRef),
                    ]);
                }
                if (($result['status'] ?? '') !== 'finalized' || empty($result['record_id'])) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $result['message'] ?? 'This checkout could not be verified for your account.',
                    ], 409);
                }

                $booking = Booking::query()->whereKey($result['record_id'])->where('user_id', $user->id)->first();
                if (! $booking) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'This payment does not belong to your account.',
                    ], 403);
                }

                $this->storeBookingSuccessSessionFromBooking($booking);
                session()->forget(['booking_data', 'booking_gst_details', 'razorpay_order_id', 'checkout_merchant_order_id', 'customer_phone']);

                return response()->json([
                    'status' => 'success',
                    'message' => ! empty($result['already_confirmed'])
                        ? 'Payment already confirmed'
                        : 'Payment successful and booking confirmed',
                    'redirect_url' => route('user.booking.success'),
                    'redirect' => route('user.booking.success'),
                    'professional_id' => $booking->professional_id,
                    'booking_id' => $booking->id,
                ]);
            } else {
                $this->payments->assertRazorpayCapturedOrderPayment(
                    (string) $request->razorpay_payment_id,
                    $orderRef,
                    $expectedPaise
                );
                $verifiedPaymentId = (string) $request->razorpay_payment_id;
            }

            $checkoutIntents->markCaptured($orderRef, $verifiedPaymentId, $expectedPaise);
            $request->attributes->set('verified_payment_id', $verifiedPaymentId);
            $request->attributes->set('verified_order_ref', $orderRef);

            $lock = Cache::lock('web-booking-verify:'.$orderRef, 30);
            if (! $lock->get()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This payment is already being confirmed. Please wait a moment.',
                ], 409);
            }

            try {
                return $this->completeVerifiedWebBooking($request, $user, $bookingData, $gstDetails, $phone, $intent);
            } finally {
                $lock->release();
            }
        } catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {
            $this->payments->logRejected('web consultation invalid signature', [
                'user_id' => Auth::guard('user')->id(),
                'order' => $request->razorpay_order_id,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Payment verification failed. If money was deducted, please contact support with your payment ID.',
            ], 422);
        } catch (\Exception $e) {
            Log::error('BOOKING: Payment verification failed', [
                'user_id' => Auth::guard('user')->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Payment verification failed. Please try again or contact support.',
            ], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $bookingData
     * @return array{order_id: string, payment_session_id: string, checkout_state: string}|null
     */
    private function reusableCashfreeCheckout(int $userId, int $amountPaise, array $bookingData): ?array
    {
        $intent = ConsultationCheckoutIntent::query()
            ->where('user_id', $userId)
            ->where('payment_gateway', PaymentGatewaySupport::DRIVER_CASHFREE)
            ->where('status', 'open')
            ->where('expected_amount_paise', $amountPaise)
            ->whereNotNull('gateway_merchant_order_id')
            ->whereNotNull('payment_session_id')
            ->where('created_at', '>=', now()->subMinutes(PaymentGatewaySupport::ORDER_TTL_MINUTES))
            ->where(function ($query) {
                $query->whereNull('order_expires_at')->orWhere('order_expires_at', '>', now());
            })
            ->latest('id')
            ->get()
            ->first(function (ConsultationCheckoutIntent $open) use ($bookingData) {
                $quote = $open->quote_snapshot['booking_data'] ?? [];

                return app(\App\Services\Mobile\ExpertBookingCatalog::class)->selectionMatches($quote, $bookingData);
            });

        if (! $intent) {
            return null;
        }

        $owner = \App\Models\User::query()->find($userId);
        if ($owner && $this->findExistingPaidConsultationBooking(
            $owner,
            (string) $intent->gateway_merchant_order_id,
            (string) ($intent->gateway_payment_id ?? '')
        )) {
            return null;
        }

        $snapshot = $this->cashfreeCheckoutSnapshot(
            (string) $intent->gateway_merchant_order_id,
            (int) $intent->expected_amount_paise
        );

        if (in_array($snapshot['payment_state'], ['expired'], true)) {
            return null;
        }

        return [
            'order_id' => (string) $intent->gateway_merchant_order_id,
            'payment_session_id' => (string) $intent->payment_session_id,
            'checkout_state' => $snapshot['payment_state'],
        ];
    }

    /**
     * @return array{payment_state: string, order_status: string, message: string}
     */
    private function cashfreeCheckoutSnapshot(string $orderRef, int $expectedPaise): array
    {
        try {
            $order = $this->payments->cashfree()->fetchOrder($orderRef);
            $orderStatus = strtoupper((string) ($order['order_status'] ?? ''));
            $orderAmountPaise = PaymentGatewaySupport::inrDecimalToPaise($order['order_amount'] ?? 0);
            if ($expectedPaise > 0 && $orderAmountPaise !== $expectedPaise) {
                return [
                    'payment_state' => 'failed',
                    'order_status' => $orderStatus,
                    'message' => 'This checkout amount no longer matches the booking.',
                ];
            }

            $payments = $this->payments->cashfree()->fetchPaymentsForOrder($orderRef);
            $hasSuccess = false;
            $hasPending = false;
            $hasDropped = false;
            $hasFailed = false;
            foreach ($payments as $payment) {
                if (! is_array($payment)) {
                    continue;
                }
                $status = strtoupper((string) ($payment['payment_status'] ?? ''));
                if ($status === 'SUCCESS') {
                    $hasSuccess = true;
                }
                if (in_array($status, ['PENDING', 'NOT_ATTEMPTED', 'FLAGGED'], true)) {
                    $hasPending = true;
                }
                if (in_array($status, ['USER_DROPPED', 'CANCELLED'], true)) {
                    $hasDropped = true;
                }
                if (in_array($status, ['FAILED', 'VOID'], true)) {
                    $hasFailed = true;
                }
            }

            if ($orderStatus === 'PAID' && $hasSuccess) {
                return [
                    'payment_state' => 'paid',
                    'order_status' => $orderStatus,
                    'message' => 'Payment confirmed.',
                ];
            }
            if (in_array($orderStatus, ['EXPIRED', 'TERMINATED'], true)) {
                return [
                    'payment_state' => 'expired',
                    'order_status' => $orderStatus,
                    'message' => 'This checkout expired before payment was completed.',
                ];
            }
            if ($hasPending) {
                return [
                    'payment_state' => 'pending',
                    'order_status' => $orderStatus,
                    'message' => 'Payment is still being confirmed with Cashfree.',
                ];
            }
            if ($hasDropped && ! $hasSuccess) {
                return [
                    'payment_state' => 'dropped',
                    'order_status' => $orderStatus,
                    'message' => 'Payment was not completed. You can continue the same checkout.',
                ];
            }
            if ($hasFailed && ! $hasSuccess) {
                return [
                    'payment_state' => 'failed',
                    'order_status' => $orderStatus,
                    'message' => 'Payment failed. You can continue the same checkout.',
                ];
            }

            return [
                'payment_state' => 'unpaid',
                'order_status' => $orderStatus !== '' ? $orderStatus : 'ACTIVE',
                'message' => 'This checkout is still unpaid. Continue payment to confirm the booking.',
            ];
        } catch (\Throwable $e) {
            return [
                'payment_state' => 'pending',
                'order_status' => '',
                'message' => 'Payment status could not be confirmed yet.',
            ];
        }
    }

    private function cashfreeUnpaidVerifyResponse(string $orderRef, string $reason): \Illuminate\Http\JsonResponse
    {
        $orderStatus = '';
        $paymentState = 'failed';

        try {
            $order = $this->payments->cashfree()->fetchOrder($orderRef);
            $orderStatus = strtoupper((string) ($order['order_status'] ?? ''));
            $payments = $this->payments->cashfree()->fetchPaymentsForOrder($orderRef);
            $hasPending = false;
            $hasFailed = false;
            foreach ($payments as $payment) {
                if (! is_array($payment)) {
                    continue;
                }
                $status = strtoupper((string) ($payment['payment_status'] ?? ''));
                if (in_array($status, ['PENDING', 'NOT_ATTEMPTED', 'FLAGGED'], true)) {
                    $hasPending = true;
                }
                if (in_array($status, ['FAILED', 'USER_DROPPED', 'CANCELLED', 'VOID'], true)) {
                    $hasFailed = true;
                }
            }

            if (in_array($orderStatus, ['EXPIRED', 'TERMINATED'], true)) {
                $paymentState = 'expired';
            } elseif ($hasPending || ($orderStatus === 'ACTIVE' && $payments === [])) {
                $paymentState = $hasPending ? 'pending' : 'cancelled';
            } elseif ($hasFailed) {
                $paymentState = 'failed';
            } elseif ($orderStatus === 'ACTIVE') {
                $paymentState = 'pending';
            }
        } catch (\Throwable $e) {
            $paymentState = 'pending';
        }

        $messages = [
            'pending' => 'Payment is still being confirmed with Cashfree. Please wait or check My Bookings before paying again.',
            'cancelled' => 'This checkout was cancelled before payment completed. Your consultation has not been confirmed.',
            'expired' => 'This checkout expired before payment was completed.',
            'failed' => 'Payment could not be confirmed. Your consultation has not been confirmed.',
        ];

        Log::info('BOOKING: Cashfree payment not captured yet', [
            'order' => $orderRef,
            'order_status' => $orderStatus,
            'payment_state' => $paymentState,
            'reason' => $reason,
        ]);

        return response()->json([
            'status' => $paymentState === 'pending' ? 'pending' : 'error',
            'payment_state' => $paymentState,
            'message' => $messages[$paymentState] ?? $messages['failed'],
        ], $paymentState === 'pending' ? 409 : 422);
    }

    private function verifiedOrderRef(Request $request): string
    {
        return (string) ($request->attributes->get('verified_order_ref')
            ?? $request->cashfree_order_id
            ?? $request->razorpay_order_id
            ?? '');
    }

    private function verifiedPaymentId(Request $request): string
    {
        return (string) ($request->attributes->get('verified_payment_id')
            ?? $request->razorpay_payment_id
            ?? '');
    }

    private function completeVerifiedWebBooking(Request $request, $user, array $bookingData, $gstDetails, $phone, ?array $intent, ?ConsultationCheckoutIntent $mock = null)
    {
        $verifiedOrderRef = $this->verifiedOrderRef($request);
        $verifiedPaymentId = $this->verifiedPaymentId($request);

        if ($mock) {
            app(MockConsultationGateway::class)->requireAvailable();
            abort_unless($mock->user_id == $user->id && $mock->status === 'open'
                && $mock->mock_order_reference && $mock->mock_payment_reference
                && ! $mock->razorpay_order_id && ! $mock->razorpay_payment_id, 404);
        }

        try {
            if (is_array($intent) && ! empty($intent['amounts']) && is_array($intent['amounts'])) {
                $gstDetails = [
                    'base_amount' => $intent['amounts']['base_amount'] ?? ($gstDetails['base_amount'] ?? null),
                    'cgst' => $intent['amounts']['cgst'] ?? ($gstDetails['cgst'] ?? 0),
                    'sgst' => $intent['amounts']['sgst'] ?? ($gstDetails['sgst'] ?? 0),
                    'igst' => $intent['amounts']['igst'] ?? ($gstDetails['igst'] ?? 0),
                    'total_with_gst' => $intent['amounts']['total'] ?? ($gstDetails['total_with_gst'] ?? null),
                ];
            }
            $gstDetails = is_array($gstDetails) ? $gstDetails : [];

            if (! $mock) {
                $existingPaid = $this->findExistingPaidConsultationBooking($user, $verifiedOrderRef, $verifiedPaymentId);
                if ($existingPaid) {
                    return $this->idempotentVerifySuccessResponse($existingPaid, $verifiedOrderRef, $verifiedPaymentId);
                }
            }

            // Get professional details
            $professional = \App\Models\Professional::with('profile')->find($bookingData['professional_id']);
            if (!$professional) {
                Log::error('BOOKING: Professional not found', ['professional_id' => $bookingData['professional_id']]);
                throw new \Exception('Professional not found');
            }

            if ($professional->status !== 'accepted' || ! $professional->active) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This expert is no longer available. If money was deducted, please contact support with your payment ID.',
                    'payment_id' => $verifiedPaymentId,
                    'reconciliation' => 'expert_unavailable',
                ], 409);
            }

            $bookingBlock = app(\App\Support\Experts\ExpertEligibility::class)->bookingBlockReason($professional);
            if ($bookingBlock !== null) {
                return response()->json([
                    'status' => 'error',
                    'message' => $bookingBlock.' If money was deducted, please contact support with your payment ID.',
                    'payment_id' => $verifiedPaymentId,
                    'reconciliation' => 'consultation_unavailable',
                ], 409);
            }

            $conflicts = [];
            foreach ($bookingData['bookings'] as $entry) {
                if (\App\Models\BookingTimedate::isSlotBooked($professional->id, $entry['date'], $entry['time_slot'])) {
                    $conflicts[] = $entry;
                }
            }
            if ($conflicts !== []) {
                $existingPaid = $this->findExistingPaidConsultationBooking($user, $verifiedOrderRef, $verifiedPaymentId);
                if ($existingPaid) {
                    return $this->idempotentVerifySuccessResponse($existingPaid, $verifiedOrderRef, $verifiedPaymentId);
                }

                Log::error('Website booking: slot taken between order and payment — booking not created', [
                    'payment_id' => $verifiedPaymentId,
                    'conflicts' => $conflicts,
                    'user_id' => $user->id,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'That time was booked by someone else while you were paying. Your payment needs support review — a duplicate booking was not created.',
                    'payment_id' => $verifiedPaymentId,
                    'reconciliation' => 'slot_conflict',
                ], 409);
            }
            
            // Get service name with fallbacks
            $serviceName = $mock ? ($mock->quote_snapshot['service_name'] ?? null) : session('selected_service_name');
            if (!$serviceName || $serviceName === 'N/A') {
                $professionalService = ProfessionalService::with('service')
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
            
            Log::info('BOOKING DEBUG: Creating booking record', [
                'service_name' => $serviceName,
                'user_id' => Auth::guard('user')->id(),
                'professional_id' => $bookingData['professional_id']
            ]);

            $booking = new Booking();
            $booking->user_id = Auth::guard('user')->id();
            $booking->professional_id = $bookingData['professional_id'];
            $booking->plan_type = $bookingData['plan_type'];
            $booking->customer_phone = $phone;
            $booking->service_name = $serviceName ?? 'N/A';
            
            // Add sub-service data from booking_data session or request
            if (!empty($bookingData['sub_service_id'])) {
                $booking->sub_service_id = $bookingData['sub_service_id'];
            } elseif (! $mock && $request->has('sub_service_id') && $request->sub_service_id) {
                $booking->sub_service_id = $request->sub_service_id;
            }
            
            if (!empty($bookingData['sub_service_name'])) {
                $booking->sub_service_name = $bookingData['sub_service_name'];
            } elseif (! $mock && $request->has('sub_service_name') && $request->sub_service_name) {
                $booking->sub_service_name = $request->sub_service_name;
            }
            
            // If we have sub_service_id but no name, fetch it from database
            if ($booking->sub_service_id && !$booking->sub_service_name) {
                $subService = \App\Models\SubService::find($booking->sub_service_id);
                if ($subService) {
                    $booking->sub_service_name = $subService->name;
                }
            }
            
            $booking->session_type = 'online';
            $booking->customer_name = Auth::guard('user')->user()->name;
            $booking->customer_email = Auth::guard('user')->user()->email;
            
            // Store amounts with GST details
            $booking->amount = $gstDetails['total_with_gst'] ?? $bookingData['total_amount']; // Total amount including GST
            $booking->base_amount = $gstDetails['base_amount'] ?? $bookingData['total_amount']; // Base amount before GST
            $booking->cgst_amount = $gstDetails['cgst'] ?? 0;
            $booking->sgst_amount = $gstDetails['sgst'] ?? 0;
            $booking->igst_amount = $gstDetails['igst'] ?? 0;
            if ($mock) {
                $booking->is_mock_payment = true;
                $booking->service_id = $mock->quote_snapshot['service_id'] ?? null;
                $booking->payment_method = 'mock';
                $booking->transaction_id = $mock->mock_payment_reference;
                $booking->payment_status = 'pending'; // Confirmed appointment, but no real funds.
                $booking->paid_status = 'unpaid';
                $booking->status = 'confirmed';
            } else {
                $checkoutIntent = app(ConsultationCheckoutIntents::class)->intentByOrderReference($verifiedOrderRef);
                $isCashfree = ($checkoutIntent?->payment_gateway ?? PaymentGatewaySupport::driver()) === PaymentGatewaySupport::DRIVER_CASHFREE;
                $booking->payment_id = $verifiedPaymentId;
                $booking->payment_status = 'paid';
                $booking->payment_gateway = $isCashfree ? PaymentGatewaySupport::DRIVER_CASHFREE : PaymentGatewaySupport::DRIVER_RAZORPAY;
                $booking->is_sandbox_payment = $isCashfree && PaymentGatewaySupport::isSandboxEnvironment();
                if ($isCashfree) {
                    $booking->gateway_merchant_order_id = $verifiedOrderRef;
                    $booking->cashfree_cf_order_id = $checkoutIntent?->cashfree_cf_order_id;
                } else {
                    $booking->razorpay_order_id = $verifiedOrderRef;
                }
            }

            $firstBookingDate = Carbon::parse($bookingData['bookings'][0]['date']);
            $booking->month = $firstBookingDate->format('M');
            $booking->booking_date = $firstBookingDate->format('Y-m-d');
            $booking->days = json_encode(array_map(function ($b) {
                return Carbon::parse($b['date'])->day;
            }, $bookingData['bookings']));
            $booking->time_slot = json_encode(array_column($bookingData['bookings'], 'time_slot'));
            
            Log::info('BOOKING DEBUG: About to save booking', [
                'booking_data' => [
                    'user_id' => $booking->user_id,
                    'professional_id' => $booking->professional_id,
                    'service_name' => $booking->service_name,
                    'amount' => $booking->amount,
                    'base_amount' => $booking->base_amount,
                    'payment_id' => $booking->payment_id,
                    'payment_status' => $booking->payment_status
                ]
            ]);
            
            DB::transaction(function () use ($booking, $bookingData, $mock, $verifiedOrderRef, $verifiedPaymentId): void {
                $intentId = $mock?->id ?? ConsultationCheckoutIntent::query()
                    ->where(function ($query) use ($verifiedOrderRef) {
                        $query->where('gateway_merchant_order_id', $verifiedOrderRef)
                            ->orWhere('razorpay_order_id', $verifiedOrderRef);
                    })
                    ->where(function ($query) use ($verifiedPaymentId) {
                        $query->where('gateway_payment_id', $verifiedPaymentId)
                            ->orWhere('razorpay_payment_id', $verifiedPaymentId);
                    })
                    ->value('id');
                $booking->consultation_checkout_intent_id = $intentId;
                $booking->save();
                foreach ($bookingData['bookings'] as $entry) {
                    BookingTimedate::create([
                        'booking_id' => $booking->id,
                        'date' => Carbon::parse($entry['date'])->format('Y-m-d'),
                        'time_slot' => $entry['time_slot'],
                        'status' => 'pending',
                    ]);
                }
                $rate = app(\App\Services\Booking\SessionPlanPurchaseService::class)->rateForBooking(
                    $booking,
                    isset($bookingData['rate_id']) ? (int) $bookingData['rate_id'] : null
                );
                $paymentReference = $mock
                    ? (string) $mock->mock_payment_reference
                    : (string) ($verifiedOrderRef ?: $verifiedPaymentId);
                app(\App\Services\Booking\SessionPlanPurchaseService::class)->attachPaidFirstSession(
                    $booking,
                    $rate,
                    count($bookingData['bookings']),
                    [
                        'payment_reference' => $paymentReference,
                        'merchant_order_id' => $mock ? null : $verifiedOrderRef,
                        'payment_id' => $mock ? $mock->mock_payment_reference : $verifiedPaymentId,
                        'paid_amount' => $booking->amount,
                        'is_mock' => (bool) $mock,
                        'is_sandbox' => (bool) $booking->is_sandbox_payment,
                        'consultation_checkout_intent_id' => $booking->consultation_checkout_intent_id,
                    ]
                );
            }, 3);

            if ($mock) {
                // Mock receipts are local only: no meeting provisioning, mail,
                // real payment evidence, or attachment of existing questionnaires.
                return response()->json(['status' => 'success', 'booking_id' => $booking->id]);
            }

            app(ConsultationCheckoutIntents::class)->markConfirmed(
                $verifiedOrderRef,
                $verifiedPaymentId
            );
            Log::info('BOOKING DEBUG: Booking saved successfully', ['booking_id' => $booking->id]);

            // Store booking info in session for MCQ modal
            $professionalService = null;
            if (isset($bookingData['professional_id'])) {
                $professionalService = \App\Models\ProfessionalService::where('professional_id', $bookingData['professional_id'])
                    ->with('service')
                    ->first();
            }
            
            if ($professionalService && $professionalService->service_id) {
                session([
                    'booking_success.service_id' => $professionalService->service_id,
                    'booking_success.booking_id' => $booking->id,
                    'booking_success.service_name' => $professionalService->service->name ?? $serviceName
                ]);
            }

            // Phase 6: sidecar qualification never changes checkout success.
            $this->recordReferralPurchaseEvidence($booking->fresh());

            // Auto-generate free meeting links, notify parties, schedule reminders.
            try {
                app(\App\Services\Meetings\MeetingSessionService::class)->provisionBooking($booking->fresh('timedates'), true);
            } catch (\Throwable $e) {
                Log::error('Meeting link provisioning failed after booking payment', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // Link MCQ answers if any
            $serviceId = session('selected_service_id');
            if ($serviceId) {
                McqAnswer::where('user_id', Auth::guard('user')->id())
                    ->where('service_id', $serviceId)
                    ->whereNull('booking_id')
                    ->update(['booking_id' => $booking->id]);
            }
            
            // Get booking time dates for email (includes saved meeting links)
            $bookingTimeDates = BookingTimedate::where('booking_id', $booking->id)->get();
            
            // Send booking summary emails to all parties
            try {
                // 1. Send email to customer
                Mail::to($booking->customer_email)->send(new BookingSummaryMail(
                    $booking,
                    $professional,
                    $bookingTimeDates
                ));
                
                // 2. Send email to professional
                if ($professional && $professional->email) {
                    Mail::to($professional->email)->send(new BookingSummaryMail(
                        $booking,
                        $professional,
                        $bookingTimeDates,
                        'professional' // Email type for professional
                    ));
                }
                
                // 3. Send email to admin
                $adminEmails = \App\Models\Admin::pluck('email')->filter()->toArray();
                if (!empty($adminEmails)) {
                    foreach ($adminEmails as $adminEmail) {
                        Mail::to($adminEmail)->send(new BookingSummaryMail(
                            $booking,
                            $professional,
                            $bookingTimeDates,
                            'admin' // Email type for admin
                        ));
                    }
                }
                
                Log::info('Booking confirmation emails sent successfully', [
                    'booking_id' => $booking->id,
                    'customer_email' => $booking->customer_email,
                    'professional_email' => $professional->email ?? 'N/A',
                    'admin_emails_count' => count($adminEmails)
                ]);
                
            } catch (\Exception $e) {
                // Log email sending failure but continue with the process
                Log::error('Failed to send booking summary emails: ' . $e->getMessage(), [
                    'booking_id' => $booking->id,
                    'error_details' => $e->getTraceAsString()
                ]);
            }
            
            // Get service name with fallbacks
            $serviceName = session('selected_service_name');
            if (!$serviceName || $serviceName === 'N/A') {
                $professionalService = ProfessionalService::with('service')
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
            
            session([
                'booking_success' => [
                    'booking_id' => $booking->id,
                    'user_id' => Auth::guard('user')->id(),
                    'professional_id' => $professional->id,
                    'professional_name' => $professional->name,
                    'professional_address' => $professional->profile->address ?? 'Address not available',
                    'service_name' => $serviceName ?? 'N/A',
                    'service_id' => $professionalService?->service_id,
                    'sub_service_id' => $booking->sub_service_id ?? null,
                    'sub_service_name' => $booking->sub_service_name ?? null,
                    'plan_type' => $bookingData['plan_type'],
                    'is_sandbox_payment' => (bool) $booking->is_sandbox_payment,
                    'base_amount' => $gstDetails['base_amount'] ?? $bookingData['total_amount'],
                    'cgst' => $gstDetails['cgst'] ?? 0,
                    'sgst' => $gstDetails['sgst'] ?? 0,
                    'igst' => $gstDetails['igst'] ?? 0,
                    'amount' => $gstDetails['total_with_gst'] ?? $bookingData['total_amount'],
                    'bookings' => $bookingData['bookings']
                ]
            ]);

            $response = [
                'status' => 'success',
                'message' => 'Payment successful and booking confirmed',
                'redirect_url' => route('user.booking.success'),
                'professional_id' => $bookingData['professional_id'], // Add professional_id for MCQ check
                'booking_id' => $booking->id
            ];

            Log::info('BOOKING: Payment verification completed successfully', [
                'booking_id' => $booking->id,
                'professional_id' => $booking->professional_id,
            ]);

            // Clear booking session data including GST details
            session()->forget(['booking_data', 'booking_gst_details', 'razorpay_order_id', 'checkout_merchant_order_id', 'customer_phone']);
            $this->payments->forgetOrder($this->verifiedOrderRef($request));

            return response()->json($response);
        } catch (\Exception $e) {
            if ($mock) {
                throw $e;
            }
            Log::error('BOOKING: Payment verification failed', [
                'error_message' => $e->getMessage(),
                'user_id' => $user->id ?? null,
                'payment_id' => $request->razorpay_payment_id,
            ]);
            return response()->json([
                'status' => 'error',
                'message' => 'Payment verification failed. Please contact support if money was deducted.',
            ], 500);
        }
    }

    private function findExistingPaidConsultationBooking($user, string $orderRef, string $paymentId): ?Booking
    {
        $checkoutIntents = app(ConsultationCheckoutIntents::class);
        $intent = $checkoutIntents->intentByOrderReference($orderRef);
        if ($intent && (int) $intent->user_id !== (int) $user->id) {
            return null;
        }

        if ($intent?->id) {
            $byIntent = Booking::query()
                ->where('consultation_checkout_intent_id', $intent->id)
                ->where('user_id', $user->id)
                ->where('payment_status', 'paid')
                ->first();
            if ($byIntent) {
                return $byIntent;
            }
        }

        if ($orderRef !== '') {
            $byOrder = Booking::query()
                ->where('user_id', $user->id)
                ->where('gateway_merchant_order_id', $orderRef)
                ->where('payment_status', 'paid')
                ->first();
            if ($byOrder) {
                return $byOrder;
            }
        }

        if ($paymentId !== '') {
            return Booking::query()
                ->where('user_id', $user->id)
                ->where('payment_id', $paymentId)
                ->where('payment_status', 'paid')
                ->first();
        }

        return null;
    }

    private function idempotentVerifySuccessResponse(Booking $booking, string $orderRef, string $paymentId): \Illuminate\Http\JsonResponse
    {
        if (! $booking->is_sandbox_payment && ! $booking->is_mock_payment && ! $booking->is_prepaid_session) {
            $this->recordReferralPurchaseEvidence($booking);
        }
        app(ConsultationCheckoutIntents::class)->markConfirmed($orderRef, $paymentId);
        $this->storeBookingSuccessSessionFromBooking($booking);

        return response()->json([
            'status' => 'success',
            'message' => 'Payment already confirmed',
            'booking_id' => $booking->id,
            'redirect_url' => route('user.booking.success'),
            'redirect' => route('user.booking.success'),
            'professional_id' => $booking->professional_id,
        ]);
    }

    private function storeBookingSuccessSessionFromBooking(Booking $booking): void
    {
        $booking->loadMissing(['timedates', 'professional.profile']);
        $bookings = $booking->timedates->map(fn ($timedate) => [
            'date' => $timedate->date,
            'time_slot' => $timedate->time_slot,
        ])->values()->all();

        session([
            'booking_success' => [
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'professional_id' => $booking->professional_id,
                'professional_name' => $booking->professional?->name,
                'professional_address' => $booking->professional?->profile?->address ?? 'Address not available',
                'service_name' => $booking->service_name,
                'service_id' => $booking->service_id,
                'sub_service_id' => $booking->sub_service_id,
                'sub_service_name' => $booking->sub_service_name,
                'plan_type' => $booking->plan_type,
                'is_sandbox_payment' => (bool) $booking->is_sandbox_payment,
                'base_amount' => $booking->base_amount,
                'cgst' => $booking->cgst_amount,
                'sgst' => $booking->sgst_amount,
                'igst' => $booking->igst_amount,
                'amount' => $booking->amount,
                'bookings' => $bookings,
            ],
        ]);
    }

    private function recordReferralPurchaseEvidence(Booking $booking): void
    {
        if ($booking->is_mock_payment || $booking->is_sandbox_payment || $booking->is_prepaid_session) {
            return;
        }

        try {
            $qualification = app(\App\Services\ReferAndEarn\ReferralPurchaseQualification::class);
            if (! $qualification->hasCampaignAttribution((int) $booking->user_id)) {
                return;
            }

            $evidence = $this->payments->capturedPaymentEvidence(
                (string) $booking->payment_id,
                (string) $booking->razorpay_order_id,
                \App\Services\ReferAndEarn\ReferralPurchaseQualification::decimalAmountToPaise($booking->amount),
            );
            $qualification->recordPaidBooking($booking, $evidence);
        } catch (\Throwable $e) {
            Log::warning('Referral purchase qualification deferred; booking remains confirmed.', [
                'booking_id' => $booking->id,
                'exception_type' => $e::class,
            ]);
        }
    }

    public function success()
    {
        $payload = session('booking_success');

        if (!\App\Support\BookingSuccessAccess::professionalSessionIsAuthorized($payload)) {
            session()->forget('booking_success');

            return redirect()
                ->route('user.upcoming-appointment.index')
                ->with('error', 'No booking information found. Your confirmation session may have expired.');
        }

        $serviceId = (int) ($payload['service_id'] ?? 0);
        if ($serviceId < 1 && ! empty($payload['professional_id'])) {
            $professionalService = \App\Models\ProfessionalService::query()
                ->where('professional_id', (int) $payload['professional_id'])
                ->first();
            $serviceId = (int) ($professionalService?->service_id ?? 0);
        }
        $bookingId = (int) ($payload['booking_id'] ?? 0);
        $mcqQuestions = $serviceId > 0
            ? \App\Models\ServiceMCQ::pendingForBooking($serviceId, $bookingId, (int) Auth::guard('user')->id())
            : collect();

        return view('customer.booking.success', compact('mcqQuestions', 'serviceId', 'bookingId'));
    }

    /**
     * Get MCQ questions for a service
     */
    public function getMCQQuestions(Request $request)
    {
        try {
            $professionalId = $request->professional_id;
            
            Log::info('MCQ DEBUG: Getting MCQ questions', ['professional_id' => $professionalId]);
            
            // Get the professional's service
            $professionalService = \App\Models\ProfessionalService::with('service')
                ->where('professional_id', $professionalId)
                ->first();
            
            if (!$professionalService || !$professionalService->service_id) {
                Log::warning('MCQ DEBUG: No service found for professional', ['professional_id' => $professionalId]);
                return response()->json([
                    'status' => 'error',
                    'message' => 'No service found for this professional'
                ]);
            }
            
            $serviceId = $professionalService->service_id;
            Log::info('MCQ DEBUG: Found service', ['service_id' => $serviceId]);
            
            // Get MCQ questions for the service
            $mcqQuestions = \App\Models\ServiceMCQ::getQuestionsForService($serviceId);
            Log::info('MCQ DEBUG: Retrieved MCQ questions', ['questions_count' => $mcqQuestions->count()]);
            
            // Format questions for frontend
            $formattedQuestions = $mcqQuestions->map(function($question) {
                return [
                    'id' => $question->id,
                    'question' => $question->question,
                    'question_type' => $question->question_type,
                    'formatted_options' => $question->formatted_options,
                    'has_other_option' => $question->has_other_option
                ];
            });

            $response = [
                'status' => 'success',
                'mcq_questions' => $formattedQuestions,
                'service_id' => $serviceId
            ];
            
            Log::info('MCQ DEBUG: Returning MCQ response', $response);
            
            return response()->json($response);
            
        } catch (\Exception $e) {
            Log::error('MCQ DEBUG: Error fetching MCQ questions', [
                'error_message' => $e->getMessage(),
                'error_trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch questions'
            ], 500);
        }
    }

    /**
     * Submit MCQ answers
     */
    public function submitMCQAnswers(Request $request)
    {
        try {
            $request->validate([
                'service_id' => 'required|integer',
                'answers' => 'required|array',
                'answers.*.mcq_id' => 'required|integer',
                'answers.*.question' => 'required|string',
                'answers.*.answer' => 'required|string',
                'answers.*.other_answer' => 'nullable|string'
            ]);

            $userId = Auth::guard('user')->id();
            $serviceId = (int) $request->service_id;
            $answers = $request->answers;
            $questions = \App\Models\ServiceMCQ::getQuestionsForService($serviceId)->keyBy('id');
            if ($questions->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This service has no questionnaire.',
                ], 422);
            }

            $bookingId = session('booking_success.booking_id');
            if ($bookingId) {
                $ownsBooking = Booking::whereKey($bookingId)->where('user_id', $userId)->exists();
                if (! $ownsBooking) {
                    $bookingId = null;
                }
            }

            $saved = 0;
            foreach ($answers as $answer) {
                $question = $questions->get((int) $answer['mcq_id']);
                if (! $question) {
                    continue;
                }
                $selectedAnswer = trim((string) $answer['answer']);
                $otherAnswer = isset($answer['other_answer']) ? trim((string) $answer['other_answer']) : null;
                if ($selectedAnswer === '') {
                    continue;
                }

                if ($selectedAnswer === 'Other' && $otherAnswer) {
                    $selectedAnswer = $otherAnswer;
                }

                \App\Models\McqAnswer::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'service_mcq_id' => $question->id,
                        'service_id' => $serviceId
                    ],
                    [
                        'question' => strip_tags((string) $question->question),
                        'selected_answer' => $selectedAnswer,
                        'other_answer' => $otherAnswer ?: null,
                        'booking_id' => $bookingId,
                    ]
                );
                $saved++;
            }

            if ($saved === 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'None of the answers match this questionnaire.',
                ], 422);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Answers submitted successfully'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error submitting MCQ answers: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to submit answers'
            ], 500);
        }
    }

    /**
     * Display billing history with filters
     * 
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function billing(Request $request)
    {
        $user = Auth::guard('user')->user();
        $ledger = app(\App\Services\Billing\CustomerBillingLedger::class);
        $filters = $request->only(['start_date', 'end_date', 'service', 'plan_type']);
        $billingItems = collect($ledger->allRowsForUser((int) $user->id, $filters));
        $services = $billingItems->pluck('service_name')->filter()->unique()->values();

        return view('customer.billing.index', compact('billingItems', 'services'));
    }

    public function downloadInvoice($id)
    {
        $booking = Booking::with(['professional.profile', 'customer.customerProfile'])->findOrFail($id);

        if ($booking->user_id !== Auth::guard('user')->id()) {
            abort(403, 'Unauthorized');
        }

        $pdf = PDF::loadView('customer.billing.invoice', [
            'booking' => $booking,
            'invoice_no' => 'INV-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT),
            'invoice_date' => $booking->created_at->format('d M Y'),
        ]);

        return $pdf->download('invoice-' . $booking->id . '.pdf');
    }
    public function eventSuccess()
    {
        $payload = session('event_booking_success');
        $booking = \App\Support\BookingSuccessAccess::eventSuccessBooking($payload);

        if (!$booking) {
            session()->forget('event_booking_success');

            return redirect()
                ->route('user.dashboard')
                ->with('error', 'No booking information found. Your confirmation session may have expired.');
        }

        $event = \App\Models\AllEvent::find($booking->event_id);
        $user = Auth::guard('user')->user();

        return view('customer.booking.event_success', compact('booking', 'event', 'user'));
    }
    /**
     * Export filtered billing transactions as PDF
     *
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function exportAllTransactions(Request $request)
    {
        $user = Auth::guard('user')->user();
        $query = Booking::where('user_id', $user->id)
            ->realFinancial()
            ->with('professional')
            ->orderBy('created_at', 'desc');
        
        // Apply date range filter
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [
                Carbon::parse($request->start_date)->startOfDay(),
                Carbon::parse($request->end_date)->endOfDay()
            ]);
        } elseif ($request->filled('start_date')) {
            $query->where('created_at', '>=', Carbon::parse($request->start_date)->startOfDay());
        } elseif ($request->filled('end_date')) {
            $query->where('created_at', '<=', Carbon::parse($request->end_date)->endOfDay());
        }
        
        // Apply service filter
        if ($request->filled('service')) {
            $query->where('service_name', $request->service);
        }
        
        // Apply plan type filter
        if ($request->filled('plan_type')) {
            $query->where('plan_type', $request->plan_type);
        }
        
        $bookings = $query->get();
        
        // Calculate summary data
        $totalTransactions = $bookings->count();
        $totalAmount = $bookings->sum('amount');
        $planTypeSummary = $bookings->groupBy('plan_type')
            ->map(function ($group) {
                return [
                    'count' => $group->count(),
                    'amount' => $group->sum('amount')
                ];
            });
        
        // Add filter details to pass to the PDF
        $filterInfo = [
            'start_date' => $request->filled('start_date') ? Carbon::parse($request->start_date)->format('d M Y') : 'All time',
            'end_date' => $request->filled('end_date') ? Carbon::parse($request->end_date)->format('d M Y') : 'Present',
            'service' => $request->filled('service') ? $request->service : 'All services',
            'plan_type' => $request->filled('plan_type') ? ucwords(str_replace('_', ' ', $request->plan_type)) : 'All plans'
        ];
        
        // Generate PDF
        $pdf = PDF::loadView('customer.billing.transactions-pdf', [
            'bookings' => $bookings,
            'user' => $user,
            'totalTransactions' => $totalTransactions,
            'totalAmount' => $totalAmount,
            'planTypeSummary' => $planTypeSummary,
            'filterInfo' => $filterInfo,
            'generatedDate' => now()->format('d M Y H:i:s')
        ]);
        
        $pdf->setPaper('a4', 'portrait');
        
        // Generate filename with date and optional filters
        $filename = 'billing_transactions';
        if ($request->filled('plan_type')) {
            $filename .= '_' . $request->plan_type;
        }
        $filename .= '_' . now()->format('Y_m_d_His') . '.pdf';
        
        // Return download response
        return $pdf->download($filename);
    }

    /**
     * Handle payment failure for appointment bookings
     */
    public function paymentFailed(Request $request)
    {
        // Check if user is authenticated
        if (!Auth::guard('user')->check()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Authentication failed. Please login to continue.',
                'redirect' => route('user.login')
            ], 401);
        }

        $request->validate([
            'razorpay_payment_id' => 'nullable|string',
            'razorpay_order_id' => 'nullable|string',
            'error_code' => 'nullable|string',
            'error_description' => 'nullable|string',
            'error_source' => 'nullable|string',
            'error_step' => 'nullable|string',
            'error_reason' => 'nullable|string',
            'phone' => 'nullable|string',
            'send_notifications' => 'nullable|boolean'
        ]);

        $user = Auth::guard('user')->user();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User authentication failed. Please login again.',
                'redirect' => route('user.login')
            ], 401);
        }
        $bookingData = session('booking_data');
        $gstDetails = session('booking_gst_details');

        if (!$user || !$bookingData) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or no booking data found'], 403);
        }

        try {
            // Generate a unique reference ID for this failure
            $referenceId = 'APT-FAIL-' . time() . '-' . $user->id;

            // Log the payment failure
            $paymentFailureLog = \App\Models\PaymentFailureLog::create([
                'user_id' => $user->id,
                'professional_id' => $bookingData['professional_id'] ?? null,
                'booking_type' => 'appointment',
                'amount' => ($gstDetails['total_with_gst'] ?? $bookingData['total_amount'] ?? 0) * 100, // Store in paise
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_order_id' => $request->razorpay_order_id,
                'error_code' => $request->error_code,
                'error_description' => $request->error_description,
                'error_source' => $request->error_source,
                'error_step' => $request->error_step,
                'error_reason' => $request->error_reason,
                'phone' => $request->phone ?? $bookingData['phone'] ?? null,
                'reference_id' => $referenceId,
                'booking_data' => json_encode($bookingData)
            ]);

            $notificationsSent = false;

            // Send notifications if requested
            if ($request->send_notifications) {
                try {
                    $professional = \App\Models\Professional::find($bookingData['professional_id']);
                    $adminEmails = \App\Models\Admin::pluck('email')->filter()->toArray();

                    $paymentData = [
                        'amount' => ($gstDetails['total_with_gst'] ?? $bookingData['total_amount'] ?? 0) * 100,
                        'error_description' => $request->error_description ?? 'Payment failed',
                        'reference_id' => $referenceId,
                        'phone' => $request->phone ?? $bookingData['phone'] ?? null,
                        'booking_type' => 'appointment',
                        'service_name' => session('selected_service_name') ?? 'N/A',
                        'plan_type' => $bookingData['plan_type'] ?? 'N/A'
                    ];

                    $userDetails = [
                        'name' => $user->name,
                        'email' => $user->email
                    ];

                    // 1. Send notification to customer
                    try {
                        Mail::to($user->email)->send(new PaymentFailureMail(
                            $paymentData,
                            $userDetails,
                            'customer'
                        ));
                    } catch (\Exception $e) {
                        Log::error('Failed to send payment failure email to customer: ' . $e->getMessage());
                    }

                    // 2. Send notification to professional
                    if ($professional && $professional->email) {
                        $professional->notify(new \App\Notifications\PaymentFailureNotification(
                            $paymentData,
                            'professional',
                            $userDetails
                        ));
                        
                        // Send email to professional
                        try {
                            Mail::to($professional->email)->send(new PaymentFailureMail(
                                $paymentData,
                                $userDetails,
                                'professional'
                            ));
                        } catch (\Exception $e) {
                            Log::error('Failed to send payment failure email to professional: ' . $e->getMessage());
                        }
                    }

                    // 3. Send notification to all admins
                    if (!empty($adminEmails)) {
                        foreach ($adminEmails as $adminEmail) {
                            try {
                                $admin = \App\Models\Admin::where('email', $adminEmail)->first();
                                if ($admin) {
                                    $admin->notify(new \App\Notifications\PaymentFailureNotification(
                                        $paymentData,
                                        'admin',
                                        $userDetails
                                    ));
                                }
                                
                                // Send email to admin
                                Mail::to($adminEmail)->send(new PaymentFailureMail(
                                    $paymentData,
                                    $userDetails,
                                    'admin'
                                ));
                            } catch (\Exception $e) {
                                Log::error('Failed to send payment failure email to admin: ' . $e->getMessage());
                            }
                        }
                    }

                    $notificationsSent = true;
                    
                    Log::info('Appointment payment failure notifications sent successfully', [
                        'customer_email' => $user->email,
                        'professional_email' => $professional->email ?? 'N/A',
                        'admin_emails_count' => count($adminEmails),
                        'reference_id' => $referenceId
                    ]);
                    
                } catch (\Exception $e) {
                    Log::error('Failed to send payment failure notifications: ' . $e->getMessage());
                }
            }

            return response()->json([
                'status' => 'failed',
                'message' => 'Payment failed. You can retry your booking.',
                'reference_id' => $referenceId,
                'notifications_sent' => $notificationsSent,
                'retry_available' => true
            ]);

        } catch (\Exception $e) {
            Log::error('Error handling appointment payment failure: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred while processing payment failure: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    private function initiateLegacyRazorpayPayment(
        ConsultationCheckoutIntents $checkoutIntents,
        $user,
        int $amount,
        int $professionalId,
        Rate $rate,
        array $bookingData,
        array $amounts,
        string $phone,
    ) {
        $razorpayKey = config('services.razorpay.key');
        $razorpaySecret = config('services.razorpay.secret');
        if (! $razorpayKey || ! $razorpaySecret) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payment gateway configuration error. Please contact support.',
            ], 500);
        }

        $api = new Api($razorpayKey, $razorpaySecret);
        $checkoutIntent = $checkoutIntents->begin((int) $user->id, $amount, [
            'professional_id' => $professionalId,
            'rate_id' => (int) $rate->id,
            'plan_type' => $bookingData['plan_type'],
            'booking_data' => $bookingData,
            'gst_details' => [
                'base_amount' => $amounts['base_amount'],
                'cgst' => $amounts['cgst'],
                'sgst' => $amounts['sgst'],
                'igst' => $amounts['igst'],
                'total_with_gst' => $amounts['total'],
            ],
            'phone' => $phone,
            'benefits_applied' => false,
        ]);

        $order = $api->order->create([
            'amount' => $amount,
            'currency' => 'INR',
            'payment_capture' => 1,
            'notes' => [
                'source' => 'web_consultation',
                'user_id' => (string) $user->id,
                'professional_id' => (string) $professionalId,
                'rate_id' => (string) $rate->id,
                'consultation_checkout_intent' => (string) $checkoutIntent->public_id,
            ],
        ]);

        $checkoutIntents->attachOrder($checkoutIntent, (string) $order->id);
        session(['razorpay_order_id' => $order->id, 'customer_phone' => $phone]);

        $this->payments->rememberOrder($order->id, [
            'source' => 'web_consultation',
            'user_id' => $user->id,
            'professional_id' => $professionalId,
            'rate_id' => $rate->id,
            'plan_type' => $bookingData['plan_type'],
            'bookings' => $bookingData['bookings'],
            'amounts' => $amounts,
            'paise' => $amount,
            'phone' => $phone,
        ]);

        return response()->json([
            'status' => 'success',
            'gateway' => PaymentGatewaySupport::DRIVER_RAZORPAY,
            'order_id' => $order->id,
            'amount' => $amount,
            'key' => $razorpayKey,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $phone,
        ]);
    }
}
