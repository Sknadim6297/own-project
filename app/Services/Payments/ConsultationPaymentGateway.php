<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Errors\SignatureVerificationError;
use RuntimeException;

/**
 * Active consultation payment gateway (Cashfree for new online payments).
 * Razorpay helpers remain available only for legacy webhook / historical verification.
 */
class ConsultationPaymentGateway
{
    public const ORDER_CACHE_PREFIX = 'payment-order:';

    public function __construct(
        private readonly CashfreePaymentService $cashfree,
        private readonly RazorpayPaymentGuard $razorpayLegacy,
    ) {
    }

    public function driver(): string
    {
        return PaymentGatewaySupport::driver();
    }

    public function configured(): bool
    {
        return match ($this->driver()) {
            PaymentGatewaySupport::DRIVER_CASHFREE => $this->cashfree->configured(),
            MockConsultationGateway::NAME => true,
            PaymentGatewaySupport::DRIVER_RAZORPAY => $this->razorpayLegacy->configured(),
            default => false,
        };
    }

    public function isCashfree(): bool
    {
        return PaymentGatewaySupport::cashfreeSelected();
    }

    public function orderTtlMinutes(): int
    {
        return PaymentGatewaySupport::ORDER_TTL_MINUTES;
    }

    public function cashfreeCheckoutMode(): string
    {
        return PaymentGatewaySupport::cashfreeCheckoutMode();
    }

    public function cashfree(): CashfreePaymentService
    {
        return $this->cashfree;
    }

    /**
     * Legacy Razorpay checkout signature — only when driver is still razorpay.
     *
     * @param  array{razorpay_order_id: string, razorpay_payment_id: string, razorpay_signature: string}  $attributes
     */
    public function verifyRazorpayCheckoutSignature(array $attributes): void
    {
        $this->razorpayLegacy->verifyCheckoutSignature($attributes);
    }

    public function assertCashfreeCapturedOrderPayment(string $merchantOrderId, int $expectedPaise): void
    {
        $this->cashfree->capturedPaymentEvidence($merchantOrderId, $expectedPaise);
    }

    public function assertRazorpayCapturedOrderPayment(string $paymentId, string $orderId, int $expectedPaise): void
    {
        $this->razorpayLegacy->assertCapturedOrderPayment($paymentId, $orderId, $expectedPaise);
    }

  /**
     * @param  array<string, mixed>  $intent
     */
    public function rememberOrder(string $orderId, array $intent, ?int $ttlMinutes = null): void
    {
        $payload = $intent + ['gateway' => $this->driver()];
        Cache::put(
            self::ORDER_CACHE_PREFIX.$orderId,
            $payload,
            now()->addMinutes($ttlMinutes ?? PaymentGatewaySupport::ORDER_TTL_MINUTES)
        );
        app(CashfreeOrderStore::class)->remember($orderId, $payload);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recallOrder(string $orderId): ?array
    {
        $intent = Cache::get(self::ORDER_CACHE_PREFIX.$orderId);
        if (is_array($intent)) {
            return $intent;
        }

        $durable = app(CashfreeOrderStore::class)->recall($orderId);
        if (is_array($durable)) {
            return $durable;
        }

        return $this->razorpayLegacy->recallOrder($orderId);
    }

    public function forgetOrder(string $orderId): void
    {
        Cache::forget(self::ORDER_CACHE_PREFIX.$orderId);
        $this->razorpayLegacy->forgetOrder($orderId);
    }

    public function claimEventOnce(string $eventKey, int $ttlSeconds = 86400): bool
    {
        if ($eventKey === '') {
            return true;
        }

        $key = 'cashfree-webhook-event:'.$eventKey;
        if (Cache::has($key)) {
            return false;
        }

        Cache::put($key, true, $ttlSeconds);

        return true;
    }

    public function logRejected(string $context, array $meta = []): void
    {
        Log::warning('Payment rejected: '.$context, array_diff_key($meta, array_flip([
            'razorpay_signature',
            'signature',
            'secret',
            'x-webhook-signature',
        ])));
    }
}