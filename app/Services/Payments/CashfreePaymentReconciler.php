<?php

namespace App\Services\Payments;

use App\Models\AdditionalService;
use App\Models\Admin;
use App\Models\AllEvent;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\CashfreePaymentOrder;
use App\Models\ConsultationCheckoutIntent;
use App\Models\EventBooking;
use App\Models\Professional;
use App\Models\ProfessionalPlanPurchase;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Models\ReRequestedService;
use App\Models\Service;
use App\Models\SubService;
use App\Models\User;
use App\Notifications\AdditionalServiceNotification;
use App\Services\Professional\ProfessionalPlanManager;
use App\Services\ReferAndEarn\CapturedPaymentEvidence;
use App\Support\Experts\ExpertEligibility;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CashfreePaymentReconciler
{
    public function __construct(
        private readonly CashfreePaymentService $cashfree,
        private readonly CashfreeOrderStore $orders,
        private readonly ConsultationCheckoutIntents $checkoutIntents,
        private readonly ProfessionalPlanManager $plans,
    ) {
    }

    /**
     * @param  array<string, mixed>  $owner
     * @return array{status: string, source?: string, record_id?: int|null, payment_id?: string|null, reason?: string, message?: string}
     */
    public function reconcile(string $merchantOrderId, array $owner = [], bool $force = false): array
    {
        $intent = $this->orders->recall($merchantOrderId);
        if (! is_array($intent)) {
            return ['status' => 'missing_intent', 'message' => 'No durable payment order was found.'];
        }

        if (! $this->ownerMatches($intent, $owner)) {
            return ['status' => 'ownership_mismatch', 'message' => 'This payment does not belong to the current account.'];
        }

        $durableOrder = Schema::hasTable('cashfree_payment_orders')
            ? CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first()
            : null;
        if (! $force && $durableOrder && CashfreeRecoveryService::heldFromAutomaticRetry($durableOrder)) {
            return [
                'status' => 'recovery_required',
                'payment_id' => $durableOrder->gateway_payment_id,
                'reason' => (string) ($durableOrder->recovery_reason ?: $durableOrder->status),
                'message' => 'Payment was received. Your booking is under review. Please do not pay again.',
            ];
        }

        $existing = $this->existingFinalizedRecord($merchantOrderId, $intent);
        if ($existing) {
            $this->orders->markFinalized($merchantOrderId, (string) ($existing['payment_id'] ?? ''), $existing['record_id']);
            $this->provisionExistingConsultation((int) $existing['record_id'], (string) ($intent['source'] ?? ''), $merchantOrderId);

            return [
                'status' => 'finalized',
                'source' => (string) ($intent['source'] ?? ''),
                'record_id' => $existing['record_id'],
                'payment_id' => $existing['payment_id'],
                'already_confirmed' => true,
            ];
        }

        $expectedPaise = (int) ($intent['paise'] ?? 0);
        try {
            $evidence = $this->captureEvidence($merchantOrderId, $expectedPaise, $intent);
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'mismatch') || str_contains($message, 'incomplete')) {
                $this->ensureDurableOrder($merchantOrderId, $intent);
                $this->orders->markRecovery($merchantOrderId, '', 'validation_mismatch', $message);

                return [
                    'status' => 'recovery_required',
                    'reason' => 'validation_mismatch',
                    'message' => 'Payment evidence did not match this order. A duplicate record was not created.',
                ];
            }

            return ['status' => 'unpaid', 'message' => $message];
        }

        $this->ensureDurableOrder($merchantOrderId, $intent);
        $this->orders->markCaptured($merchantOrderId, $evidence->paymentId);
        $durableConsultation = $this->checkoutIntents->intentByOrderReference($merchantOrderId);
        if ($durableConsultation) {
            $this->checkoutIntents->markCaptured(
                $merchantOrderId,
                $evidence->paymentId,
                (int) $durableConsultation->expected_amount_paise
            );
        }

        $lock = Cache::lock('cashfree-finalize:'.$merchantOrderId, 30);
        if (! $lock->get()) {
            return ['status' => 'busy', 'message' => 'This payment is already being confirmed. Please wait a moment.'];
        }

        try {
            $existing = $this->existingFinalizedRecord($merchantOrderId, $intent);
            if ($existing) {
                $this->orders->markFinalized($merchantOrderId, $evidence->paymentId, $existing['record_id']);
                $this->provisionExistingConsultation((int) $existing['record_id'], (string) ($intent['source'] ?? ''), $merchantOrderId);

                return [
                    'status' => 'finalized',
                    'source' => (string) ($intent['source'] ?? ''),
                    'record_id' => $existing['record_id'],
                    'payment_id' => $evidence->paymentId,
                    'already_confirmed' => true,
                ];
            }

            $recordId = $this->finalizeCaptured($merchantOrderId, $intent, $evidence->paymentId);
            $this->orders->markFinalized($merchantOrderId, $evidence->paymentId, $recordId);

            return [
                'status' => 'finalized',
                'source' => (string) ($intent['source'] ?? ''),
                'record_id' => $recordId,
                'payment_id' => $evidence->paymentId,
                'already_confirmed' => false,
            ];
        } catch (RuntimeException $e) {
            $existing = $this->existingFinalizedRecord($merchantOrderId, $intent);
            if ($existing) {
                $this->orders->markFinalized($merchantOrderId, $evidence->paymentId, $existing['record_id']);
                $this->provisionExistingConsultation((int) $existing['record_id'], (string) ($intent['source'] ?? ''), $merchantOrderId);

                return [
                    'status' => 'finalized',
                    'source' => (string) ($intent['source'] ?? ''),
                    'record_id' => $existing['record_id'],
                    'payment_id' => $existing['payment_id'] ?: $evidence->paymentId,
                    'already_confirmed' => true,
                ];
            }
            $this->orders->markRecovery($merchantOrderId, $evidence->paymentId, $e->getMessage(), $e->getMessage());
            Log::error('Cashfree captured payment needs recovery', [
                'order_id' => $merchantOrderId,
                'payment_id' => $evidence->paymentId,
                'reason' => $e->getMessage(),
            ]);

            return [
                'status' => 'recovery_required',
                'payment_id' => $evidence->paymentId,
                'reason' => $e->getMessage(),
                'message' => 'Payment was captured and needs support review. A duplicate record was not created.',
            ];
        } catch (\Throwable $e) {
            $existing = $this->existingFinalizedRecord($merchantOrderId, $intent);
            if ($existing) {
                $this->orders->markFinalized($merchantOrderId, $evidence->paymentId, $existing['record_id']);

                return [
                    'status' => 'finalized',
                    'source' => (string) ($intent['source'] ?? ''),
                    'record_id' => $existing['record_id'],
                    'payment_id' => $existing['payment_id'] ?: $evidence->paymentId,
                    'already_confirmed' => true,
                ];
            }
            $this->orders->markRecovery($merchantOrderId, $evidence->paymentId, 'finalization_failed', $e->getMessage());
            Log::error('Cashfree captured payment needs recovery', [
                'order_id' => $merchantOrderId,
                'payment_id' => $evidence->paymentId,
                'reason' => $e->getMessage(),
            ]);

            return [
                'status' => 'recovery_required',
                'payment_id' => $evidence->paymentId,
                'reason' => 'finalization_failed',
                'message' => 'Payment was captured and needs support review. A duplicate record was not created.',
            ];
        } finally {
            $lock->release();
        }
    }

    public function alreadyFinalized(string $merchantOrderId): bool
    {
        $intent = $this->orders->recall($merchantOrderId);
        if (! is_array($intent)) {
            return false;
        }

        return $this->existingFinalizedRecord($merchantOrderId, $intent) !== null;
    }

    public function reconcileOpenOrders(int $limit = 50): array
    {
        $summary = ['checked' => 0, 'finalized' => 0, 'unpaid' => 0, 'recovery' => 0];
        $seen = [];
        if (! Schema::hasTable('cashfree_payment_orders')) {
            return $summary;
        }

        $orders = CashfreePaymentOrder::query()
            ->whereIn('status', ['open', 'captured', 'recovery_required'])
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($orders as $order) {
            $seen[$order->merchant_order_id] = true;
            if (CashfreeRecoveryService::heldFromAutomaticRetry($order)) {
                $summary['recovery']++;
                continue;
            }
            $summary['checked']++;
            $result = $this->reconcile($order->merchant_order_id);
            $status = $result['status'] ?? '';
            if ($status === 'finalized') {
                $summary['finalized']++;
            } elseif ($status === 'unpaid' || $status === 'missing_intent') {
                $summary['unpaid']++;
            } else {
                $summary['recovery']++;
            }
        }

        $consultations = ConsultationCheckoutIntent::query()
            ->where('payment_gateway', PaymentGatewaySupport::DRIVER_CASHFREE)
            ->whereIn('status', ['open', 'captured_unconfirmed'])
            ->whereNotNull('gateway_merchant_order_id')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($consultations as $intent) {
            $merchantOrderId = (string) $intent->gateway_merchant_order_id;
            if (isset($seen[$merchantOrderId])) {
                continue;
            }
            $durable = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
            if ($durable && ($durable->status === 'finalized' || CashfreeRecoveryService::heldFromAutomaticRetry($durable))) {
                continue;
            }
            $seen[$merchantOrderId] = true;
            $summary['checked']++;
            $result = $this->reconcile($merchantOrderId);
            $status = $result['status'] ?? '';
            if ($status === 'finalized') {
                $summary['finalized']++;
            } elseif ($status === 'unpaid' || $status === 'missing_intent') {
                $summary['unpaid']++;
            } else {
                $summary['recovery']++;
            }
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $intent
     * @param  array<string, mixed>  $owner
     */
    private function ownerMatches(array $intent, array $owner): bool
    {
        if ($owner === []) {
            return true;
        }
        if (isset($owner['user_id']) && (int) ($intent['user_id'] ?? 0) !== (int) $owner['user_id']) {
            return false;
        }
        if (isset($owner['professional_id']) && (int) ($intent['professional_id'] ?? 0) !== (int) $owner['professional_id']) {
            return false;
        }
        if (isset($owner['additional_service_id']) && (int) ($intent['additional_service_id'] ?? 0) !== (int) $owner['additional_service_id']) {
            return false;
        }
        if (isset($owner['re_requested_service_id']) && (int) ($intent['re_requested_service_id'] ?? 0) !== (int) $owner['re_requested_service_id']) {
            return false;
        }
        if (isset($owner['purchase_id']) && (int) ($intent['purchase_id'] ?? 0) !== (int) $owner['purchase_id']) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array{record_id: int, payment_id: string}|null
     */
    private function existingFinalizedRecord(string $merchantOrderId, array $intent): ?array
    {
        $source = (string) ($intent['source'] ?? '');

        if (in_array($source, ['web_consultation', 'mobile_consultation', 'admin_booking'], true) || str_starts_with($merchantOrderId, 'yci_') || str_starts_with($merchantOrderId, 'ymb_') || str_starts_with($merchantOrderId, 'yab_')) {
            $booking = Booking::query()
                ->where('gateway_merchant_order_id', $merchantOrderId)
                ->where('payment_status', 'paid')
                ->first();
            if ($booking) {
                return ['record_id' => (int) $booking->id, 'payment_id' => (string) $booking->payment_id];
            }
        }

        if ($source === 'event_booking' || str_starts_with($merchantOrderId, 'yev_')) {
            $booking = EventBooking::query()->where('order_id', $merchantOrderId)->first();
            if ($booking) {
                return ['record_id' => (int) $booking->id, 'payment_id' => (string) $booking->razorpay_payment_id];
            }
        }

        if ($source === 'additional_service' || str_starts_with($merchantOrderId, 'yas_')) {
            $service = AdditionalService::query()->whereKey((int) ($intent['additional_service_id'] ?? 0))->first();
            if ($service && $service->payment_status === 'paid' && $service->payment_id) {
                return ['record_id' => (int) $service->id, 'payment_id' => (string) $service->payment_id];
            }
        }

        if ($source === 're_requested_service' || str_starts_with($merchantOrderId, 'yrr_')) {
            $service = ReRequestedService::query()->whereKey((int) ($intent['re_requested_service_id'] ?? 0))->first();
            if ($service && $service->payment_status === 'paid' && $service->payment_id && $service->payment_id !== $merchantOrderId) {
                return ['record_id' => (int) $service->id, 'payment_id' => (string) $service->payment_id];
            }
        }

        if ($source === 'professional_plan' || str_starts_with($merchantOrderId, 'ypp_')) {
            $purchase = ProfessionalPlanPurchase::query()->whereKey((int) ($intent['purchase_id'] ?? 0))->first();
            if ($purchase && $purchase->payment_status === 'success' && $purchase->payment_id) {
                return ['record_id' => (int) $purchase->id, 'payment_id' => (string) $purchase->payment_id];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizeCaptured(string $merchantOrderId, array $intent, string $paymentId): int
    {
        $source = (string) ($intent['source'] ?? '');
        if ($source === '' && str_starts_with($merchantOrderId, 'yci_')) {
            $source = 'web_consultation';
        }

        return match ($source) {
            'web_consultation' => $this->finalizeConsultation($merchantOrderId, $intent, $paymentId, false),
            'mobile_consultation' => $this->finalizeConsultation($merchantOrderId, $intent, $paymentId, true),
            'admin_booking' => $this->finalizeAdminBooking($merchantOrderId, $intent, $paymentId),
            'event_booking' => $this->finalizeEventBooking($merchantOrderId, $intent, $paymentId),
            'additional_service' => $this->finalizeAdditionalService($intent, $paymentId),
            're_requested_service' => $this->finalizeReRequested($intent, $paymentId),
            'professional_plan' => $this->finalizePlan($intent, $paymentId),
            default => throw new RuntimeException('unknown_source'),
        };
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizeConsultation(string $merchantOrderId, array $intent, string $paymentId, bool $mobile): int
    {
        $user = User::query()->find((int) ($intent['user_id'] ?? 0));
        if (! $user) {
            throw new RuntimeException('missing_customer');
        }

        $bookingData = $mobile
            ? [
                'professional_id' => $intent['professional_id'] ?? null,
                'plan_type' => $intent['plan_type'] ?? null,
                'bookings' => $intent['bookings'] ?? [],
                'total_amount' => $intent['amounts']['total'] ?? null,
            ]
            : (array) ($intent['booking_data'] ?? []);
        if ($bookingData === [] || empty($bookingData['bookings']) || empty($bookingData['professional_id'])) {
            $durable = $this->checkoutIntents->intentByOrderReference($merchantOrderId);
            $quote = is_array($durable?->quote_snapshot) ? $durable->quote_snapshot : [];
            $bookingData = (array) ($quote['booking_data'] ?? $bookingData);
            $intent['gst_details'] = $quote['gst_details'] ?? ($intent['gst_details'] ?? []);
            $intent['phone'] = $quote['phone'] ?? ($intent['phone'] ?? null);
        }

        $professional = Professional::query()->find((int) ($bookingData['professional_id'] ?? 0));
        if (! $professional || $professional->status !== 'accepted' || ! $professional->active) {
            throw new RuntimeException('expert_unavailable');
        }
        if (app(ExpertEligibility::class)->bookingBlockReason($professional) !== null) {
            throw new RuntimeException('consultation_unavailable');
        }

        BookingTimedate::assertSlotsAvailableForProfessional(
            (int) $professional->id,
            $bookingData['bookings']
        );

        $gst = $mobile ? (array) ($intent['amounts'] ?? []) : (array) ($intent['gst_details'] ?? []);
        $amounts = $mobile ? (array) ($intent['amounts'] ?? []) : [];
        $serviceName = $intent['service_name'] ?? null;
        if (! $serviceName) {
            $professionalService = ProfessionalService::with('service')->where('professional_id', $professional->id)->first();
            $serviceName = $professionalService?->service?->name ?? $professionalService?->service_name ?? 'N/A';
        }

        $booking = DB::transaction(function () use ($user, $professional, $bookingData, $gst, $amounts, $intent, $merchantOrderId, $paymentId, $mobile, $serviceName) {
            Professional::query()->whereKey($professional->id)->lockForUpdate()->firstOrFail();
            BookingTimedate::assertSlotsAvailableForProfessional(
                (int) $professional->id,
                $bookingData['bookings']
            );

            $first = Carbon::parse($bookingData['bookings'][0]['date']);
            $booking = new Booking();
            $booking->user_id = $user->id;
            $booking->professional_id = $professional->id;
            $booking->plan_type = $bookingData['plan_type'] ?? ($intent['plan_type'] ?? null);
            $booking->customer_phone = $intent['phone'] ?? $user->phone;
            $booking->service_name = $serviceName;
            $booking->session_type = 'online';
            $booking->customer_name = $user->name;
            $booking->customer_email = $user->email;
            $booking->amount = $mobile ? ($amounts['total'] ?? 0) : ($gst['total_with_gst'] ?? ($bookingData['total_amount'] ?? 0));
            $booking->base_amount = $mobile ? ($amounts['base_amount'] ?? $booking->amount) : ($gst['base_amount'] ?? $booking->amount);
            $booking->cgst_amount = $mobile ? ($amounts['cgst'] ?? 0) : ($gst['cgst'] ?? 0);
            $booking->sgst_amount = $mobile ? ($amounts['sgst'] ?? 0) : ($gst['sgst'] ?? 0);
            $booking->igst_amount = $mobile ? ($amounts['igst'] ?? 0) : ($gst['igst'] ?? 0);
            $booking->payment_id = $paymentId;
            $booking->payment_status = 'paid';
            $booking->paid_status = 'paid';
            $booking->payment_gateway = PaymentGatewaySupport::DRIVER_CASHFREE;
            $booking->gateway_merchant_order_id = $merchantOrderId;
            $booking->is_sandbox_payment = PaymentGatewaySupport::isSandboxEnvironment();
            $booking->month = $first->format('M');
            $booking->booking_date = $first->format('Y-m-d');
            $booking->days = json_encode(array_map(fn ($b) => Carbon::parse($b['date'])->day, $bookingData['bookings']));
            $booking->time_slot = json_encode(array_column($bookingData['bookings'], 'time_slot'));
            $booking->status = 'pending';
            if (! empty($bookingData['sub_service_id'])) {
                $booking->sub_service_id = $bookingData['sub_service_id'];
            }
            if (! empty($bookingData['sub_service_name'])) {
                $booking->sub_service_name = $bookingData['sub_service_name'];
            }

            $existingPaid = Booking::query()
                ->where('gateway_merchant_order_id', $merchantOrderId)
                ->where('payment_status', 'paid')
                ->lockForUpdate()
                ->first();
            if ($existingPaid) {
                $rate = app(\App\Services\Booking\SessionPlanPurchaseService::class)->rateForBooking(
                    $existingPaid,
                    isset($bookingData['rate_id']) ? (int) $bookingData['rate_id'] : (int) ($intent['rate_id'] ?? 0)
                );
                app(\App\Services\Booking\SessionPlanPurchaseService::class)->attachPaidFirstSession(
                    $existingPaid,
                    $rate,
                    count($bookingData['bookings']),
                    [
                        'payment_reference' => $merchantOrderId,
                        'merchant_order_id' => $merchantOrderId,
                        'payment_id' => $paymentId,
                        'paid_amount' => $existingPaid->amount,
                        'is_sandbox' => (bool) $existingPaid->is_sandbox_payment,
                        'consultation_checkout_intent_id' => $existingPaid->consultation_checkout_intent_id,
                    ]
                );

                return $existingPaid;
            }

            $durable = $this->checkoutIntents->intentByOrderReference($merchantOrderId);
            if ($durable) {
                $this->checkoutIntents->markCaptured($merchantOrderId, $paymentId, (int) $durable->expected_amount_paise);
                $booking->consultation_checkout_intent_id = $durable->id;
                $booking->cashfree_cf_order_id = $durable->cashfree_cf_order_id;
            }
            $booking->save();
            $this->recordBookingEnvironment($booking, $merchantOrderId);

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
                isset($bookingData['rate_id']) ? (int) $bookingData['rate_id'] : (int) ($intent['rate_id'] ?? 0)
            );
            app(\App\Services\Booking\SessionPlanPurchaseService::class)->attachPaidFirstSession(
                $booking,
                $rate,
                count($bookingData['bookings']),
                [
                    'payment_reference' => $merchantOrderId,
                    'merchant_order_id' => $merchantOrderId,
                    'payment_id' => $paymentId,
                    'paid_amount' => $booking->amount,
                    'is_sandbox' => (bool) $booking->is_sandbox_payment,
                    'consultation_checkout_intent_id' => $booking->consultation_checkout_intent_id,
                ]
            );

            return $booking;
        }, 3);

        $this->checkoutIntents->markConfirmed($merchantOrderId, $paymentId);

        try {
            app(\App\Services\Meetings\MeetingSessionService::class)->provisionBooking($booking->fresh('timedates'), false);
        } catch (\Throwable $e) {
            Log::error('Cashfree consultation meeting provisioning failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }

        if (! PaymentGatewaySupport::isSandboxEnvironment()) {
            app(\App\Services\Booking\BookingConfirmationMailer::class)->send($booking->fresh(['timedates', 'professional']));
        }

        return (int) $booking->id;
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizeAdminBooking(string $merchantOrderId, array $intent, string $paymentId): int
    {
        $customer = User::query()->find((int) ($intent['user_id'] ?? 0));
        $professional = Professional::query()->find((int) ($intent['professional_id'] ?? 0));
        $rate = Rate::query()->find((int) ($intent['session_id'] ?? 0));
        $service = Service::query()->find((int) ($intent['service_id'] ?? 0));
        $subService = ! empty($intent['sub_service_id']) ? SubService::query()->find((int) $intent['sub_service_id']) : null;
        $slots = (array) ($intent['datetime_selections'] ?? []);
        $gst = (array) ($intent['gst_details'] ?? []);
        if (! $customer || ! $professional || ! $rate || ! $service || $slots === []) {
            throw new RuntimeException('missing_admin_booking_snapshot');
        }

        BookingTimedate::assertSlotsAvailableForProfessional((int) $professional->id, $slots);

        $bookingId = (int) DB::transaction(function () use ($customer, $professional, $rate, $service, $subService, $slots, $gst, $merchantOrderId, $paymentId) {
            $existing = Booking::query()
                ->where('gateway_merchant_order_id', $merchantOrderId)
                ->where('payment_status', 'paid')
                ->lockForUpdate()
                ->first();
            if ($existing) {
                app(\App\Services\Booking\SessionPlanPurchaseService::class)->attachPaidFirstSession(
                    $existing,
                    $rate,
                    count($slots),
                    [
                        'payment_reference' => $merchantOrderId,
                        'merchant_order_id' => $merchantOrderId,
                        'payment_id' => $paymentId,
                        'paid_amount' => $existing->amount,
                        'is_sandbox' => (bool) $existing->is_sandbox_payment,
                    ]
                );

                return $existing->id;
            }

            Professional::query()->whereKey($professional->id)->lockForUpdate()->firstOrFail();
            BookingTimedate::assertSlotsAvailableForProfessional((int) $professional->id, $slots);

            $first = Carbon::parse($slots[0]['date']);
            $booking = Booking::create([
                'user_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'sub_service_id' => $subService?->id,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'customer_phone' => $customer->phone ?? '',
                'service_name' => $service->name,
                'sub_service_name' => $subService?->name,
                'session_type' => $rate->session_type,
                'plan_type' => $rate->session_type,
                'amount' => $gst['total_with_gst'] ?? $rate->final_rate,
                'base_amount' => $gst['base_amount'] ?? $rate->final_rate,
                'cgst_amount' => $gst['cgst'] ?? 0,
                'sgst_amount' => $gst['sgst'] ?? 0,
                'igst_amount' => $gst['igst'] ?? 0,
                'payment_status' => 'paid',
                'paid_status' => 'paid',
                'payment_id' => $paymentId,
                'booking_date' => $first->format('Y-m-d'),
                'booking_time' => $slots[0]['time_slot'] ?? '09:00',
                'month' => $first->format('M'),
                'days' => json_encode(array_map(fn ($b) => Carbon::parse($b['date'])->day, $slots)),
                'time_slot' => json_encode(array_column($slots, 'time_slot')),
                'status' => 'pending',
                'created_by' => 'admin',
            ]);
            $booking->payment_gateway = PaymentGatewaySupport::DRIVER_CASHFREE;
            $booking->gateway_merchant_order_id = $merchantOrderId;
            $booking->is_sandbox_payment = PaymentGatewaySupport::isSandboxEnvironment();
            $booking->save();
            $this->recordBookingEnvironment($booking, $merchantOrderId);

            foreach ($slots as $slot) {
                BookingTimedate::create([
                    'booking_id' => $booking->id,
                    'date' => $slot['date'],
                    'time_slot' => $slot['time_slot'],
                    'status' => 'pending',
                ]);
            }

            app(\App\Services\Booking\SessionPlanPurchaseService::class)->attachPaidFirstSession(
                $booking,
                $rate,
                count($slots),
                [
                    'payment_reference' => $merchantOrderId,
                    'merchant_order_id' => $merchantOrderId,
                    'payment_id' => $paymentId,
                    'paid_amount' => $booking->amount,
                    'is_sandbox' => (bool) $booking->is_sandbox_payment,
                ]
            );

            return $booking->id;
        }, 3);

        try {
            $booking = Booking::query()->with(['timedates', 'professional'])->find($bookingId);
            if ($booking) {
                app(\App\Services\Meetings\MeetingSessionService::class)->provisionBooking($booking, false);
                if (! PaymentGatewaySupport::isSandboxEnvironment()) {
                    app(\App\Services\Booking\BookingConfirmationMailer::class)->send($booking->fresh(['timedates', 'professional']));
                }
            }
        } catch (\Throwable $e) {
            Log::error('Cashfree admin booking meeting provisioning failed', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
            ]);
        }

        return $bookingId;
    }

    private function provisionExistingConsultation(int $recordId, string $source, string $merchantOrderId): void
    {
        if ($source === '' && str_starts_with($merchantOrderId, 'yci_')) {
            $source = 'web_consultation';
        }
        if ($source === '' && str_starts_with($merchantOrderId, 'ymb_')) {
            $source = 'mobile_consultation';
        }
        if ($source === '' && str_starts_with($merchantOrderId, 'yab_')) {
            $source = 'admin_booking';
        }
        if (! in_array($source, ['web_consultation', 'mobile_consultation', 'admin_booking'], true) || $recordId < 1) {
            return;
        }

        try {
            $booking = Booking::query()->with(['timedates', 'professional'])->find($recordId);
            if ($booking) {
                app(\App\Services\Meetings\MeetingSessionService::class)->provisionBooking($booking, false);
            }
        } catch (\Throwable $e) {
            Log::error('Cashfree consultation meeting retry provisioning failed', [
                'booking_id' => $recordId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizeEventBooking(string $merchantOrderId, array $intent, string $paymentId): int
    {
        $bookingData = (array) ($intent['booking_data'] ?? []);
        $userId = (int) ($intent['user_id'] ?? 0);
        if ($userId < 1 || $bookingData === []) {
            throw new RuntimeException('missing_event_booking_snapshot');
        }

        $eventDate = (string) ($bookingData['event_date'] ?? now()->format('Y-m-d'));
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $eventDate, $matches)) {
            $eventDate = $matches[3].'-'.$matches[2].'-'.$matches[1];
        } elseif (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)) {
            try {
                $eventDate = Carbon::createFromFormat('d-m-Y', $eventDate)->format('Y-m-d');
            } catch (\Throwable) {
                $eventDate = now()->format('Y-m-d');
            }
        }

        $eventId = (int) ($bookingData['event_id'] ?? $intent['event_id'] ?? 0);
        $event = $eventId > 0 ? AllEvent::query()->find($eventId) : null;

        return (int) DB::transaction(function () use ($userId, $event, $bookingData, $eventDate, $merchantOrderId, $paymentId) {
            $existing = EventBooking::query()->where('order_id', $merchantOrderId)->lockForUpdate()->first();
            if ($existing) {
                return $existing->id;
            }

            $booking = new EventBooking();
            $booking->user_id = $userId;
            $booking->event_id = $event?->id;
            $booking->event_name = $bookingData['event_name'] ?? '';
            $booking->event_date = $eventDate;
            $booking->location = $bookingData['location'] ?? '';
            $booking->type = $bookingData['type'] ?? '';
            $booking->persons = $bookingData['persons'] ?? 1;
            $booking->phone = $bookingData['phone'] ?? '';
            $booking->price = $bookingData['price'] ?? 0;
            $booking->total_price = $bookingData['total_price'] ?? 0;
            $booking->payment_status = 'success';
            $booking->order_id = $merchantOrderId;
            $booking->razorpay_payment_id = $paymentId;
            $booking->save();
            app(PaymentEnvironmentRecorder::class)->recordEventBooking(
                $booking,
                app(VerifiedPaymentEnvironmentClassifier::class)->forEventBooking($booking)
            );

            return $booking->id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizeAdditionalService(array $intent, string $paymentId): int
    {
        return (int) DB::transaction(function () use ($intent, $paymentId) {
            $service = AdditionalService::query()->lockForUpdate()->find((int) ($intent['additional_service_id'] ?? 0));
            if (! $service) {
                throw new RuntimeException('missing_additional_service');
            }
            if ((int) $service->user_id !== (int) ($intent['user_id'] ?? 0)) {
                throw new RuntimeException('ownership_mismatch');
            }
            if ($service->payment_status === 'paid') {
                return $service->id;
            }

            if ($service->admin_status !== 'approved') {
                throw new RuntimeException('additional_service_not_admin_approved');
            }

            $service->update([
                'payment_status' => 'paid',
                'payment_id' => $paymentId,
                'user_status' => 'paid',
            ]);

            $service->refresh();
            $environment = app(VerifiedPaymentEnvironmentClassifier::class)->fromIntentSnapshot($intent)
                ?? PaymentEnvironment::UNKNOWN;
            app(PaymentEnvironmentRecorder::class)->recordAdditionalService($service, $environment);

            if (PaymentEnvironment::isLiveFinancial($environment) && ! $service->earnings_calculated_at) {
                $finalPrice = $service->final_price;
                $commission = $finalPrice * 0.10;
                $service->update([
                    'platform_commission' => $commission,
                    'professional_percentage_amount' => $finalPrice - $commission,
                    'professional_final_amount' => $finalPrice - $commission,
                    'earnings_calculated_at' => now(),
                ]);
            }
            if (PaymentEnvironment::isLiveFinancial($environment)) {
                $service->professional?->notify(new AdditionalServiceNotification($service, 'payment_successful'));
                foreach (Admin::all() as $admin) {
                    $admin->notify(new AdditionalServiceNotification($service, 'payment_successful'));
                }
            }

            return $service->id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizeReRequested(array $intent, string $paymentId): int
    {
        return (int) DB::transaction(function () use ($intent, $paymentId) {
            $service = ReRequestedService::query()->lockForUpdate()->find((int) ($intent['re_requested_service_id'] ?? 0));
            if (! $service) {
                throw new RuntimeException('missing_re_requested_service');
            }
            if ((int) $service->customer_id !== (int) ($intent['user_id'] ?? 0)) {
                throw new RuntimeException('ownership_mismatch');
            }
            if ($service->payment_status === 'paid') {
                return $service->id;
            }

            $service->update([
                'status' => 'customer_paid',
                'payment_status' => 'paid',
                'payment_id' => $paymentId,
                'payment_completed_at' => now(),
            ]);

            return $service->id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function finalizePlan(array $intent, string $paymentId): int
    {
        return (int) DB::transaction(function () use ($intent, $paymentId) {
            $purchase = ProfessionalPlanPurchase::query()
                ->with('plan')
                ->lockForUpdate()
                ->find((int) ($intent['purchase_id'] ?? 0));
            if (! $purchase) {
                throw new RuntimeException('missing_plan_purchase');
            }
            if ((int) $purchase->professional_id !== (int) ($intent['professional_id'] ?? 0)) {
                throw new RuntimeException('ownership_mismatch');
            }
            if ($purchase->payment_status !== 'success') {
                $this->plans->activatePaidPurchase($purchase, $paymentId);
            }

            return $purchase->id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function captureEvidence(string $merchantOrderId, int $expectedPaise, array $intent): CapturedPaymentEvidence
    {
        if (! empty($intent['fixture'])
            && PaymentGatewaySupport::isSandboxEnvironment()
            && app()->environment(['local', 'testing'])) {
            $paymentId = (string) ($intent['fixture_payment_id'] ?? '');
            if ($paymentId === '' || $expectedPaise < 1) {
                throw new RuntimeException('Payment evidence is incomplete.');
            }

            return CapturedPaymentEvidence::fromGateway($paymentId, $merchantOrderId, $expectedPaise, 'INR', time());
        }

        return $this->cashfree->capturedPaymentEvidence($merchantOrderId, $expectedPaise);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function ensureDurableOrder(string $merchantOrderId, array $intent): void
    {
        $this->orders->remember($merchantOrderId, $intent);
    }

    private function recordBookingEnvironment(Booking $booking, string $merchantOrderId): void
    {
        $booking->refresh();
        $environment = app(VerifiedPaymentEnvironmentClassifier::class)->forBooking($booking);
        if ($environment === PaymentEnvironment::UNKNOWN) {
            $fromOrder = app(VerifiedPaymentEnvironmentClassifier::class)->fromMerchantOrderId($merchantOrderId);
            if ($fromOrder !== null) {
                $environment = $fromOrder;
            }
        }
        app(PaymentEnvironmentRecorder::class)->recordBooking($booking, $environment);
    }
}
