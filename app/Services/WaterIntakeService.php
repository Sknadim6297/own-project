<?php

namespace App\Services;

use App\Models\WaterIntakeEntry;
use App\Models\WaterIntakeGoalChange;
use App\Models\WaterIntakeSetting;
use App\Support\WaterIntake\WaterIntakeCatalog;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class WaterIntakeService
{
    public function timezone(): string
    {
        return WaterIntakeCatalog::TIMEZONE;
    }

    public function today(CarbonImmutable|Carbon|null $now = null): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    public function dayBounds(string $localDate): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $localDate, $this->timezone())->startOfDay();
        $end = $start->addDay();

        return [$start->utc(), $end->utc()];
    }

    public function findSettings(int $userId): ?WaterIntakeSetting
    {
        return WaterIntakeSetting::query()->where('user_id', $userId)->first();
    }

    /**
     * Ensure settings exist. Used by API and goal updates.
     * Web first-timers should use findSettings() and require an explicit Save goal.
     */
    public function settingsFor(int $userId): WaterIntakeSetting
    {
        $settings = $this->findSettings($userId);
        if ($settings) {
            return $settings;
        }

        $settings = new WaterIntakeSetting([
            'daily_goal_ml' => WaterIntakeCatalog::DEFAULT_GOAL_ML,
            'display_unit' => 'ml',
        ]);
        $settings->user_id = $userId;
        $settings->save();

        WaterIntakeSetting::query()->whereKey($settings->id)->update([
            'goal_changed_at' => now(),
        ]);
        $this->upsertGoalSnapshot($userId, $this->today()->toDateString(), (int) $settings->daily_goal_ml);

        return $settings->fresh();
    }

    /**
     * Goal that applied on a local calendar date.
     *
     * Effective-date policy:
     * - Each saved goal is stored with the Asia/Kolkata date it starts.
     * - A later change does not rewrite earlier dates.
     * - Several changes on the same local day keep only that day's latest goal.
     * - Dates before the earliest stored snapshot are not invented.
     * - If exactly one snapshot exists and previous_goal_ml is set, dates before
     *   that snapshot use that single prior value (start date unknown).
     * - When no snapshots exist yet, the legacy previous_goal_ml / current goal
     *   pair is used so older rows stay readable.
     */
    public function goalForDate(int $userId, string $localDate): ?int
    {
        $settings = $this->settingsFor($userId);

        if (! $this->goalHistoryAvailable()) {
            return $this->legacyGoalForDate($settings, $localDate);
        }

        $snapshot = WaterIntakeGoalChange::query()
            ->where('user_id', $userId)
            ->where('effective_on', '<=', $localDate)
            ->orderByDesc('effective_on')
            ->orderByDesc('id')
            ->first();
        if ($snapshot) {
            return (int) $snapshot->goal_ml;
        }

        $count = WaterIntakeGoalChange::query()->where('user_id', $userId)->count();
        if ($count === 0) {
            return $this->legacyGoalForDate($settings, $localDate);
        }

        $earliest = WaterIntakeGoalChange::query()
            ->where('user_id', $userId)
            ->orderBy('effective_on')
            ->orderBy('id')
            ->first();
        $earliestDate = $earliest ? (string) $earliest->effective_on : null;
        if ($count === 1 && $earliestDate && $localDate < $earliestDate && $settings->previous_goal_ml) {
            return (int) $settings->previous_goal_ml;
        }

        return null;
    }

    private function legacyGoalForDate(WaterIntakeSetting $settings, string $localDate): int
    {
        $dayStart = CarbonImmutable::createFromFormat('Y-m-d', $localDate, $this->timezone())->startOfDay();
        $changedAt = $settings->goal_changed_at
            ? CarbonImmutable::parse($settings->goal_changed_at)->timezone($this->timezone())
            : null;

        if ($changedAt && $dayStart->lt($changedAt->startOfDay()) && $settings->previous_goal_ml) {
            return (int) $settings->previous_goal_ml;
        }

        return (int) $settings->daily_goal_ml;
    }

    private function goalHistoryAvailable(): bool
    {
        return Schema::hasTable('water_intake_goal_changes');
    }

    private function upsertGoalSnapshot(int $userId, string $effectiveOn, int $goalMl): void
    {
        if (! $this->goalHistoryAvailable()) {
            return;
        }

        $existing = WaterIntakeGoalChange::query()
            ->where('user_id', $userId)
            ->where('effective_on', $effectiveOn)
            ->first();
        if ($existing) {
            $existing->goal_ml = $goalMl;
            $existing->save();

            return;
        }

        $change = new WaterIntakeGoalChange([
            'effective_on' => $effectiveOn,
            'goal_ml' => $goalMl,
        ]);
        $change->user_id = $userId;
        $change->save();
    }

    public function updateGoal(int $userId, int $goalMl, string $displayUnit = 'ml'): WaterIntakeSetting
    {
        if ($goalMl < WaterIntakeCatalog::GOAL_MIN_ML || $goalMl > WaterIntakeCatalog::GOAL_MAX_ML) {
            throw new InvalidArgumentException('Daily goal must be between 250 ml and 10,000 ml.');
        }
        if (! in_array($displayUnit, WaterIntakeCatalog::DISPLAY_UNITS, true)) {
            throw new InvalidArgumentException('Display unit is invalid.');
        }

        $settings = $this->findSettings($userId);
        if (! $settings) {
            $settings = new WaterIntakeSetting([
                'daily_goal_ml' => $goalMl,
                'display_unit' => $displayUnit,
            ]);
            $settings->user_id = $userId;
            $settings->save();
            WaterIntakeSetting::query()->whereKey($settings->id)->update([
                'goal_changed_at' => now(),
            ]);
            $this->upsertGoalSnapshot($userId, $this->today()->toDateString(), $goalMl);

            return $settings->fresh();
        }

        if ((int) $settings->daily_goal_ml !== $goalMl) {
            $settings->previous_goal_ml = (int) $settings->daily_goal_ml;
            $settings->daily_goal_ml = $goalMl;
            $settings->goal_changed_at = now();
            $this->upsertGoalSnapshot($userId, $this->today()->toDateString(), $goalMl);
        }
        $settings->display_unit = $displayUnit;
        $settings->save();

        return $settings;
    }

    public function normalizeAmountMl(mixed $value): int
    {
        if ($value === null || $value === '') {
            throw new InvalidArgumentException('Amount is required.');
        }
        if (is_string($value)) {
            $value = trim($value);
        }
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Amount must be numeric.');
        }
        $float = (float) $value;
        if (! is_finite($float)) {
            throw new InvalidArgumentException('Amount must be a finite number.');
        }
        if ((string) (int) $float !== (string) (int) round($float) && abs($float - (int) $float) > 0.00001) {
            // Allow whole numbers only for stored ml.
        }
        if (floor($float) != $float) {
            throw new InvalidArgumentException('Amount must be a whole number of millilitres.');
        }
        $ml = (int) $float;
        if ($ml < WaterIntakeCatalog::ENTRY_MIN_ML || $ml > WaterIntakeCatalog::ENTRY_MAX_ML) {
            throw new InvalidArgumentException('Amount must be between 1 ml and 5,000 ml.');
        }

        return $ml;
    }

    public function addEntry(int $userId, int $amountMl, string $idempotencyKey, ?CarbonImmutable $consumedAt = null): WaterIntakeEntry
    {
        if ($amountMl < WaterIntakeCatalog::ENTRY_MIN_ML || $amountMl > WaterIntakeCatalog::ENTRY_MAX_ML) {
            throw new InvalidArgumentException('Amount must be between 1 ml and 5,000 ml.');
        }
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new InvalidArgumentException('Idempotency key is invalid.');
        }

        $consumedAt = ($consumedAt ?? CarbonImmutable::now($this->timezone()))->timezone('UTC');

        return DB::transaction(function () use ($userId, $amountMl, $idempotencyKey, $consumedAt) {
            $existing = WaterIntakeEntry::query()
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $entry = new WaterIntakeEntry([
                'amount_ml' => $amountMl,
                'consumed_at' => $consumedAt,
                'idempotency_key' => $idempotencyKey,
            ]);
            $entry->user_id = $userId;
            $entry->save();

            return $entry;
        });
    }

    public function updateEntry(WaterIntakeEntry $entry, int $amountMl, ?CarbonImmutable $consumedAt = null): WaterIntakeEntry
    {
        if ($amountMl < WaterIntakeCatalog::ENTRY_MIN_ML || $amountMl > WaterIntakeCatalog::ENTRY_MAX_ML) {
            throw new InvalidArgumentException('Amount must be between 1 ml and 5,000 ml.');
        }
        $entry->amount_ml = $amountMl;
        if ($consumedAt) {
            $entry->consumed_at = $consumedAt->timezone('UTC');
        }
        $entry->save();

        return $entry;
    }

    public function deleteEntry(WaterIntakeEntry $entry): void
    {
        $entry->delete();
    }

    public function dayTotalMl(int $userId, string $localDate): int
    {
        [$start, $end] = $this->dayBounds($localDate);

        return (int) WaterIntakeEntry::query()
            ->where('user_id', $userId)
            ->where('consumed_at', '>=', $start)
            ->where('consumed_at', '<', $end)
            ->sum('amount_ml');
    }

    public function dayEntries(int $userId, string $localDate): Collection
    {
        [$start, $end] = $this->dayBounds($localDate);

        return WaterIntakeEntry::query()
            ->where('user_id', $userId)
            ->where('consumed_at', '>=', $start)
            ->where('consumed_at', '<', $end)
            ->orderBy('consumed_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<int, array{date: string, label: string, total_ml: int, goal_ml: ?int, goal_recorded: bool, has_entries: bool, is_today: bool}>
     */
    public function weekSummary(int $userId, string $endLocalDate): array
    {
        $end = CarbonImmutable::createFromFormat('Y-m-d', $endLocalDate, $this->timezone())->startOfDay();
        $start = $end->subDays(6);
        [$rangeStart] = $this->dayBounds($start->toDateString());
        [, $rangeEnd] = $this->dayBounds($end->toDateString());

        $entries = WaterIntakeEntry::query()
            ->where('user_id', $userId)
            ->where('consumed_at', '>=', $rangeStart)
            ->where('consumed_at', '<', $rangeEnd)
            ->get(['amount_ml', 'consumed_at']);

        $rows = $entries->groupBy(function (WaterIntakeEntry $entry) {
            return CarbonImmutable::parse($entry->consumed_at)->timezone($this->timezone())->toDateString();
        })->map(fn (Collection $group) => (int) $group->sum('amount_ml'));

        $today = $this->today()->toDateString();
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $start->addDays($i)->toDateString();
            $hasEntries = $rows->has($date);
            $total = $hasEntries ? (int) $rows[$date] : 0;
            $goal = $this->goalForDate($userId, $date);
            $days[] = [
                'date' => $date,
                'label' => CarbonImmutable::createFromFormat('Y-m-d', $date, $this->timezone())->format('D'),
                'total_ml' => $total,
                'goal_ml' => $goal,
                'goal_recorded' => $goal !== null,
                'has_entries' => $hasEntries,
                'is_today' => $date === $today,
            ];
        }

        return $days;
    }

    public function formatAmount(int $ml, string $unit): string
    {
        if ($unit === 'L') {
            $litres = $ml / 1000;

            return rtrim(rtrim(number_format($litres, 3, '.', ''), '0'), '.').' L';
        }

        return number_format($ml).' ml';
    }

    /**
     * @param  bool  $ensureSettings  When false (web hub), do not auto-create a default goal.
     */
    public function dashboard(int $userId, ?string $localDate = null, bool $ensureSettings = true): array
    {
        $date = $localDate ?: $this->today()->toDateString();
        $settings = $ensureSettings ? $this->settingsFor($userId) : $this->findSettings($userId);
        $total = $this->dayTotalMl($userId, $date);
        $entries = $this->dayEntries($userId, $date);
        $entryCount = $entries->count();
        $unit = $settings?->display_unit ?? 'ml';

        if (! $settings) {
            return [
                'has_goal' => false,
                'date' => $date,
                'total_ml' => $total,
                'goal_ml' => null,
                'remaining_ml' => null,
                'percent' => 0,
                'visual_percent' => 0,
                'goal_status' => 'no_goal',
                'entry_count' => $entryCount,
                'display_unit' => $unit,
                'settings' => null,
                'quick_adds' => WaterIntakeCatalog::QUICK_ADDS,
                'goal_presets' => WaterIntakeCatalog::GOAL_PRESETS_ML,
                'total_label' => $this->formatAmount($total, $unit),
                'goal_label' => null,
                'remaining_label' => null,
            ];
        }

        $goal = $this->goalForDate($userId, $date);
        if ($goal === null) {
            return [
                'has_goal' => true,
                'goal_recorded' => false,
                'date' => $date,
                'total_ml' => $total,
                'goal_ml' => null,
                'remaining_ml' => null,
                'percent' => 0,
                'visual_percent' => 0,
                'goal_status' => 'goal_not_recorded',
                'entry_count' => $entryCount,
                'display_unit' => $unit,
                'settings' => $settings,
                'quick_adds' => WaterIntakeCatalog::QUICK_ADDS,
                'goal_presets' => WaterIntakeCatalog::GOAL_PRESETS_ML,
                'total_label' => $this->formatAmount($total, $unit),
                'goal_label' => 'Not recorded',
                'remaining_label' => '—',
            ];
        }
        $remaining = max(0, $goal - $total);
        $percent = $goal > 0 ? (int) round(($total / $goal) * 100) : 0;
        $visualPercent = min(100, max(0, $percent));

        $status = 'no_intake';
        if ($entryCount === 0 && $total === 0) {
            $status = 'no_intake';
        } elseif ($goal > 0 && $total >= $goal) {
            $status = 'goal_reached';
        } elseif ($total > 0) {
            $status = 'in_progress';
        }

        return [
            'has_goal' => true,
            'goal_recorded' => true,
            'date' => $date,
            'total_ml' => $total,
            'goal_ml' => $goal,
            'remaining_ml' => $remaining,
            'percent' => $percent,
            'visual_percent' => $visualPercent,
            'goal_status' => $status,
            'entry_count' => $entryCount,
            'display_unit' => $unit,
            'settings' => $settings,
            'quick_adds' => WaterIntakeCatalog::QUICK_ADDS,
            'goal_presets' => WaterIntakeCatalog::GOAL_PRESETS_ML,
            'total_label' => $this->formatAmount($total, $unit),
            'goal_label' => $this->formatAmount($goal, $unit),
            'remaining_label' => $this->formatAmount($remaining, $unit),
        ];
    }
}
