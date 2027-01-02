<?php

namespace App\Support\Catalogue;

use App\Models\Rate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Canonical YuktiOne session plan catalogue (validity + plan metadata).
 * Package price and session count come from the saved rate row (except fixed 1-session plans).
 */
final class YuktiOneSessionPlans
{
    public const FREE_HAND = 'Free Hand';

    public const ONE_TIME = 'One Time';

    public const WEEKLY = 'Weekly';

    public const MONTHLY = 'Monthly';

    public const QUARTERLY = 'Quarterly';

    public const YEARLY = 'Yearly';

    public const SIX_MONTHS = '6 Months';

  /** Maximum sessions pros may set on custom-count plans. */
    public const MAX_CUSTOM_SESSIONS = 500;

    /**
     * Plans available when creating new rates (excludes retired 6 Months).
     *
     * @return list<array{code: string, name: string, fixed_sessions: bool, sessions: ?int, editable_sessions: bool, price_locked_zero: bool, validity_label: ?string, validity_days: ?int, validity_months: ?int, creatable: bool}>
     */
    public static function creatable(): array
    {
        return array_values(array_filter(self::definitions(), fn (array $plan) => ($plan['creatable'] ?? false) === true));
    }

    /**
     * Full catalogue including legacy 6 Months (read + historical writes).
     *
     * @return list<array{code: string, name: string, fixed_sessions: bool, sessions: ?int, editable_sessions: bool, price_locked_zero: bool, validity_label: ?string, validity_days: ?int, validity_months: ?int, creatable: bool}>
     */
    public static function definitions(): array
    {
        return [
            [
                'code' => 'free_hand',
                'name' => self::FREE_HAND,
                'fixed_sessions' => true,
                'sessions' => 1,
                'editable_sessions' => false,
                'price_locked_zero' => true,
                'validity_label' => null,
                'validity_days' => null,
                'validity_months' => null,
                'creatable' => true,
            ],
            [
                'code' => 'one_time',
                'name' => self::ONE_TIME,
                'fixed_sessions' => true,
                'sessions' => 1,
                'editable_sessions' => false,
                'price_locked_zero' => false,
                'validity_label' => null,
                'validity_days' => null,
                'validity_months' => null,
                'creatable' => true,
            ],
            [
                'code' => 'weekly',
                'name' => self::WEEKLY,
                'fixed_sessions' => false,
                'sessions' => null,
                'editable_sessions' => true,
                'price_locked_zero' => false,
                'validity_label' => '7 days',
                'validity_days' => 7,
                'validity_months' => null,
                'creatable' => true,
            ],
            [
                'code' => 'monthly',
                'name' => self::MONTHLY,
                'fixed_sessions' => false,
                'sessions' => null,
                'editable_sessions' => true,
                'price_locked_zero' => false,
                'validity_label' => '30 days',
                'validity_days' => 30,
                'validity_months' => null,
                'creatable' => true,
            ],
            [
                'code' => 'quarterly',
                'name' => self::QUARTERLY,
                'fixed_sessions' => false,
                'sessions' => null,
                'editable_sessions' => true,
                'price_locked_zero' => false,
                'validity_label' => '3 months',
                'validity_days' => null,
                'validity_months' => 3,
                'creatable' => true,
            ],
            [
                'code' => 'yearly',
                'name' => self::YEARLY,
                'fixed_sessions' => false,
                'sessions' => null,
                'editable_sessions' => true,
                'price_locked_zero' => false,
                'validity_label' => '12 months',
                'validity_days' => null,
                'validity_months' => 12,
                'creatable' => true,
            ],
            [
                'code' => 'six_months',
                'name' => self::SIX_MONTHS,
                'fixed_sessions' => true,
                'sessions' => 24,
                'editable_sessions' => false,
                'price_locked_zero' => false,
                'validity_label' => '7 months',
                'validity_days' => null,
                'validity_months' => 7,
                'creatable' => false,
            ],
        ];
    }

    /** @deprecated Use creatable() for new-rate UI; all() kept for API compatibility. */
    public static function all(): array
    {
        return array_map(function (array $plan) {
            return [
                'code' => $plan['code'],
                'name' => $plan['name'],
                'sessions' => $plan['fixed_sessions'] ? (int) $plan['sessions'] : null,
                'fixed_sessions' => $plan['fixed_sessions'],
                'editable_sessions' => $plan['editable_sessions'],
                'price_locked_zero' => $plan['price_locked_zero'],
                'validity_label' => $plan['validity_label'],
                'validity_days' => $plan['validity_days'],
                'validity_months' => $plan['validity_months'],
                'creatable' => $plan['creatable'],
            ];
        }, self::creatable());
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_column(self::definitions(), 'name');
    }

    public static function find(?string $name): ?array
    {
        $needle = strtolower(trim((string) $name));
        foreach (self::definitions() as $plan) {
            if (strtolower($plan['name']) === $needle) {
                return $plan;
            }
        }

        return null;
    }

    public static function isCanonical(?string $name): bool
    {
        return self::find($name) !== null;
    }

    public static function isCreatable(?string $name): bool
    {
        $plan = self::find($name);

        return $plan !== null && ($plan['creatable'] ?? false);
    }

    public static function isFreeHand(?string $name): bool
    {
        return strcasecmp(trim((string) $name), self::FREE_HAND) === 0;
    }

    public static function isFreeHandRate(Rate $rate): bool
    {
        return self::isFreeHand($rate->session_type)
            || (Schema::hasColumn('rates', 'plan_code') && $rate->plan_code === 'free_hand');
    }

    public static function skipsFinancialSideEffectsForBooking(\App\Models\Booking $booking): bool
    {
        if (in_array(strtolower((string) $booking->plan_type), ['free_hand', 'free hand'], true)) {
            return true;
        }

        return (float) ($booking->amount ?? 0) <= 0
            && str_starts_with((string) ($booking->payment_id ?? ''), 'FREEHAND-');
    }

    public static function validityLabel(?string $name): ?string
    {
        return self::find($name)['validity_label'] ?? null;
    }

    public static function isMultiSessionRate(Rate $rate): bool
    {
        if (self::isFreeHandRate($rate)) {
            return false;
        }

        return (int) $rate->num_sessions > 1;
    }

    /** @deprecated Prefer isMultiSessionRate(Rate). */
    public static function isMultiSession(?string $name, ?int $numSessions = null): bool
    {
        if ($numSessions !== null) {
            return (int) $numSessions > 1 && ! self::isFreeHand($name);
        }
        $plan = self::find($name);
        if (! $plan || self::isFreeHand($name)) {
            return false;
        }
        if ($plan['fixed_sessions']) {
            return (int) $plan['sessions'] > 1;
        }

        return false;
    }

    public static function validTill(string $name, \Carbon\CarbonInterface $from, ?int $storedSessionCount = null): ?\Carbon\Carbon
    {
        $plan = self::find($name);
        if (! $plan) {
            return null;
        }
        $start = \Carbon\Carbon::parse($from);
        if (! empty($plan['validity_days'])) {
            return $start->copy()->addDays((int) $plan['validity_days'])->endOfDay();
        }
        if (! empty($plan['validity_months'])) {
            return $start->copy()->addMonthsNoOverflow((int) $plan['validity_months'])->endOfDay();
        }

        return null;
    }

    public static function perSessionPrice(float|int|string|null $packagePrice, int $sessions): float
    {
        $sessions = max(1, $sessions);
        if (! is_numeric($packagePrice)) {
            return 0.0;
        }

        return round(((float) $packagePrice) / $sessions, 2);
    }

    public static function isCustomerVisible(Rate $rate): bool
    {
        if (Schema::hasColumn('rates', 'is_active') && $rate->is_active === false) {
            return false;
        }

        if (self::isFreeHandRate($rate)) {
            return (float) $rate->final_rate === 0.0 && (int) $rate->num_sessions === 1;
        }

        return is_numeric($rate->final_rate) && (float) $rate->final_rate > 0;
    }

    public static function constrainCustomerVisible(Builder $query): Builder
    {
        if (Schema::hasColumn('rates', 'is_active')) {
            $query->where(function (Builder $inner) {
                $inner->where('is_active', true)->orWhereNull('is_active');
            });
        }

        $query->where(function (Builder $inner) {
            $inner->where('final_rate', '>', 0);
            $inner->orWhere(function (Builder $free) {
                $free->where('session_type', self::FREE_HAND)->where('final_rate', 0);
                if (Schema::hasColumn('rates', 'plan_code')) {
                    $free->orWhere('plan_code', 'free_hand')->where('final_rate', 0);
                }
            });
        });

        return $query;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{session_type: string, num_sessions: int, rate_per_session: float, final_rate: float, is_active: bool, plan_code: ?string}
     */
    public static function normalizeWrite(array $input, int $professionalId, mixed $subServiceId = null, ?Rate $existing = null, ?float $oneTimeOverride = null): array
    {
        $sessionType = trim((string) ($input['session_type'] ?? $existing?->session_type ?? ''));
        $plan = self::find($sessionType);
        $keepingLegacy = $existing
            && strcasecmp($sessionType, (string) $existing->session_type) === 0
            && ($plan !== null || ! self::isCreatable($sessionType));

        if ($existing && strcasecmp($sessionType, self::SIX_MONTHS) === 0) {
            $keepingLegacy = true;
            $plan = self::find(self::SIX_MONTHS);
        }

        if (! $plan) {
            throw new InvalidArgumentException('Choose a valid YuktiOne session plan.');
        }

        if (! ($plan['creatable'] ?? false) && ! $keepingLegacy) {
            throw new InvalidArgumentException('6 Months is a legacy plan and cannot be created as a new rate.');
        }

        $isFreeHand = self::isFreeHand($plan['name']);

        if ($plan['fixed_sessions']) {
            $sessions = max(1, (int) $plan['sessions']);
        } else {
            $sessions = max(1, (int) ($input['num_sessions'] ?? $existing?->num_sessions ?? 1));
            if ($sessions > self::MAX_CUSTOM_SESSIONS) {
                throw new InvalidArgumentException('Session count cannot exceed '.self::MAX_CUSTOM_SESSIONS.'.');
            }
        }

        if ($isFreeHand) {
            $package = 0.0;
            $sessions = 1;
            $active = array_key_exists('is_active', $input)
                ? filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN)
                : (bool) ($existing->is_active ?? true);
        } else {
            $package = null;
            if (isset($input['final_rate']) && is_numeric($input['final_rate']) && (float) $input['final_rate'] > 0) {
                $package = round((float) $input['final_rate'], 2);
            } elseif (isset($input['rate_per_session']) && is_numeric($input['rate_per_session']) && (float) $input['rate_per_session'] > 0) {
                $package = round(((float) $input['rate_per_session']) * $sessions, 2);
            } elseif ($existing && is_numeric($existing->final_rate) && (float) $existing->final_rate > 0) {
                $package = round((float) $existing->final_rate, 2);
            }

            if ($package === null || $package <= 0) {
                throw new InvalidArgumentException('Enter a plan price greater than zero.');
            }

            $active = array_key_exists('is_active', $input)
                ? filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN)
                : (bool) ($existing->is_active ?? true);
        }

        if (! $isFreeHand && $sessions === 1 && ! self::isOneTimePlanName($plan['name'])) {
            // Custom-count plans may use 1 session (single checkout, no prepaid bundle).
        }

        $isOneSessionPaid = ! $isFreeHand && $sessions === 1;
        if ($isOneSessionPaid) {
            self::assertOneSessionStillCoversBundles($professionalId, $subServiceId, $package, $active, $existing?->id);
        } elseif (! $isFreeHand && $package > 0 && $active && $sessions > 1) {
            $oneTime = $oneTimeOverride ?? self::oneTimeBaseline($professionalId, $subServiceId, $existing?->id);
            if ($oneTime === null) {
                throw new InvalidArgumentException('Set a One Time price before adding a multi-session plan.');
            }
            $cap = round($oneTime * $sessions, 2);
            if ($package - $cap > 0.009) {
                throw new InvalidArgumentException('Multi-session plan price cannot exceed the one-time price × session count (₹'.number_format($cap, 2).').');
            }
        }

        return [
            'session_type' => $plan['name'],
            'num_sessions' => $sessions,
            'rate_per_session' => self::perSessionPrice($package, $sessions),
            'final_rate' => $package,
            'is_active' => $active,
            'plan_code' => $plan['code'] ?? null,
        ];
    }

    private static function isOneTimePlanName(string $name): bool
    {
        return strcasecmp($name, self::ONE_TIME) === 0;
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    public static function attributesForSave(array $normalized): array
    {
        $attributes = [
            'session_type' => $normalized['session_type'],
            'num_sessions' => $normalized['num_sessions'],
            'rate_per_session' => $normalized['rate_per_session'],
            'final_rate' => $normalized['final_rate'],
        ];
        if (Schema::hasColumn('rates', 'is_active')) {
            $attributes['is_active'] = $normalized['is_active'];
        }
        if (Schema::hasColumn('rates', 'plan_code')) {
            $attributes['plan_code'] = $normalized['plan_code'];
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Rate $rate): array
    {
        $sessions = max(1, (int) $rate->num_sessions);
        $plan = self::find($rate->session_type);

        return [
            'validity_label' => self::validityLabel($rate->session_type),
            'plan_code' => Schema::hasColumn('rates', 'plan_code') ? $rate->plan_code : ($plan['code'] ?? null),
            'is_active' => Schema::hasColumn('rates', 'is_active') ? (bool) ($rate->is_active ?? true) : true,
            'customer_visible' => self::isCustomerVisible($rate),
            'rate_per_session' => self::perSessionPrice($rate->final_rate, $sessions),
            'legacy' => $plan && ! ($plan['creatable'] ?? true),
            'editable_sessions' => (bool) ($plan['editable_sessions'] ?? false),
            'fixed_sessions' => (bool) ($plan['fixed_sessions'] ?? false),
            'price_locked_zero' => (bool) ($plan['price_locked_zero'] ?? false),
            'pay_once' => self::isMultiSessionRate($rate),
            'free_hand' => self::isFreeHandRate($rate),
        ];
    }

    public static function oneTimeBaseline(int $professionalId, mixed $subServiceId = null, mixed $ignoreRateId = null): ?float
    {
        $query = Rate::query()
            ->where('professional_id', $professionalId)
            ->where('sub_service_id', $subServiceId)
            ->where('session_type', '!=', self::FREE_HAND);
        self::constrainCustomerVisible($query);

        if ($ignoreRateId) {
            $query->where('id', '!=', $ignoreRateId);
        }

        $canonical = (clone $query)->where('session_type', self::ONE_TIME)->first();
        if ($canonical) {
            return (float) $canonical->final_rate;
        }

        $legacy = (clone $query)->where('num_sessions', 1)->where('final_rate', '>', 0)->orderBy('id')->first();

        return $legacy ? (float) $legacy->final_rate : null;
    }

    private static function assertOneSessionStillCoversBundles(int $professionalId, mixed $subServiceId, float $package, bool $active, mixed $ignoreRateId): void
    {
        $query = Rate::query()
            ->where('professional_id', $professionalId)
            ->where('sub_service_id', $subServiceId)
            ->where('num_sessions', '>', 1)
            ->where('session_type', '!=', self::FREE_HAND);
        self::constrainCustomerVisible($query);
        if ($ignoreRateId) {
            $query->where('id', '!=', $ignoreRateId);
        }

        $bundles = $query->get();
        if ($bundles->isEmpty()) {
            return;
        }
        if (! $active || $package <= 0) {
            throw new InvalidArgumentException('Keep a priced One Time rate while multi-session plans are active.');
        }

        foreach ($bundles as $bundle) {
            $sessions = max(1, (int) $bundle->num_sessions);
            $cap = round($package * $sessions, 2);
            if ((float) $bundle->final_rate - $cap > 0.009) {
                throw new InvalidArgumentException('This one-session price is too low for the existing '.$bundle->session_type.' plan (₹'.number_format((float) $bundle->final_rate, 2).').');
            }
        }
    }

    /**
     * @return array{base_amount: float, cgst: float, sgst: float, igst: float, total: float}
     */
    public static function zeroCheckoutAmounts(): array
    {
        return [
            'base_amount' => 0.0,
            'cgst' => 0.0,
            'sgst' => 0.0,
            'igst' => 0.0,
            'total' => 0.0,
        ];
    }
}