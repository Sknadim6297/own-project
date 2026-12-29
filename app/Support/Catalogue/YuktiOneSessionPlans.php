<?php

namespace App\Support\Catalogue;

use App\Models\Rate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Canonical YuktiOne customer session plans.
 * Session counts and validity are fixed here; professionals set the package price.
 */
final class YuktiOneSessionPlans
{
    public const ONE_TIME = 'One Time';

    public const MONTHLY = 'Monthly';

    public const QUARTERLY = 'Quarterly';

    public const SIX_MONTHS = '6 Months';

    /**
     * @return list<array{code: string, name: string, sessions: int, validity_label: ?string, validity_days: ?int, validity_months: ?int}>
     */
    public static function all(): array
    {
        return [
            ['code' => 'one_time', 'name' => self::ONE_TIME, 'sessions' => 1, 'validity_label' => null, 'validity_days' => null, 'validity_months' => null],
            ['code' => 'monthly', 'name' => self::MONTHLY, 'sessions' => 4, 'validity_label' => '45 days', 'validity_days' => 45, 'validity_months' => null],
            ['code' => 'quarterly', 'name' => self::QUARTERLY, 'sessions' => 12, 'validity_label' => '4 months', 'validity_days' => null, 'validity_months' => 4],
            ['code' => 'six_months', 'name' => self::SIX_MONTHS, 'sessions' => 24, 'validity_label' => '7 months', 'validity_days' => null, 'validity_months' => 7],
        ];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_column(self::all(), 'name');
    }

    public static function find(?string $name): ?array
    {
        $needle = strtolower(trim((string) $name));
        foreach (self::all() as $plan) {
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

    public static function sessionsFor(string $name): int
    {
        $plan = self::find($name);
        if (! $plan) {
            throw new InvalidArgumentException('Unknown YuktiOne session plan.');
        }

        return (int) $plan['sessions'];
    }

    public static function validityLabel(?string $name): ?string
    {
        return self::find($name)['validity_label'] ?? null;
    }

    public static function isMultiSession(?string $name): bool
    {
        $plan = self::find($name);

        return $plan !== null && (int) $plan['sessions'] > 1;
    }

    public static function validTill(string $name, \Carbon\CarbonInterface $from): ?\Carbon\Carbon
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
        if (! is_numeric($rate->final_rate) || (float) $rate->final_rate <= 0) {
            return false;
        }

        if (Schema::hasColumn('rates', 'is_active') && $rate->is_active === false) {
            return false;
        }

        return true;
    }

    public static function constrainCustomerVisible(Builder $query): Builder
    {
        $query->where('final_rate', '>', 0);
        if (Schema::hasColumn('rates', 'is_active')) {
            $query->where(function (Builder $inner) {
                $inner->where('is_active', true)->orWhereNull('is_active');
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{session_type: string, num_sessions: int, rate_per_session: float, final_rate: float, is_active: bool, plan_code: ?string}
     */
    public static function normalizeWrite(array $input, int $professionalId, mixed $subServiceId = null, ?Rate $existing = null, ?float $oneTimeOverride = null): array
    {
        $sessionType = trim((string) ($input['session_type'] ?? $existing?->session_type ?? ''));
        $canonical = self::find($sessionType);
        $keepingLegacy = $existing && ! self::isCanonical($existing->session_type) && strcasecmp($sessionType, (string) $existing->session_type) === 0;

        if (! $canonical && ! $keepingLegacy) {
            throw new InvalidArgumentException('Choose a YuktiOne plan: One Time, Monthly, Quarterly, or 6 Months.');
        }

        $sessions = $canonical
            ? (int) $canonical['sessions']
            : max(1, (int) ($existing?->num_sessions ?: ($input['num_sessions'] ?? 1)));

        $package = null;
        if (isset($input['final_rate']) && is_numeric($input['final_rate']) && (float) $input['final_rate'] > 0) {
            $package = round((float) $input['final_rate'], 2);
        } elseif (isset($input['rate_per_session']) && is_numeric($input['rate_per_session'])) {
            $package = round(((float) $input['rate_per_session']) * $sessions, 2);
        } elseif ($existing && is_numeric($existing->final_rate)) {
            $package = round((float) $existing->final_rate, 2);
        }

        if ($package === null || $package < 0) {
            throw new InvalidArgumentException('Enter a plan price.');
        }

        $active = array_key_exists('is_active', $input)
            ? filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN)
            : (bool) ($existing->is_active ?? true);

        if ($package <= 0) {
            $active = false;
        }

        $isOneSession = $sessions === 1;
        if ($isOneSession) {
            self::assertOneSessionStillCoversBundles($professionalId, $subServiceId, $package, $active, $existing?->id);
        } elseif ($package > 0 && $active) {
            $oneTime = $oneTimeOverride ?? self::oneTimeBaseline($professionalId, $subServiceId, $existing?->id);
            if ($oneTime === null) {
                throw new InvalidArgumentException('Set a One Time or existing single-session price before adding a multi-session plan.');
            }
            $cap = round($oneTime * $sessions, 2);
            if ($package - $cap > 0.009) {
                throw new InvalidArgumentException('Multi-session plan price cannot exceed the one-time price × session count (₹'.number_format($cap, 2).').');
            }
        }

        return [
            'session_type' => $canonical['name'] ?? $sessionType,
            'num_sessions' => $sessions,
            'rate_per_session' => self::perSessionPrice($package, $sessions),
            'final_rate' => $package,
            'is_active' => $active,
            'plan_code' => $canonical['code'] ?? null,
        ];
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

        return [
            'validity_label' => self::validityLabel($rate->session_type),
            'plan_code' => Schema::hasColumn('rates', 'plan_code') ? $rate->plan_code : null,
            'is_active' => Schema::hasColumn('rates', 'is_active') ? (bool) ($rate->is_active ?? true) : true,
            'customer_visible' => self::isCustomerVisible($rate),
            'rate_per_session' => self::perSessionPrice($rate->final_rate, $sessions),
            'legacy' => ! self::isCanonical($rate->session_type),
        ];
    }

    public static function oneTimeBaseline(int $professionalId, mixed $subServiceId = null, mixed $ignoreRateId = null): ?float
    {
        $query = Rate::query()
            ->where('professional_id', $professionalId)
            ->where('sub_service_id', $subServiceId);
        self::constrainCustomerVisible($query);

        if ($ignoreRateId) {
            $query->where('id', '!=', $ignoreRateId);
        }

        $canonical = (clone $query)->where('session_type', self::ONE_TIME)->first();
        if ($canonical) {
            return (float) $canonical->final_rate;
        }

        $legacy = (clone $query)->where('num_sessions', 1)->orderBy('id')->first();

        return $legacy ? (float) $legacy->final_rate : null;
    }

    private static function assertOneSessionStillCoversBundles(int $professionalId, mixed $subServiceId, float $package, bool $active, mixed $ignoreRateId): void
    {
        $query = Rate::query()
            ->where('professional_id', $professionalId)
            ->where('sub_service_id', $subServiceId)
            ->where('num_sessions', '>', 1);
        self::constrainCustomerVisible($query);
        if ($ignoreRateId) {
            $query->where('id', '!=', $ignoreRateId);
        }

        $bundles = $query->get();
        if ($bundles->isEmpty()) {
            return;
        }
        if (! $active || $package <= 0) {
            throw new InvalidArgumentException('Keep a priced One Time or single-session rate while multi-session plans are active.');
        }

        foreach ($bundles as $bundle) {
            $sessions = max(1, (int) $bundle->num_sessions);
            $cap = round($package * $sessions, 2);
            if ((float) $bundle->final_rate - $cap > 0.009) {
                throw new InvalidArgumentException('This one-session price is too low for the existing '.$bundle->session_type.' plan (₹'.number_format((float) $bundle->final_rate, 2).').');
            }
        }
    }
}
