<?php

namespace App\Services\Payments;

use Illuminate\Database\Eloquent\Builder;

final class PaymentEnvironment
{
    public const LIVE = 'live';

    public const SANDBOX = 'sandbox';

    public const MOCK = 'mock';

    public const UNKNOWN = 'unknown';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::LIVE, self::SANDBOX, self::MOCK, self::UNKNOWN];
    }

    public static function isLiveFinancial(?string $environment): bool
    {
        return $environment === self::LIVE;
    }

    public static function isSandbox(?string $environment): bool
    {
        return $environment === self::SANDBOX;
    }

    public static function isMock(?string $environment): bool
    {
        return $environment === self::MOCK;
    }

    public static function isUnknown(?string $environment): bool
    {
        return $environment === self::UNKNOWN || $environment === null || $environment === '';
    }

    /**
     * Normalize gateway evidence strings — never infer live/sandbox when absent.
     */
    public static function fromGatewayEvidence(?string $gatewayEnvironment, bool $fixture = false): ?string
    {
        if ($fixture) {
            return self::SANDBOX;
        }

        $env = strtolower(trim((string) $gatewayEnvironment));
        if ($env === 'production' || $env === 'live') {
            return self::LIVE;
        }
        if ($env === 'sandbox' || $env === 'test') {
            return self::SANDBOX;
        }

        return null;
    }

    /**
     * Count toward confirmed live revenue, earnings, commissions and customer financial totals.
     */
    public static function scopeLiveFinancial(Builder $query, string $column = 'payment_environment'): Builder
    {
        return $query->where($query->getModel()->qualifyColumn($column), self::LIVE);
    }

    /**
     * Successful professional plan purchases that may grant entitlement (preserves historical Razorpay/manual).
     *
     * @param  Builder<\App\Models\ProfessionalPlanPurchase>  $query
     */
    public static function scopePlanEntitlement(Builder $query): Builder
    {
        return $query->where(function (Builder $inner) {
            $inner->where('payment_environment', self::LIVE)
                ->orWhere(function (Builder $legacy) {
                    $legacy->where(function (Builder $unknown) {
                        $unknown->whereNull('payment_environment')
                            ->orWhere('payment_environment', self::UNKNOWN);
                    })->whereIn('payment_method', ['razorpay', 'manual']);
                });
        })->where(function (Builder $exclude) {
            $exclude->whereNull('payment_environment')
                ->orWhereNotIn('payment_environment', [self::MOCK, self::SANDBOX]);
        });
    }

    public static function syncSandboxFlag(?string $environment): bool
    {
        return $environment === self::SANDBOX;
    }
}