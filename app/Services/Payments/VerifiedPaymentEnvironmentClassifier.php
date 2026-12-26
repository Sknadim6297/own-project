<?php

namespace App\Services\Payments;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\CashfreePaymentOrder;
use App\Models\ConsultationCheckoutIntent;
use App\Models\EventBooking;
use App\Models\ProfessionalPlanPurchase;
use Illuminate\Support\Facades\Schema;

class VerifiedPaymentEnvironmentClassifier
{
    /**
     * @param  array<string, mixed>|null  $intentSnapshot
     */
    public function fromIntentSnapshot(?array $intentSnapshot): ?string
    {
        if (! is_array($intentSnapshot)) {
            return null;
        }

        if (! empty($intentSnapshot['fixture'])) {
            return PaymentEnvironment::SANDBOX;
        }

        return PaymentEnvironment::fromGatewayEvidence(
            isset($intentSnapshot['gateway_environment']) ? (string) $intentSnapshot['gateway_environment'] : null,
            false
        );
    }

    public function fromMerchantOrderId(?string $merchantOrderId): ?string
    {
        if ($merchantOrderId === null || $merchantOrderId === '' || ! Schema::hasTable('cashfree_payment_orders')) {
            return null;
        }

        $order = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
        if (! $order) {
            return null;
        }

        if (filled($order->gateway_environment ?? null)) {
            $fromColumn = PaymentEnvironment::fromGatewayEvidence((string) $order->gateway_environment);
            if ($fromColumn !== null) {
                return $fromColumn;
            }
        }

        return $this->fromIntentSnapshot(is_array($order->intent_snapshot) ? $order->intent_snapshot : null);
    }

    public function fromCheckoutIntent(?ConsultationCheckoutIntent $intent): ?string
    {
        if (! $intent) {
            return null;
        }

        if ((bool) ($intent->is_mock_checkout ?? false)) {
            return PaymentEnvironment::MOCK;
        }

        return PaymentEnvironment::fromGatewayEvidence($intent->gateway_environment)
            ?? $this->fromMerchantOrderId($intent->gateway_merchant_order_id);
    }

    public function forBooking(Booking $booking, bool $preferStored = true): string
    {
        if ($preferStored && filled($booking->payment_environment) && in_array($booking->payment_environment, PaymentEnvironment::all(), true)) {
            return (string) $booking->payment_environment;
        }

        return $this->classifyBookingEvidence($booking);
    }

    public function classifyBookingEvidence(Booking $booking): string
    {
        if ((bool) $booking->is_mock_payment) {
            return PaymentEnvironment::MOCK;
        }

        $intent = null;
        if ($booking->consultation_checkout_intent_id && Schema::hasTable('consultation_checkout_intents')) {
            $intent = ConsultationCheckoutIntent::query()->find($booking->consultation_checkout_intent_id);
        }
        $fromIntent = $this->fromCheckoutIntent($intent);
        if ($fromIntent !== null) {
            return $fromIntent;
        }

        $fromOrder = $this->fromMerchantOrderId($booking->gateway_merchant_order_id ?? null);
        if ($fromOrder !== null) {
            return $fromOrder;
        }

        if ($this->hasCapturedPayment($booking)) {
            return PaymentEnvironment::UNKNOWN;
        }

        return PaymentEnvironment::UNKNOWN;
    }

    public function forAdditionalService(AdditionalService $service, bool $preferStored = true): string
    {
        if ($preferStored && filled($service->payment_environment) && in_array($service->payment_environment, PaymentEnvironment::all(), true)) {
            return (string) $service->payment_environment;
        }

        if ($service->payment_status !== 'paid') {
            return PaymentEnvironment::UNKNOWN;
        }

        $merchantOrderId = null;
        if (Schema::hasTable('cashfree_payment_orders')) {
            $merchantOrderId = CashfreePaymentOrder::query()
                ->where('source', 'additional_service')
                ->where('finalized_record_id', $service->id)
                ->orderByDesc('id')
                ->value('merchant_order_id');
        }

        $fromOrder = $this->fromMerchantOrderId($merchantOrderId);
        if ($fromOrder !== null) {
            return $fromOrder;
        }

        if (filled($service->payment_id) || strtolower((string) $service->payment_method) === PaymentGatewaySupport::DRIVER_RAZORPAY) {
            return PaymentEnvironment::UNKNOWN;
        }

        return PaymentEnvironment::UNKNOWN;
    }

    public function forEventBooking(EventBooking $booking, bool $preferStored = true): string
    {
        if ($preferStored && filled($booking->payment_environment) && in_array($booking->payment_environment, PaymentEnvironment::all(), true)) {
            return (string) $booking->payment_environment;
        }

        if (! in_array((string) $booking->payment_status, ['success', 'paid'], true)) {
            return PaymentEnvironment::UNKNOWN;
        }

        $fromOrder = $this->fromMerchantOrderId($booking->order_id ?? null);
        if ($fromOrder !== null) {
            return $fromOrder;
        }

        if (filled($booking->razorpay_payment_id) || filled($booking->payment_id ?? null)) {
            return PaymentEnvironment::UNKNOWN;
        }

        if (in_array((string) $booking->payment_status, ['success', 'paid'], true)) {
            return PaymentEnvironment::UNKNOWN;
        }

        return PaymentEnvironment::UNKNOWN;
    }

    public function forPlanPurchase(ProfessionalPlanPurchase $purchase, bool $preferStored = true): string
    {
        if ($preferStored && filled($purchase->payment_environment) && in_array($purchase->payment_environment, PaymentEnvironment::all(), true)) {
            return (string) $purchase->payment_environment;
        }

        if (strtolower((string) $purchase->payment_status) !== 'success') {
            return PaymentEnvironment::UNKNOWN;
        }

        $method = strtolower((string) $purchase->payment_method);

        if ($method === 'manual') {
            return PaymentEnvironment::LIVE;
        }

        if ($method === PaymentGatewaySupport::DRIVER_RAZORPAY) {
            return PaymentEnvironment::UNKNOWN;
        }

        if ($method === PaymentGatewaySupport::DRIVER_CASHFREE) {
            $fromOrder = $this->fromPlanCashfreeOrder((int) $purchase->id);
            if ($fromOrder !== null) {
                return $fromOrder;
            }

            return PaymentEnvironment::UNKNOWN;
        }

        return PaymentEnvironment::UNKNOWN;
    }

    private function fromPlanCashfreeOrder(int $purchaseId): ?string
    {
        if ($purchaseId < 1 || ! Schema::hasTable('cashfree_payment_orders')) {
            return null;
        }

        $order = CashfreePaymentOrder::query()
            ->where('source', 'professional_plan')
            ->where(function ($query) use ($purchaseId) {
                $query->where('finalized_record_id', $purchaseId)
                    ->orWhere('intent_snapshot->purchase_id', $purchaseId);
            })
            ->orderByDesc('id')
            ->first();

        if (! $order) {
            return null;
        }

        if (filled($order->gateway_environment ?? null)) {
            $fromColumn = PaymentEnvironment::fromGatewayEvidence((string) $order->gateway_environment);
            if ($fromColumn !== null) {
                return $fromColumn;
            }
        }

        return $this->fromIntentSnapshot(is_array($order->intent_snapshot) ? $order->intent_snapshot : null);
    }

    private function hasCapturedPayment(Booking $booking): bool
    {
        $status = strtolower((string) $booking->payment_status);

        return in_array($status, ['paid', 'success'], true)
            || strtolower((string) $booking->paid_status) === 'paid'
            || filled($booking->payment_id)
            || filled($booking->razorpay_payment_id);
    }
}