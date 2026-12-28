<?php

namespace App\Services\Payments;

final class PaymentGatewaySupport
{
    public const DRIVER_CASHFREE = 'cashfree';

    public const DRIVER_RAZORPAY = 'razorpay';

    public const ORDER_TTL_MINUTES = 120;

    public static function driver(): string
    {
        return (string) config('services.consultation_gateway.driver', self::DRIVER_CASHFREE);
    }

    public static function cashfreeSelected(): bool
    {
        return self::driver() === self::DRIVER_CASHFREE;
    }

    public static function paiseToInrDecimal(int $paise): string
    {
        if ($paise < 0) {
            throw new \InvalidArgumentException('Amount must be non-negative.');
        }

        return sprintf('%d.%02d', intdiv($paise, 100), $paise % 100);
    }

    public static function inrDecimalToPaise(string|float|int $amount): int
    {
        if (is_int($amount)) {
            return max(0, $amount);
        }

        $normalized = number_format((float) $amount, 2, '.', '');
        [$rupees, $fraction] = array_pad(explode('.', $normalized, 2), 2, '00');

        return max(0, ((int) $rupees * 100) + (int) substr(str_pad($fraction, 2, '0'), 0, 2));
    }

    public static function merchantOrderIdForIntent(string $intentPublicId): string
    {
        $slug = 'yci_'.str_replace('-', '', $intentPublicId);

        return substr($slug, 0, 45);
    }

    public static function cashfreeCheckoutMode(): string
    {
        return config('services.cashfree.env') === 'production' ? 'production' : 'sandbox';
    }

    public static function isSandboxEnvironment(): bool
    {
        return config('services.cashfree.env') !== 'production';
    }

    public static function sandboxCheckoutDisclaimer(): ?string
    {
        return self::isSandboxEnvironment() && self::cashfreeSelected()
            ? 'Test Payment — No Real Money Charged'
            : null;
    }
}