<?php

namespace App\Services\Payments;

use App\Services\ReferAndEarn\CapturedPaymentEvidence;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Server-side Cashfree Payment Gateway (PG) client. Credentials stay server-only.
 */
class CashfreePaymentService
{
    public function __construct(
        private readonly CashfreeSandboxCheckoutGuard $sandboxCheckoutGuard,
    ) {
    }

    public function configured(): bool
    {
        return (string) config('services.cashfree.app_id') !== ''
            && (string) config('services.cashfree.secret_key') !== '';
    }

    public function baseUrl(): string
    {
        return config('services.cashfree.env') === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    /**
     * @param  array<string, mixed>  $customerDetails
     * @param  array<string, mixed>  $orderMeta
     * @param  array<string, string>  $orderTags
     * @return array<string, mixed>
     */
    public function createOrder(
        string $merchantOrderId,
        int $amountPaise,
        array $customerDetails,
        array $orderMeta = [],
        array $orderTags = [],
        ?string $idempotencyKey = null,
    ): array {
        $this->requireConfigured();
        $this->sandboxCheckoutGuard->assertMayCreateOrder($customerDetails);

        if ($merchantOrderId === '' || $amountPaise < 100) {
            throw new RuntimeException('Cashfree order parameters are invalid.');
        }

        $payload = [
            'order_id' => $merchantOrderId,
            'order_amount' => (float) PaymentGatewaySupport::paiseToInrDecimal($amountPaise),
            'order_currency' => 'INR',
            'customer_details' => $customerDetails,
        ];

        if ($orderMeta !== []) {
            $payload['order_meta'] = $orderMeta;
        }
        if ($orderTags !== []) {
            $payload['order_tags'] = $orderTags;
        }

        $response = $this->client($idempotencyKey)->post('/orders', $payload);
        if (! $response->successful()) {
            Log::error('Cashfree create order failed', [
                'status' => $response->status(),
                'code' => $response->json('code'),
                'type' => $response->json('type'),
            ]);

            throw new RuntimeException('The payment gateway could not create this order.');
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchOrder(string $merchantOrderId): array
    {
        $this->requireConfigured();
        $response = $this->client()->get('/orders/'.rawurlencode($merchantOrderId));
        if (! $response->successful()) {
            throw new RuntimeException('Unable to fetch Cashfree order status.');
        }

        return $response->json() ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPaymentsForOrder(string $merchantOrderId): array
    {
        $this->requireConfigured();
        $response = $this->client()->get('/orders/'.rawurlencode($merchantOrderId).'/payments');
        if (! $response->successful()) {
            throw new RuntimeException('Unable to fetch Cashfree payments for order.');
        }

        $data = $response->json();
        if (! is_array($data)) {
            return [];
        }

        return isset($data[0]) ? $data : ($data['payments'] ?? []);
    }

    public function capturedPaymentEvidence(string $merchantOrderId, int $expectedPaise): CapturedPaymentEvidence
    {
        if ($merchantOrderId === '' || $expectedPaise <= 0) {
            throw new RuntimeException('Payment evidence is incomplete.');
        }

        $order = $this->fetchOrder($merchantOrderId);
        $returnedOrderId = (string) ($order['order_id'] ?? $merchantOrderId);
        $orderStatus = strtoupper((string) ($order['order_status'] ?? ''));
        $orderAmountPaise = PaymentGatewaySupport::inrDecimalToPaise($order['order_amount'] ?? 0);
        $currency = strtoupper((string) ($order['order_currency'] ?? 'INR'));

        if ($returnedOrderId !== $merchantOrderId) {
            throw new RuntimeException('Cashfree merchant order mismatch.');
        }

        if ($currency !== 'INR' || $orderAmountPaise !== $expectedPaise) {
            throw new RuntimeException('Cashfree order amount or currency mismatch.');
        }

        if (! in_array($orderStatus, ['PAID', 'ACTIVE'], true)) {
            throw new RuntimeException('Cashfree order is not paid.');
        }

        $payments = $this->fetchPaymentsForOrder($merchantOrderId);
        $successful = null;
        foreach ($payments as $payment) {
            if (! is_array($payment)) {
                continue;
            }
            $status = strtoupper((string) ($payment['payment_status'] ?? ''));
            $paymentAmount = PaymentGatewaySupport::inrDecimalToPaise($payment['payment_amount'] ?? 0);
            $paymentCurrency = strtoupper((string) ($payment['payment_currency'] ?? 'INR'));
            $cfPaymentId = (string) ($payment['cf_payment_id'] ?? '');
            if ($status === 'SUCCESS' && $paymentCurrency === 'INR' && $paymentAmount === $expectedPaise && $cfPaymentId !== '') {
                $successful = $payment;
                break;
            }
        }

        if ($orderStatus !== 'PAID' || $successful === null) {
            throw new RuntimeException('Payment is not authoritative captured evidence for this purchase.');
        }

        $paidAt = strtotime((string) ($successful['payment_time'] ?? '')) ?: time();

        return CapturedPaymentEvidence::fromGateway(
            (string) $successful['cf_payment_id'],
            $merchantOrderId,
            $expectedPaise,
            'INR',
            $paidAt,
        );
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature, ?string $timestamp): bool
    {
        $secret = (string) config('services.cashfree.secret_key');
        $signature = is_string($signature) ? trim($signature) : '';
        $timestamp = is_string($timestamp) ? trim($timestamp) : '';
        if ($secret === '' || $signature === '' || $timestamp === '') {
            return false;
        }

        // Official Cashfree timestamps are numeric. Signatures are Base64, not numeric.
        if (! preg_match('/^\d{10,16}$/', $timestamp)) {
            return false;
        }

        $received = base64_decode($signature, true);
        if ($received === false || $received === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.$rawBody, $secret, true);

        return hash_equals($expected, $received);
    }

    private function client(?string $idempotencyKey = null): PendingRequest
    {
        $headers = [
            'x-client-id' => (string) config('services.cashfree.app_id'),
            'x-client-secret' => (string) config('services.cashfree.secret_key'),
            'x-api-version' => (string) config('services.cashfree.api_version', '2025-01-01'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if ($idempotencyKey) {
            $headers['x-idempotency-key'] = $idempotencyKey;
        }

        return Http::baseUrl($this->baseUrl())
            ->withHeaders($headers)
            ->timeout(30)
            ->retry(2, 200, throw: false);
    }

    private function requireConfigured(): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Cashfree is not configured.');
        }
    }
}