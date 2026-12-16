<?php

namespace App\Services\ReferAndEarn;

use Carbon\CarbonImmutable;
use LogicException;

/** Trusted snapshot constructed only after a server-side Razorpay fetch. */
final readonly class CapturedPaymentEvidence
{
    private function __construct(
        public string $paymentId,
        public string $orderId,
        public int $amountPaise,
        public string $currency,
        public CarbonImmutable $verifiedAt,
    ) {
    }

    public static function fromGateway(
        string $paymentId,
        string $orderId,
        int $amountPaise,
        string $currency,
        int $capturedTimestamp,
    ): self {
        if ($paymentId === '' || $orderId === '' || $amountPaise <= 0 || $currency !== 'INR' || $capturedTimestamp <= 0) {
            throw new LogicException('Invalid captured-payment evidence.');
        }

        return new self(
            $paymentId,
            $orderId,
            $amountPaise,
            $currency,
            CarbonImmutable::createFromTimestampUTC($capturedTimestamp),
        );
    }
}
