<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;
use Razorpay\Api\Errors\SignatureVerificationError;
use RuntimeException;

/**
 * Shared Razorpay verification helpers for website, admin and mobile checkout.
 * Never treats a browser redirect alone as proof of payment.
 */
class RazorpayPaymentGuard
{
    public const ORDER_CACHE_PREFIX = 'razorpay-order:';

    public const ORDER_TTL_MINUTES = 120;

    public function configured(): bool
    {
        return (bool) config('services.razorpay.key') && (bool) config('services.razorpay.secret');
    }

    public function api(): Api
    {
        if (! $this->configured()) {
            throw new RuntimeException('Razorpay is not configured.');
        }

        return new Api(config('services.razorpay.key'), config('services.razorpay.secret'));
    }

    /**
     * @param  array{razorpay_order_id: string, razorpay_payment_id: string, razorpay_signature: string}  $attributes
     */
    public function verifyCheckoutSignature(array $attributes): void
    {
        $this->api()->utility->verifyPaymentSignature([
            'razorpay_order_id' => (string) $attributes['razorpay_order_id'],
            'razorpay_payment_id' => (string) $attributes['razorpay_payment_id'],
            'razorpay_signature' => (string) $attributes['razorpay_signature'],
        ]);
    }

    /**
     * Confirm the captured Razorpay payment amount/currency match the server order.
     */
    public function assertCapturedAmount(string $paymentId, int $expectedPaise, string $currency = 'INR'): void
    {
        $payment = $this->api()->payment->fetch($paymentId);
        $paid = (int) ($payment['amount'] ?? 0);
        $paidCurrency = strtoupper((string) ($payment['currency'] ?? ''));
        $status = strtolower((string) ($payment['status'] ?? ''));

        if ($paidCurrency !== strtoupper($currency)) {
            throw new RuntimeException('Payment currency mismatch.');
        }

        if ($paid !== $expectedPaise) {
            throw new RuntimeException('Payment amount mismatch.');
        }

        if (! in_array($status, ['captured', 'authorized'], true)) {
            throw new RuntimeException('Payment is not captured.');
        }
    }

    /** Strict consultation checkout proof: status must be captured and order-bound. */
    public function assertCapturedOrderPayment(string $paymentId, string $orderId, int $expectedPaise): void
    {
        $this->capturedPaymentEvidence($paymentId, $orderId, $expectedPaise);
    }

    /**
     * Fetch durable gateway evidence for internal purchase qualification.
     * Unlike the legacy checkout verifier, qualification accepts captured payments
     * only (never merely-authorized payments) and binds payment to its order.
     */
    public function capturedPaymentEvidence(string $paymentId, string $orderId, int $expectedPaise): \App\Services\ReferAndEarn\CapturedPaymentEvidence
    {
        if ($paymentId === '' || $orderId === '' || $expectedPaise <= 0) {
            throw new RuntimeException('Payment evidence is incomplete.');
        }

        $payment = $this->api()->payment->fetch($paymentId);
        $capturedId = (string) ($payment['id'] ?? '');
        $capturedOrder = (string) ($payment['order_id'] ?? '');
        $amount = (int) ($payment['amount'] ?? 0);
        $currency = strtoupper((string) ($payment['currency'] ?? ''));
        $status = strtolower((string) ($payment['status'] ?? ''));

        if ($capturedId !== $paymentId || $capturedOrder !== $orderId || $amount !== $expectedPaise
            || $currency !== 'INR' || $status !== 'captured') {
            throw new RuntimeException('Payment is not authoritative captured evidence for this purchase.');
        }

        return \App\Services\ReferAndEarn\CapturedPaymentEvidence::fromGateway(
            $capturedId,
            $capturedOrder,
            $amount,
            $currency,
            time(), // Local timestamp of this authoritative captured-status fetch.
        );
    }

    /**
     * Razorpay webhook authenticity: HMAC-SHA256 of the raw body with the webhook secret.
     */
    public function verifyWebhookSignature(string $payload, ?string $signature): bool
    {
        $secret = (string) config('services.razorpay.webhook_secret');
        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    public function rememberOrder(string $orderId, array $intent, ?int $ttlMinutes = null): void
    {
        Cache::put(
            self::ORDER_CACHE_PREFIX.$orderId,
            $intent,
            now()->addMinutes($ttlMinutes ?? self::ORDER_TTL_MINUTES)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recallOrder(string $orderId): ?array
    {
        $intent = Cache::get(self::ORDER_CACHE_PREFIX.$orderId);

        return is_array($intent) ? $intent : null;
    }

    public function forgetOrder(string $orderId): void
    {
        Cache::forget(self::ORDER_CACHE_PREFIX.$orderId);
    }

    public function claimEventOnce(string $eventId, int $ttlSeconds = 86400): bool
    {
        if ($eventId === '') {
            return true;
        }

        $key = 'razorpay-webhook-event:'.$eventId;
        if (Cache::has($key)) {
            return false;
        }

        Cache::put($key, true, $ttlSeconds);

        return true;
    }

    public function logRejected(string $context, array $meta = []): void
    {
        Log::warning('Razorpay payment rejected: '.$context, array_diff_key($meta, array_flip([
            'razorpay_signature',
            'signature',
            'secret',
        ])));
    }
}
