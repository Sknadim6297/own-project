<?php

namespace App\Services;

use App\Models\NutritionDayLog;
use App\Models\NutritionFood;
use App\Models\NutritionMealEntry;
use App\Models\NutritionUserGoal;
use App\Models\NutritionUserPackFood;
use App\Models\User;
use App\Services\Nutrition\NutritionCalculator;
use App\Support\Nutrition\NutritionCatalogueAccess;
use App\Support\Nutrition\NutritionCatalog;
use App\Support\Nutrition\NutritionProfileRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NutritionTrackerService
{
    public function __construct(
        private NutritionPortionCalculator $calculator,
        private NutritionCalculator $nutritionCalculator,
        private NutritionCatalogueAccess $catalogueAccess,
    ) {
    }

    public function timezone(): string
    {
        return NutritionCatalog::TIMEZONE;
    }

    public function today(): string
    {
        return CarbonImmutable::now($this->timezone())->toDateString();
    }

    public function dayBounds(string $localDate): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $localDate, $this->timezone())->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }

    public function goalsFor(int $userId): NutritionUserGoal
    {
        $goal = NutritionUserGoal::query()->where('user_id', $userId)->first();
        if ($goal) {
            return $goal;
        }
        $goal = new NutritionUserGoal(['track_only' => true]);
        $goal->user_id = $userId;
        $goal->save();

        return $goal;
    }

    public function updateGoals(int $userId, array $data): NutritionUserGoal
    {
        $goal = $this->goalsFor($userId);
        $trackOnly = (bool) ($data['track_only'] ?? false);
        $goal->track_only = $trackOnly;
        if ($trackOnly) {
            $goal->calories_kcal = null;
            $goal->protein_g = null;
            $goal->carbs_g = null;
            $goal->fat_g = null;
        } else {
            $goal->calories_kcal = isset($data['calories_kcal']) && $data['calories_kcal'] !== ''
                ? (int) $data['calories_kcal'] : null;
            $goal->protein_g = isset($data['protein_g']) && $data['protein_g'] !== ''
                ? $data['protein_g'] : null;
            $goal->carbs_g = isset($data['carbs_g']) && $data['carbs_g'] !== ''
                ? $data['carbs_g'] : null;
            $goal->fat_g = isset($data['fat_g']) && $data['fat_g'] !== ''
                ? $data['fat_g'] : null;
        }
        $goal->save();

        return $goal;
    }

    /**
     * Persist My Target from validated body inputs. Server recalculates all derived values.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveProfile(int $userId, array $input): NutritionUserGoal
    {
        $activity = $input['activity_level'] ?? null;
        if (($activity === null || $activity === '') && array_key_exists('activity_index', $input)) {
            $activity = $input['activity_index'];
        }

        $result = $this->nutritionCalculator->calculate([
            'sex' => $input['sex'],
            'age' => $input['age'],
            'height_cm' => $input['height_cm'],
            'weight_kg' => $input['weight_kg'],
            'activity_level' => $activity,
            'target_mode' => $input['target_mode'] ?? 'recommended',
            'calories_kcal' => $input['calories_kcal'] ?? null,
        ]);

        $goal = $this->goalsFor($userId);
        $goal->sex = $result['sex'];
        $goal->age = $result['age'];
        $goal->height_cm = $result['height_cm'];
        $goal->weight_kg = $result['weight_kg'];
        $goal->activity_level = $result['activity_level'];
        $goal->target_mode = $result['target_mode'];
        $goal->bmr_kcal = round($result['bmr_kcal'], 2);
        $goal->recommended_calories_kcal = $result['recommended_calories_kcal'];
        $goal->calories_kcal = $result['calories_kcal'];
        $goal->protein_g = $result['protein_g'];
        $goal->carbs_g = $result['carbs_g'];
        $goal->fat_g = $result['fat_g'];
        $goal->bmi = round($result['bmi'], 1);
        $goal->bmi_classification = $result['bmi_classification'];
        $goal->track_only = false;
        $goal->save();

        return $goal->fresh();
    }

    public function hasCompleteProfile(?NutritionUserGoal $goal): bool
    {
        if (! $goal) {
            return false;
        }

        return $goal->sex !== null
            && $goal->age !== null
            && $goal->height_cm !== null
            && $goal->weight_kg !== null
            && $goal->activity_level !== null
            && $goal->calories_kcal !== null
            && $goal->target_mode !== null
            && ! $goal->track_only;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentProfile(NutritionUserGoal $goal): array
    {
        $complete = $this->hasCompleteProfile($goal);
        $activityIndex = null;
        if ($goal->activity_level && isset(NutritionCatalog::ACTIVITY_LEVELS[$goal->activity_level])) {
            $activityIndex = (int) NutritionCatalog::ACTIVITY_LEVELS[$goal->activity_level]['index'];
        }

        return [
            'complete' => $complete,
            'sex' => $goal->sex,
            'age' => $goal->age !== null ? (int) $goal->age : null,
            'height_cm' => $goal->height_cm !== null ? (float) $goal->height_cm : null,
            'weight_kg' => $goal->weight_kg !== null ? (float) $goal->weight_kg : null,
            'activity_level' => $goal->activity_level,
            'activity_index' => $activityIndex,
            'target_mode' => $goal->target_mode,
            'bmr_kcal' => $goal->bmr_kcal !== null ? (float) $goal->bmr_kcal : null,
            'recommended_calories_kcal' => $goal->recommended_calories_kcal !== null
                ? (int) $goal->recommended_calories_kcal
                : null,
            'calories_kcal' => $goal->calories_kcal !== null ? (int) $goal->calories_kcal : null,
            'protein_g' => $goal->protein_g !== null ? (int) round((float) $goal->protein_g) : null,
            'carbs_g' => $goal->carbs_g !== null ? (int) round((float) $goal->carbs_g) : null,
            'fat_g' => $goal->fat_g !== null ? (int) round((float) $goal->fat_g) : null,
            'bmi' => $goal->bmi !== null ? (float) $goal->bmi : null,
            'bmi_classification' => $goal->bmi_classification,
            'track_only' => (bool) $goal->track_only,
        ];
    }

    /**
     * Store guest My Target inputs in the session (not localStorage). Recalculated on login save.
     *
     * @param  array<string, mixed>  $input
     */
    public function stashPendingProfile(array $input): void
    {
        $activity = $input['activity_level'] ?? null;
        if (($activity === null || $activity === '') && array_key_exists('activity_index', $input)) {
            $activity = $input['activity_index'];
        }

        // Validate inputs via calculator; store only body/target inputs (not client-derived macros).
        $result = $this->nutritionCalculator->calculate([
            'sex' => $input['sex'],
            'age' => $input['age'],
            'height_cm' => $input['height_cm'],
            'weight_kg' => $input['weight_kg'],
            'activity_level' => $activity,
            'target_mode' => $input['target_mode'] ?? 'recommended',
            'calories_kcal' => $input['calories_kcal'] ?? null,
        ]);

        $payload = [
            'sex' => $result['sex'],
            'age' => $result['age'],
            'height_cm' => $result['height_cm'],
            'weight_kg' => $result['weight_kg'],
            'activity_level' => $result['activity_level'],
            'target_mode' => $result['target_mode'],
            'stored_at' => time(),
        ];
        if ($result['target_mode'] === 'custom') {
            $payload['calories_kcal'] = $result['calories_kcal'];
        }

        session([NutritionProfileRules::PENDING_SESSION_KEY => $payload]);
    }

    public function consumePendingProfile(int $userId): ?NutritionUserGoal
    {
        $pending = session()->pull(NutritionProfileRules::PENDING_SESSION_KEY);
        if (! is_array($pending) || $pending === []) {
            return null;
        }

        $storedAt = (int) ($pending['stored_at'] ?? 0);
        if ($storedAt <= 0 || (time() - $storedAt) > NutritionProfileRules::PENDING_TTL_SECONDS) {
            return null;
        }
        unset($pending['stored_at']);

        try {
            return $this->saveProfile($userId, $pending);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function addMealEntry(
        int $userId,
        NutritionFood $food,
        string $mealType,
        string $quantity,
        string $unit,
        string $idempotencyKey,
        ?CarbonImmutable $consumedAt = null,
        ?int $servingId = null,
        ?User $accessUser = null,
        ?int $parentEntryId = null,
        ?string $trackingDate = null
    ): NutritionMealEntry {
        if (! isset(NutritionCatalog::MEAL_TYPES[$mealType])) {
            throw new InvalidArgumentException('Meal type is invalid.');
        }
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new InvalidArgumentException('Idempotency key is invalid.');
        }
        $user = $accessUser ?: User::query()->find($userId);
        if (! $this->catalogueAccess->foodIsAccessible($food, $user instanceof User ? $user : null)) {
            throw new InvalidArgumentException('This food is not available for logging.');
        }

        $estimate = $this->calculator->estimate($food, $quantity, $unit, $servingId);
        $consumedAt = ($consumedAt ?? CarbonImmutable::now($this->timezone()))->timezone('UTC');
        $localDate = $trackingDate ?: $consumedAt->timezone($this->timezone())->toDateString();

        return DB::transaction(function () use (
            $userId,
            $food,
            $mealType,
            $quantity,
            $unit,
            $idempotencyKey,
            $consumedAt,
            $estimate,
            $servingId,
            $parentEntryId,
            $localDate
        ) {
            $existing = NutritionMealEntry::query()
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $entry = new NutritionMealEntry([
                'nutrition_food_id' => $food->id,
                'nutrition_food_serving_id' => $servingId,
                'parent_entry_id' => $parentEntryId,
                'meal_type' => $mealType,
                'tracking_date' => $localDate,
                'quantity' => $quantity,
                'unit' => $unit,
                'portion_grams' => $estimate['portion_grams'] ?? null,
                'portion_ml' => $estimate['portion_ml'] ?? null,
                'consumed_at' => $consumedAt,
                'food_name_snapshot' => $food->name,
                'brand_snapshot' => $food->brand,
                'serving_label_snapshot' => $estimate['serving_label'] ?? null,
                'calories_kcal_snapshot' => $estimate['calories_kcal'],
                'protein_g_snapshot' => $estimate['protein_g'],
                'carbs_g_snapshot' => $estimate['carbs_g'],
                'fat_g_snapshot' => $estimate['fat_g'],
                'fibre_g_snapshot' => $estimate['fibre_g'],
                'incomplete_nutrients' => $estimate['incomplete'],
                'idempotency_key' => $idempotencyKey,
            ]);
            $entry->user_id = $userId;
            $entry->save();

            return $entry;
        });
    }

    public function addPackMealEntry(
        int $userId,
        NutritionUserPackFood $pack,
        string $mealType,
        string $quantity,
        string $unit,
        string $idempotencyKey,
        ?CarbonImmutable $consumedAt = null,
        ?string $trackingDate = null
    ): NutritionMealEntry {
        if ((int) $pack->user_id !== $userId) {
            throw new InvalidArgumentException('This pack does not belong to your account.');
        }
        if (! isset(NutritionCatalog::MEAL_TYPES[$mealType])) {
            throw new InvalidArgumentException('Meal type is invalid.');
        }

        $estimate = $this->calculator->estimatePack($pack, $quantity, $unit);
        $consumedAt = ($consumedAt ?? CarbonImmutable::now($this->timezone()))->timezone('UTC');
        $localDate = $trackingDate ?: $consumedAt->timezone($this->timezone())->toDateString();

        return DB::transaction(function () use ($userId, $pack, $mealType, $quantity, $unit, $idempotencyKey, $consumedAt, $estimate, $localDate) {
            $existing = NutritionMealEntry::query()
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $entry = new NutritionMealEntry([
                'nutrition_user_pack_food_id' => $pack->id,
                'meal_type' => $mealType,
                'tracking_date' => $localDate,
                'quantity' => $quantity,
                'unit' => $unit,
                'portion_grams' => $estimate['portion_grams'] ?? null,
                'portion_ml' => $estimate['portion_ml'] ?? null,
                'consumed_at' => $consumedAt,
                'food_name_snapshot' => $pack->name,
                'brand_snapshot' => $pack->brand,
                'serving_label_snapshot' => $unit === 'g' || $unit === 'ml' ? $quantity.' '.$unit : 'serving',
                'calories_kcal_snapshot' => $estimate['calories_kcal'],
                'protein_g_snapshot' => $estimate['protein_g'],
                'carbs_g_snapshot' => $estimate['carbs_g'],
                'fat_g_snapshot' => $estimate['fat_g'],
                'fibre_g_snapshot' => $estimate['fibre_g'],
                'incomplete_nutrients' => $estimate['incomplete'],
                'idempotency_key' => $idempotencyKey,
            ]);
            $entry->user_id = $userId;
            $entry->save();

            return $entry;
        });
    }

    public function updateMealEntry(
        NutritionMealEntry $entry,
        NutritionFood $food,
        string $quantity,
        string $unit,
        ?int $servingId = null,
        ?string $mealType = null,
        ?User $accessUser = null
    ): NutritionMealEntry {
        $user = $accessUser ?: User::query()->find($entry->user_id);
        // Editing an existing log may reopen an unpublished catalogue food the user already logged.
        if (! $this->catalogueAccess->foodIsReadableForUser($food, $user instanceof User ? $user : null)) {
            throw new InvalidArgumentException('This food is not available for logging.');
        }
        $estimate = $this->calculator->estimate($food, $quantity, $unit, $servingId);
        if ($mealType !== null) {
            if (! isset(NutritionCatalog::MEAL_TYPES[$mealType])) {
                throw new InvalidArgumentException('Meal type is invalid.');
            }
            $entry->meal_type = $mealType;
        }
        $entry->nutrition_food_id = $food->id;
        $entry->nutrition_food_serving_id = $servingId;
        $entry->nutrition_user_pack_food_id = null;
        $entry->quantity = $quantity;
        $entry->unit = $unit;
        $entry->portion_grams = $estimate['portion_grams'] ?? null;
        $entry->portion_ml = $estimate['portion_ml'] ?? null;
        $entry->food_name_snapshot = $food->name;
        $entry->brand_snapshot = $food->brand;
        $entry->serving_label_snapshot = $estimate['serving_label'] ?? null;
        $entry->calories_kcal_snapshot = $estimate['calories_kcal'];
        $entry->protein_g_snapshot = $estimate['protein_g'];
        $entry->carbs_g_snapshot = $estimate['carbs_g'];
        $entry->fat_g_snapshot = $estimate['fat_g'];
        $entry->fibre_g_snapshot = $estimate['fibre_g'];
        $entry->incomplete_nutrients = $estimate['incomplete'];
        $entry->save();

        return $entry;
    }

    public function updatePackMealEntry(
        NutritionMealEntry $entry,
        NutritionUserPackFood $pack,
        string $quantity,
        string $unit,
        ?string $mealType = null
    ): NutritionMealEntry {
        if ((int) $pack->user_id !== (int) $entry->user_id) {
            throw new InvalidArgumentException('This pack does not belong to your account.');
        }
        $estimate = $this->calculator->estimatePack($pack, $quantity, $unit);
        if ($mealType !== null) {
            if (! isset(NutritionCatalog::MEAL_TYPES[$mealType])) {
                throw new InvalidArgumentException('Meal type is invalid.');
            }
            $entry->meal_type = $mealType;
        }
        $entry->nutrition_user_pack_food_id = $pack->id;
        $entry->nutrition_food_id = null;
        $entry->nutrition_food_serving_id = null;
        $entry->quantity = $quantity;
        $entry->unit = $unit;
        $entry->portion_grams = $estimate['portion_grams'] ?? null;
        $entry->portion_ml = $estimate['portion_ml'] ?? null;
        $entry->food_name_snapshot = $pack->name;
        $entry->brand_snapshot = $pack->brand;
        $entry->serving_label_snapshot = $unit === 'g' || $unit === 'ml' ? $quantity.' '.$unit : 'serving';
        $entry->calories_kcal_snapshot = $estimate['calories_kcal'];
        $entry->protein_g_snapshot = $estimate['protein_g'];
        $entry->carbs_g_snapshot = $estimate['carbs_g'];
        $entry->fat_g_snapshot = $estimate['fat_g'];
        $entry->fibre_g_snapshot = $estimate['fibre_g'];
        $entry->incomplete_nutrients = $estimate['incomplete'];
        $entry->save();

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function savePackFood(int $userId, array $data): NutritionUserPackFood
    {
        $pack = new NutritionUserPackFood([
            'user_id' => $userId,
            'name' => $data['name'],
            'brand' => $data['brand'] ?? null,
            'pack_size' => $data['pack_size'] ?? null,
            'pack_size_unit' => $data['pack_size_unit'] ?? null,
            'serving_size' => $data['serving_size'],
            'serving_size_unit' => $data['serving_size_unit'] ?? 'g',
            'label_basis' => $data['label_basis'] ?? 'per_100g',
            'calories_kcal' => $data['calories_kcal'],
            'protein_g' => $data['protein_g'] ?? null,
            'carbs_g' => $data['carbs_g'] ?? null,
            'fat_g' => $data['fat_g'] ?? null,
            'fibre_g' => $data['fibre_g'] ?? null,
        ]);
        $pack->save();

        return $pack;
    }

    /**
     * @return Collection<int, NutritionUserPackFood>
     */
    public function packsForUser(int $userId): Collection
    {
        return NutritionUserPackFood::query()
            ->ownedBy($userId)
            ->orderByDesc('updated_at')
            ->get();
    }

    /**
     * @return array<int, int> food_id => use_count
     */
    public function frequencyMapForUser(int $userId): array
    {
        return NutritionMealEntry::query()
            ->where('user_id', $userId)
            ->whereNotNull('nutrition_food_id')
            ->whereNull('parent_entry_id')
            ->selectRaw('nutrition_food_id, COUNT(*) as use_count')
            ->groupBy('nutrition_food_id')
            ->pluck('use_count', 'nutrition_food_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    public function deleteMealEntry(NutritionMealEntry $entry): void
    {
        $entry->delete();
    }

    public function dayEntries(int $userId, string $localDate): Collection
    {
        [$start, $end] = $this->dayBounds($localDate);

        return NutritionMealEntry::query()
            ->with('sideEntries')
            ->where('user_id', $userId)
            ->where(function ($q) use ($start, $end, $localDate) {
                $q->where(function ($inner) use ($localDate) {
                    $inner->whereNotNull('tracking_date')
                        ->whereDate('tracking_date', $localDate);
                })->orWhere(function ($inner) use ($start, $end) {
                    $inner->whereNull('tracking_date')
                        ->where('consumed_at', '>=', $start)
                        ->where('consumed_at', '<', $end);
                });
            })
            ->orderBy('consumed_at')
            ->orderBy('id')
            ->get();
    }

    public function dayLogFor(int $userId, string $localDate): ?NutritionDayLog
    {
        return NutritionDayLog::query()
            ->ownedBy($userId)
            ->whereDate('tracking_date', $localDate)
            ->first();
    }

    /**
     * Targets for a tracking date.
     * Saved day-log snapshots win. Otherwise fall back to the current profile target
     * (not invented historical body measurements; not written back into history).
     *
     * @return array{
     *     calories_kcal: ?int,
     *     protein_g: ?int,
     *     carbs_g: ?int,
     *     fat_g: ?int,
     *     source: 'day_log'|'profile'|'none'
     * }
     */
    public function targetsForDate(int $userId, string $localDate, ?NutritionUserGoal $goal = null): array
    {
        $log = $this->dayLogFor($userId, $localDate);
        if ($log && $log->is_saved && $log->calories_target_snapshot !== null) {
            return [
                'calories_kcal' => (int) $log->calories_target_snapshot,
                'protein_g' => $log->protein_target_snapshot !== null ? (int) round((float) $log->protein_target_snapshot) : null,
                'carbs_g' => $log->carbs_target_snapshot !== null ? (int) round((float) $log->carbs_target_snapshot) : null,
                'fat_g' => $log->fat_target_snapshot !== null ? (int) round((float) $log->fat_target_snapshot) : null,
                'source' => 'day_log',
            ];
        }

        $goal = $goal ?: $this->goalsFor($userId);
        if ($goal->calories_kcal !== null) {
            return [
                'calories_kcal' => (int) $goal->calories_kcal,
                'protein_g' => $goal->protein_g !== null ? (int) round((float) $goal->protein_g) : null,
                'carbs_g' => $goal->carbs_g !== null ? (int) round((float) $goal->carbs_g) : null,
                'fat_g' => $goal->fat_g !== null ? (int) round((float) $goal->fat_g) : null,
                'source' => 'profile',
            ];
        }

        return [
            'calories_kcal' => null,
            'protein_g' => null,
            'carbs_g' => null,
            'fat_g' => null,
            'source' => 'none',
        ];
    }

    public function daySummary(int $userId, string $localDate): array
    {
        $entries = $this->dayEntries($userId, $localDate);
        $totals = $this->sumEntries($entries);
        $byMeal = [];
        foreach (NutritionCatalog::MEAL_TYPES as $key => $label) {
            $mealEntries = $entries->where('meal_type', $key)->values();
            $byMeal[$key] = [
                'label' => $label,
                'entries' => $mealEntries,
                'totals' => $this->sumEntries($mealEntries),
            ];
        }

        $log = $this->dayLogFor($userId, $localDate);
        $targets = $this->targetsForDate($userId, $localDate);

        return [
            'date' => $localDate,
            'entries' => $entries,
            'totals' => $totals,
            'by_meal' => $byMeal,
            'has_entries' => $entries->isNotEmpty(),
            'has_incomplete' => $entries->contains(fn ($e) => $e->incomplete_nutrients),
            'is_saved' => (bool) ($log?->is_saved),
            'day_log' => $log,
            'targets' => $targets,
        ];
    }

    /**
     * Explicit Save Day — upserts NutritionDayLog with current profile target snapshots.
     * Does not duplicate meal entries (those persist on Add Food).
     */
    public function saveDay(int $userId, string $localDate): NutritionDayLog
    {
        $this->assertNotFutureDate($localDate);
        $summary = $this->daySummary($userId, $localDate);
        if (! $summary['has_entries']) {
            throw new InvalidArgumentException('Add a food first.');
        }

        $goal = $this->goalsFor($userId);
        if ($goal->calories_kcal === null) {
            throw new InvalidArgumentException('Set your nutrition target before saving a day.');
        }

        return DB::transaction(function () use ($userId, $localDate, $goal) {
            $log = NutritionDayLog::query()->firstOrNew([
                'user_id' => $userId,
                'tracking_date' => $localDate,
            ]);
            $log->is_saved = true;
            $log->calories_target_snapshot = (int) $goal->calories_kcal;
            $log->protein_target_snapshot = $goal->protein_g;
            $log->carbs_target_snapshot = $goal->carbs_g;
            $log->fat_target_snapshot = $goal->fat_g;
            $log->save();

            return $log->fresh();
        });
    }

    /**
     * New Day — clears meal entries for the selected date only (HTML: clear and start fresh).
     */
    public function clearDay(int $userId, string $localDate): void
    {
        $this->assertNotFutureDate($localDate);

        DB::transaction(function () use ($userId, $localDate) {
            $this->deleteEntriesForDate($userId, $localDate);
            $log = $this->dayLogFor($userId, $localDate);
            if ($log) {
                $log->is_saved = false;
                $log->calories_target_snapshot = null;
                $log->protein_target_snapshot = null;
                $log->carbs_target_snapshot = null;
                $log->fat_target_snapshot = null;
                $log->save();
            }
        });
    }

    /**
     * History Delete Day — removes meal entries and the day log for that date only.
     */
    public function deleteDay(int $userId, string $localDate): void
    {
        $this->assertNotFutureDate($localDate);

        DB::transaction(function () use ($userId, $localDate) {
            $this->deleteEntriesForDate($userId, $localDate);
            NutritionDayLog::query()
                ->ownedBy($userId)
                ->whereDate('tracking_date', $localDate)
                ->delete();
        });
    }

    /**
     * Days with logged food for History cards (newest first).
     *
     * @return list<array<string, mixed>>
     */
    public function historyDays(int $userId, int $limit = 60): array
    {
        $dates = NutritionMealEntry::query()
            ->where('user_id', $userId)
            ->whereNull('parent_entry_id')
            ->whereNotNull('tracking_date')
            ->select('tracking_date')
            ->distinct()
            ->orderByDesc('tracking_date')
            ->limit($limit)
            ->pluck('tracking_date')
            ->map(fn ($d) => CarbonImmutable::parse($d, $this->timezone())->toDateString())
            ->unique()
            ->values();

        // Include legacy rows that only have consumed_at.
        if ($dates->count() < $limit) {
            $legacy = NutritionMealEntry::query()
                ->where('user_id', $userId)
                ->whereNull('parent_entry_id')
                ->whereNull('tracking_date')
                ->whereNotNull('consumed_at')
                ->get(['consumed_at'])
                ->map(fn ($e) => $e->consumed_at
                    ? $e->consumed_at->timezone($this->timezone())->toDateString()
                    : null)
                ->filter()
                ->unique()
                ->sortDesc()
                ->values();
            $dates = $dates->merge($legacy)->unique()->sortDesc()->take($limit)->values();
        }

        $out = [];
        foreach ($dates as $date) {
            $summary = $this->daySummary($userId, $date);
            if (! $summary['has_entries']) {
                continue;
            }
            $parentCount = $summary['entries']->whereNull('parent_entry_id')->count();
            $out[] = [
                'date' => $date,
                'is_saved' => $summary['is_saved'],
                'targets' => $summary['targets'],
                'totals' => $summary['totals'],
                'item_count' => $parentCount,
                'has_incomplete' => $summary['has_incomplete'],
            ];
        }

        return $out;
    }

    public function weekTrends(int $userId, string $endLocalDate): array
    {
        $end = CarbonImmutable::createFromFormat('Y-m-d', $endLocalDate, $this->timezone())->startOfDay();
        $start = $end->subDays(6);
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $start->addDays($i);
            $date = $day->toDateString();
            $summary = $this->daySummary($userId, $date);
            $targets = $summary['targets'];
            $days[] = [
                'date' => $date,
                'label' => $day->format('D'),
                'calories' => $summary['totals']['calories_kcal'] !== null
                    ? (float) $summary['totals']['calories_kcal']
                    : null,
                'protein_g' => $summary['totals']['protein_g'] !== null
                    ? (float) $summary['totals']['protein_g']
                    : null,
                'carbs_g' => $summary['totals']['carbs_g'] !== null
                    ? (float) $summary['totals']['carbs_g']
                    : null,
                'fat_g' => $summary['totals']['fat_g'] !== null
                    ? (float) $summary['totals']['fat_g']
                    : null,
                'fibre_g' => $summary['totals']['fibre_g'] !== null
                    ? (float) $summary['totals']['fibre_g']
                    : null,
                'has_entries' => $summary['has_entries'],
                'is_saved' => $summary['is_saved'],
                'incomplete' => $summary['has_incomplete'],
                'target_calories' => $targets['calories_kcal'],
                'targets' => $targets,
                'by_meal' => collect($summary['by_meal'])->mapWithKeys(
                    fn ($m, $k) => [$k => $m['totals']['calories_kcal']]
                )->all(),
            ];
        }

        return $days;
    }

    private function deleteEntriesForDate(int $userId, string $localDate): void
    {
        $entries = $this->dayEntries($userId, $localDate);
        // Delete child sides first (FK is nullOnDelete, not cascade).
        $childIds = $entries->whereNotNull('parent_entry_id')->pluck('id');
        if ($childIds->isNotEmpty()) {
            NutritionMealEntry::query()->where('user_id', $userId)->whereIn('id', $childIds)->delete();
        }
        $parentIds = $entries->whereNull('parent_entry_id')->pluck('id');
        if ($parentIds->isNotEmpty()) {
            // Any remaining children linked to these parents.
            NutritionMealEntry::query()
                ->where('user_id', $userId)
                ->whereIn('parent_entry_id', $parentIds)
                ->delete();
            NutritionMealEntry::query()->where('user_id', $userId)->whereIn('id', $parentIds)->delete();
        }
    }

    private function assertNotFutureDate(string $localDate): void
    {
        if ($localDate > $this->today()) {
            throw new InvalidArgumentException('Future tracking dates are not allowed.');
        }
        try {
            CarbonImmutable::createFromFormat('Y-m-d', $localDate, $this->timezone());
        } catch (\Throwable) {
            throw new InvalidArgumentException('Tracking date is invalid.');
        }
    }

    /**
     * Account-specific frequent catalogue foods derived from meal-entry history.
     * Matches the latest client display limit (eight items). No separate frequency table.
     *
     * @return Collection<int, NutritionFood>
     */
    public function frequentFoodsForUser(int $userId, ?int $limit = null): Collection
    {
        $limit = $limit ?? NutritionCatalog::FREQUENT_FOODS_LIMIT;

        $ranked = NutritionMealEntry::query()
            ->where('user_id', $userId)
            ->whereNotNull('nutrition_food_id')
            ->whereNull('parent_entry_id')
            ->selectRaw('nutrition_food_id, COUNT(*) as use_count, MAX(consumed_at) as last_used_at')
            ->groupBy('nutrition_food_id')
            ->orderByDesc('use_count')
            ->orderByDesc('last_used_at')
            ->limit($limit)
            ->get();

        if ($ranked->isEmpty()) {
            return collect();
        }

        $user = User::query()->find($userId);
        $foods = NutritionFood::query()
            ->with(['servings' => fn ($q) => $q->orderBy('display_order')->orderBy('id')])
            ->whereIn('id', $ranked->pluck('nutrition_food_id'))
            ->get()
            ->filter(fn (NutritionFood $food) => $this->catalogueAccess->foodIsAccessible(
                $food,
                $user instanceof User ? $user : null
            ))
            ->keyBy('id');

        return $ranked
            ->map(fn ($row) => $foods->get($row->nutrition_food_id))
            ->filter()
            ->values();
    }

    private function sumEntries(Collection $entries): array
    {
        $sum = function (string $field) use ($entries): ?string {
            $values = $entries->pluck($field)->filter(fn ($v) => $v !== null);
            if ($values->isEmpty()) {
                return null;
            }
            $total = '0';
            foreach ($values as $value) {
                $total = bcadd($total, (string) $value, 4);
            }

            return $total;
        };

        return [
            'calories_kcal' => $sum('calories_kcal_snapshot'),
            'protein_g' => $sum('protein_g_snapshot'),
            'carbs_g' => $sum('carbs_g_snapshot'),
            'fat_g' => $sum('fat_g_snapshot'),
            'fibre_g' => $sum('fibre_g_snapshot'),
        ];
    }
}
