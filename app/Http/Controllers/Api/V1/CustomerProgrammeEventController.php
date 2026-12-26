<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AllEvent;
use App\Models\EventBooking;
use App\Models\PaymentFailureLog;
use App\Models\User;
use App\Services\Programmes\ProgrammeEventBookingService;
use App\Services\Payments\CashfreeMerchantOrders;
use App\Services\Payments\CashfreePaymentReconciler;
use App\Services\Payments\CashfreePaymentStatus;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Mobile programme (AllEvent) booking — same pricing and Cashfree flow as the website,
 * without PHP sessions. Booking snapshots live in the payment intent store.
 */
class CustomerProgrammeEventController extends Controller
{
    private const ORDER_TTL_MINUTES = 120;

    public function __construct(
        private readonly ConsultationPaymentGateway $payments,
        private readonly ProgrammeEventBookingService $programmes,
    ) {
    }

    public function myBookings(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $scope = (string) $request->query('scope', 'all');
        $today = now()->startOfDay();

        $query = EventBooking::query()
            ->with(['event.eventDetails'])
            ->where('user_id', $user->id)
            ->orderByDesc('id');

        if ($scope === 'upcoming') {
            $query->where(function ($builder) use ($today) {
                $builder->whereDate('event_date', '>=', $today)->orWhereNull('event_date');
            });
        } elseif ($scope === 'past') {
            $query->whereDate('event_date', '<', $today);
        }

        $page = $query->paginate(min(25, max(1, (int) $request->query('per_page', 10))));

        $paymentReviews = \App\Models\CashfreePaymentOrder::query()
            ->where('user_id', $user->id)
            ->where('source', 'event_booking')
            ->whereIn('status', ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'])
            ->latest('id')
            ->get()
            ->map(function ($order) {
                $state = CashfreePaymentStatus::present($order->status);

                return [
                    'order_id' => $order->merchant_order_id,
                    'payment_label' => $state['label'],
                    'payment_state' => $state['code'],
                    'can_pay' => false,
                    'message' => $state['message'],
                    'amount' => round($order->expected_amount_paise / 100, 2),
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'payment_reviews' => $paymentReviews,
            'bookings' => $page->getCollection()->map(fn (EventBooking $row) => $this->bookingPayload($row))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function showBooking(Request $request, int $id): JsonResponse
    {
        $user = $this->customer($request);
        $booking = EventBooking::query()
            ->with(['event.eventDetails'])
            ->where('user_id', $user->id)
            ->whereKey($id)
            ->first();
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        return response()->json(['status' => 'success', 'booking' => $this->bookingPayload($booking)]);
    }

    public function checkout(Request $request, int $id): JsonResponse
    {
        $user = $this->customer($request);
        $event = $this->programmes->approvedEvent($id);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Programme not found.'], 404);
        }

        $data = $request->validate([
            'persons' => ['required', 'integer', 'min:1', 'max:20'],
            'phone' => ['required', 'string', 'regex:/^\d{10}$/'],
            'type' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
        ]);

        $eligibility = $this->programmes->eligibilityBlock($user, $event);
        if ($eligibility !== null) {
            return $eligibility;
        }

        try {
            $snapshot = $this->programmes->bookingSnapshot($event, $data);
        } catch (\InvalidArgumentException) {
            return $this->programmes->invalidTotalResponse();
        }
        $unitPrice = $snapshot['price'];
        $totalPrice = $snapshot['total_price'];
        $paise = $this->programmes->totalPaise($totalPrice);
        $free = $this->programmes->isGenuinelyFree($totalPrice);
        $payable = $this->programmes->isOnlinePayable($paise);

        return response()->json([
            'status' => 'success',
            'checkout' => [
                'event' => $this->eventSummary($event),
                'persons' => $snapshot['persons'],
                'phone' => $data['phone'],
                'type' => $snapshot['type'],
                'location' => $snapshot['location'],
                'event_date' => $snapshot['event_date'],
                'amounts' => [
                    'unit_price' => $unitPrice,
                    'total' => $totalPrice,
                    'currency' => 'INR',
                ],
                'payable' => $payable,
                'free' => $free,
                'customer' => [
                    'name' => $user->name,
                    'email' => $user->email,
                ],
            ],
        ]);
    }

    public function order(Request $request, int $id): JsonResponse
    {
        $user = $this->customer($request);
        $event = $this->programmes->approvedEvent($id);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Programme not found.'], 404);
        }

        $data = $request->validate([
            'persons' => ['required', 'integer', 'min:1', 'max:20'],
            'phone' => ['required', 'string', 'regex:/^\d{10}$/'],
            'type' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
        ]);

        $eligibility = $this->programmes->eligibilityBlock($user, $event);
        if ($eligibility !== null) {
            return $eligibility;
        }

        if (! $this->payments->configured()) {
            return response()->json(['status' => 'error', 'message' => 'Payment gateway is not configured.'], 500);
        }

        try {
            $snapshot = $this->programmes->bookingSnapshot($event, $data);
        } catch (\InvalidArgumentException) {
            return $this->programmes->invalidTotalResponse();
        }
        $paise = $this->programmes->totalPaise((float) $snapshot['total_price']);

        if ($this->programmes->isGenuinelyFree((float) $snapshot['total_price'])) {
            return $this->confirmed($this->programmes->confirmFreeBooking($user, $event, $snapshot));
        }

        if (! $this->programmes->isOnlinePayable($paise)) {
            return response()->json([
                'status' => 'error',
                'message' => "This programme can't be booked online yet.",
            ], 422);
        }

        $capturedReview = \App\Models\CashfreePaymentOrder::query()
            ->where('user_id', $user->id)
            ->where('source', 'event_booking')
            ->whereIn('status', ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'])
            ->latest('id')
            ->first();
        if ($capturedReview) {
            $state = CashfreePaymentStatus::present($capturedReview->status);

            return response()->json([
                'status' => 'review',
                'can_pay' => false,
                'payment_label' => $state['label'],
                'message' => $state['message'],
            ], 409);
        }

        try {
            $merchantOrderId = CashfreeMerchantOrders::eventBooking((int) $user->id);
            $intent = [
                'source' => 'event_booking',
                'user_id' => $user->id,
                'event_id' => $event->id,
                'paise' => $paise,
                'persons' => $snapshot['persons'],
                'price' => $snapshot['price'],
                'total_price' => $snapshot['total_price'],
                'booking_data' => $snapshot,
            ];
            $order = $this->payments->cashfree()->createOrder(
                $merchantOrderId,
                $paise,
                [
                    'customer_id' => 'user_'.$user->id,
                    'customer_name' => (string) $user->name,
                    'customer_email' => (string) $user->email,
                    'customer_phone' => (string) $data['phone'],
                ],
                ['notify_url' => url('/webhooks/cashfree')],
                ['source' => 'event_booking', 'event_id' => (string) $event->id],
            );
            Cache::put($this->orderKey($merchantOrderId), $intent, now()->addMinutes(self::ORDER_TTL_MINUTES));
            $this->payments->rememberOrder($merchantOrderId, $intent, self::ORDER_TTL_MINUTES);
        } catch (\Throwable $e) {
            Log::error('Mobile programme booking: Cashfree order failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);

            return response()->json(['status' => 'error', 'message' => "We couldn't start the payment."], 502);
        }

        return response()->json([
            'status' => 'success',
            'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
            'order' => [
                'id' => $merchantOrderId,
                'amount' => $paise,
                'currency' => 'INR',
                'payment_session_id' => $order['payment_session_id'] ?? null,
                'cashfree_mode' => $this->payments->cashfreeCheckoutMode(),
            ],
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate(['cashfree_order_id' => ['required', 'string', 'max:64']]);
        $orderRef = $data['cashfree_order_id'];

        $existing = EventBooking::query()
            ->where('order_id', $orderRef)
            ->where('user_id', $user->id)
            ->where('payment_status', 'success')
            ->first();
        if ($existing) {
            return $this->confirmed($existing);
        }

        $intent = Cache::get($this->orderKey($orderRef)) ?? $this->payments->recallOrder($orderRef);
        if (! is_array($intent) || (int) ($intent['user_id'] ?? 0) !== (int) $user->id) {
            return response()->json(['status' => 'error', 'message' => 'This payment does not belong to your account.'], 403);
        }

        $result = app(CashfreePaymentReconciler::class)->reconcile($orderRef, ['user_id' => (int) $user->id]);
        if (($result['status'] ?? '') === 'finalized' && ! empty($result['record_id'])) {
            $booking = EventBooking::query()->whereKey($result['record_id'])->where('user_id', $user->id)->first();
            if ($booking) {
                Cache::forget($this->orderKey($orderRef));

                return $this->confirmed($booking, ! empty($result['already_confirmed']));
            }
        }

        $state = CashfreePaymentStatus::forMerchantOrder($orderRef);
        if (($result['status'] ?? '') === 'recovery_required' || ($state['code'] ?? '') === 'review') {
            return response()->json([
                'status' => 'review',
                'payment_state' => 'review',
                'can_pay' => false,
                'payment_label' => $state['label'],
                'message' => $state['message'],
            ], 409);
        }

        return response()->json([
            'status' => ($state['code'] ?? '') === 'pending' ? 'pending' : 'error',
            'payment_state' => $state['code'] ?? 'pending',
            'payment_label' => $state['label'] ?? 'Payment Pending',
            'can_pay' => (bool) ($state['can_pay'] ?? false),
            'message' => $result['message'] ?? $state['message'] ?? "We couldn't verify this payment.",
        ], ($result['status'] ?? '') === 'unpaid' ? 422 : 409);
    }

    public function paymentFailed(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'cashfree_order_id' => ['required', 'string', 'max:64'],
            'error_description' => ['nullable', 'string', 'max:500'],
        ]);
        $orderRef = $data['cashfree_order_id'];
        $intent = Cache::get($this->orderKey($orderRef)) ?? $this->payments->recallOrder($orderRef);
        if (! is_array($intent) || (int) ($intent['user_id'] ?? 0) !== (int) $user->id) {
            return response()->json(['status' => 'error', 'message' => 'Order not found.'], 404);
        }

        try {
            PaymentFailureLog::create([
                'user_id' => $user->id,
                'professional_id' => null,
                'booking_type' => 'event',
                'amount' => (int) ($intent['paise'] ?? 0),
                'razorpay_order_id' => $orderRef,
                'error_description' => $data['error_description'] ?? 'Customer cancelled checkout',
                'phone' => $intent['booking_data']['phone'] ?? null,
                'reference_id' => 'EVT-M-FAIL-'.time().'-'.$user->id,
                'booking_data' => json_encode($intent['booking_data'] ?? []),
            ]);
        } catch (\Throwable $e) {
            Log::error('Mobile programme: payment failure log failed', ['error' => $e->getMessage()]);
        }

        return response()->json(['status' => 'success']);
    }

    private function eventSummary(AllEvent $event): array
    {
        $detail = $event->eventDetails->first();

        return [
            'id' => $event->id,
            'heading' => $event->heading,
            'mini_heading' => $event->mini_heading,
            'date' => $event->date,
            'time' => $event->time,
            'mode' => $detail?->event_mode,
            'city' => $detail?->city,
            'starting_fees' => is_numeric($event->starting_fees) ? (float) $event->starting_fees : null,
        ];
    }

    private function bookingPayload(EventBooking $row): array
    {
        $event = $row->event;
        $detail = $event?->eventDetails?->first();
        $payment = CashfreePaymentStatus::present(null, $row->payment_status ?? 'pending');
        $eventDate = $row->event_date;
        $isUpcoming = $eventDate ? $eventDate->copy()->startOfDay()->gte(now()->startOfDay()) : true;

        return [
            'id' => $row->id,
            'booking_reference' => 'EVT-'.$row->id,
            'event_id' => $row->event_id,
            'event_name' => $row->event_name,
            'event_date' => optional($row->event_date)->format('Y-m-d'),
            'event_time' => $event?->time,
            'image_url' => $this->programmes->publicUrl($event?->card_image),
            'location' => $row->location,
            'type' => $row->type,
            'persons' => $row->persons,
            'phone' => $row->phone,
            'total_price' => $row->total_price !== null ? (float) $row->total_price : null,
            'currency' => 'INR',
            'payment_status' => $row->payment_status,
            'payment_label' => $payment['label'],
            'payment_tone' => in_array($row->payment_status, ['success', 'paid'], true) ? 'success' : 'warning',
            'order_id' => $row->order_id,
            'is_upcoming' => $isUpcoming,
            'meet_link' => filled($event?->meet_link) ? $event->meet_link : null,
            'mode' => $detail?->event_mode,
            'created_at' => optional($row->created_at)->toIso8601String(),
        ];
    }

    private function confirmed(EventBooking $booking, bool $already = false): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $already ? 'Booking already confirmed.' : 'Booking confirmed successfully!',
            'booking' => $this->bookingPayload($booking),
        ]);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(response()->json(['status' => 'error', 'message' => 'Please sign in with a customer account.'], 403));
        }
        Auth::guard('user')->setUser($user);

        return $user;
    }

    private function orderKey(string $orderId): string
    {
        return 'v1-programme-event-order:'.$orderId;
    }
}