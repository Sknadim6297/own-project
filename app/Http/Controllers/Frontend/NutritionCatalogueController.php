<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\NutritionFood;
use App\Models\NutritionUserPackFood;
use App\Models\Tool;
use App\Services\Nutrition\NutritionFoodSearchService;
use App\Services\NutritionPortionCalculator;
use App\Services\NutritionTrackerService;
use App\Support\Nutrition\NutritionCatalogueAccess;
use App\Support\Nutrition\NutritionCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class NutritionCatalogueController extends Controller
{
    /** @var array<string, string> */
    private const MEAL_SHORT = [
        'b' => 'breakfast',
        'l' => 'lunch',
        's' => 'snacks',
        'd' => 'dinner',
        'breakfast' => 'breakfast',
        'lunch' => 'lunch',
        'snacks' => 'snacks',
        'dinner' => 'dinner',
    ];

    public function __construct(
        private NutritionFoodSearchService $search,
        private NutritionTrackerService $tracker,
        private NutritionPortionCalculator $calculator,
        private NutritionCatalogueAccess $access,
    ) {
    }

    public function search(Request $request): JsonResponse
    {
        $this->requireOpen();
        $user = Auth::guard('user')->user();
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', 'string', 'max:40'],
            'brand' => ['nullable', 'string', 'max:120'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $freq = $user ? $this->tracker->frequencyMapForUser((int) $user->id) : [];
        $result = $this->search->search(
            $user,
            trim((string) ($data['q'] ?? '')),
            (string) ($data['filter'] ?? 'All'),
            $data['brand'] ?? null,
            (int) ($data['offset'] ?? 0),
            (int) ($data['limit'] ?? 60),
            $freq
        );

        return response()->json([
            'status' => 'success',
            'preview' => $result['preview'],
            'close' => $result['close'],
            'total' => $result['total'],
            'items' => $result['items'],
        ]);
    }

    public function ideas(Request $request): JsonResponse
    {
        $this->requireOpen();
        $data = $request->validate([
            'meal' => ['required', 'string', Rule::in(array_keys(self::MEAL_SHORT))],
            'cuisine' => ['required', 'string', 'max:80'],
        ]);
        $meal = self::MEAL_SHORT[$data['meal']];
        $items = $this->search->mealIdeas(Auth::guard('user')->user(), $meal, $data['cuisine']);

        return response()->json([
            'status' => 'success',
            'preview' => $this->access->canPreviewDrafts(Auth::guard('user')->user()),
            'items' => $items,
        ]);
    }

    public function frequent(): JsonResponse
    {
        $this->requireOpen();
        $user = Auth::guard('user')->user();
        if (! $user) {
            return response()->json(['status' => 'success', 'items' => []]);
        }
        $foods = $this->tracker->frequentFoodsForUser((int) $user->id);
        $preview = $this->access->canPreviewDrafts($user);
        $freq = $this->tracker->frequencyMapForUser((int) $user->id);
        $items = $foods
            ->filter(fn ($f) => $this->access->foodIsAccessible($f, $user))
            ->map(fn ($f) => $this->search->presentFoodCard($f->loadMissing('servings'), $preview, $freq))
            ->values();

        return response()->json(['status' => 'success', 'items' => $items]);
    }

    public function brands(): JsonResponse
    {
        $this->requireOpen();

        return response()->json([
            'status' => 'success',
            'items' => $this->search->topBrands(Auth::guard('user')->user(), 40),
        ]);
    }

    public function showFood(NutritionFood $food): JsonResponse
    {
        $this->requireOpen();
        $user = Auth::guard('user')->user();
        if (! $this->access->foodIsReadableForUser($food, $user)) {
            return response()->json(['status' => 'error', 'message' => 'Food is not available.'], 404);
        }

        $food->load([
            'servings' => fn ($q) => $q->orderBy('display_order')->orderBy('id'),
            'plateComponents' => fn ($q) => $q->orderBy('display_order'),
            'sideOptions.sideFood.servings',
        ]);

        $preview = $this->access->canPreviewDrafts($user);
        $sides = [];
        foreach ($food->sideOptions as $opt) {
            $side = $opt->sideFood;
            // Sides follow normal catalogue visibility (not historical reopen).
            if (! $side || ! $this->access->foodIsAccessible($side, $user)) {
                continue;
            }
            $side->loadMissing(['servings' => fn ($q) => $q->orderBy('display_order')->orderBy('id')]);
            $sides[] = $this->presentFoodDetail($side, $preview);
        }

        return response()->json([
            'status' => 'success',
            'preview' => $preview,
            'food' => $this->presentFoodDetail($food, $preview),
            'sides' => $sides,
        ]);
    }

    public function portion(Request $request): JsonResponse
    {
        $this->requireOpen();
        $data = $request->validate([
            'food_id' => ['nullable', 'integer', 'exists:nutrition_foods,id'],
            'pack_id' => ['nullable', 'integer', 'exists:nutrition_user_pack_foods,id'],
            'quantity' => ['required'],
            'unit' => ['required', 'string', 'max:40'],
            'serving_id' => ['nullable', 'integer'],
        ]);

        try {
            if (! empty($data['pack_id'])) {
                $user = Auth::guard('user')->user();
                if (! $user) {
                    return response()->json(['status' => 'error', 'message' => 'Sign in to use My Packs.'], 401);
                }
                $pack = NutritionUserPackFood::query()->findOrFail($data['pack_id']);
                if ((int) $pack->user_id !== (int) $user->id) {
                    return response()->json(['status' => 'error', 'message' => 'Pack not found.'], 404);
                }
                $estimate = $this->calculator->estimatePack($pack, (string) $data['quantity'], (string) $data['unit']);
            } else {
                $food = NutritionFood::query()->with('servings')->findOrFail($data['food_id']);
                if (! $this->access->foodIsReadableForUser($food, Auth::guard('user')->user())) {
                    return response()->json(['status' => 'error', 'message' => 'Food is not available.'], 404);
                }
                $estimate = $this->calculator->estimate(
                    $food,
                    (string) $data['quantity'],
                    (string) $data['unit'],
                    isset($data['serving_id']) ? (int) $data['serving_id'] : null
                );
            }
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'portion' => $this->presentPortion($estimate),
        ]);
    }

    public function packsIndex(): JsonResponse
    {
        $this->requireOpen();
        $user = Auth::guard('user')->user();
        if (! $user) {
            return response()->json(['status' => 'success', 'items' => [], 'authenticated' => false]);
        }
        $items = $this->tracker->packsForUser((int) $user->id)->map(fn ($p) => $this->presentPack($p))->values();

        return response()->json(['status' => 'success', 'authenticated' => true, 'items' => $items]);
    }

    public function packsStore(Request $request): JsonResponse
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:80'],
            'serving_size' => ['required', 'numeric', 'min:1', 'max:1000'],
            'serving_size_unit' => ['required', 'string', Rule::in(['g', 'ml'])],
            'pack_size' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'pack_size_unit' => ['nullable', 'string', Rule::in(['g', 'ml'])],
            'label_basis' => ['required', 'string', Rule::in(['per_100g', 'per_100ml'])],
            'calories_kcal' => ['required', 'numeric', 'min:0', 'max:900'],
            'protein_g' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'carbs_g' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fat_g' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fibre_g' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        if (($data['serving_size_unit'] === 'ml' && $data['label_basis'] !== 'per_100ml')
            || ($data['serving_size_unit'] === 'g' && $data['label_basis'] !== 'per_100g')) {
            // Allow mismatch only when clearly same family; otherwise force basis from unit.
            $data['label_basis'] = $data['serving_size_unit'] === 'ml' ? 'per_100ml' : 'per_100g';
        }

        $pack = $this->tracker->savePackFood((int) Auth::guard('user')->id(), $data);

        return response()->json([
            'status' => 'success',
            'pack' => $this->presentPack($pack),
        ], 201);
    }

    public function packsDestroy(NutritionUserPackFood $pack): JsonResponse
    {
        $this->requireOpenAuth();
        if ((int) $pack->user_id !== (int) Auth::guard('user')->id()) {
            return response()->json(['status' => 'error', 'message' => 'Pack not found.'], 404);
        }
        $pack->delete();

        return response()->json(['status' => 'success']);
    }

    public function day(Request $request): JsonResponse
    {
        $this->requireOpen();
        $user = Auth::guard('user')->user();
        if (! $user) {
            return response()->json(['status' => 'success', 'authenticated' => false, 'entries' => []]);
        }
        $date = $this->parseTrackingDate($request->query('date'));
        if ($date > $this->tracker->today()) {
            $date = $this->tracker->today();
        }
        $summary = $this->tracker->daySummary((int) $user->id, $date);
        $entries = $summary['entries']
            ->filter(fn ($e) => $e->parent_entry_id === null)
            ->map(function ($entry) {
                $payload = $this->presentEntry($entry);
                $payload['sides'] = $entry->sideEntries->map(fn ($s) => $this->presentEntry($s))->values()->all();

                return $payload;
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'authenticated' => true,
            'date' => $date,
            'today' => $this->tracker->today(),
            'entries' => $entries,
            'totals' => $this->presentTotals($summary['totals']),
            'targets' => $summary['targets'],
            'is_saved' => $summary['is_saved'],
            'has_incomplete' => $summary['has_incomplete'],
        ]);
    }

    public function history(): JsonResponse
    {
        $this->requireOpen();
        $user = Auth::guard('user')->user();
        if (! $user) {
            return response()->json([
                'status' => 'success',
                'authenticated' => false,
                'week' => [],
                'days' => [],
                'current_target' => null,
            ]);
        }

        $userId = (int) $user->id;
        $today = $this->tracker->today();
        $week = $this->tracker->weekTrends($userId, $today);
        $days = $this->tracker->historyDays($userId, 60);
        $goal = $this->tracker->goalsFor($userId);
        $profile = $this->tracker->presentProfile($goal);

        return response()->json([
            'status' => 'success',
            'authenticated' => true,
            'today' => $today,
            'week' => $week,
            'days' => array_map(function (array $row) {
                return [
                    'date' => $row['date'],
                    'is_saved' => $row['is_saved'],
                    'item_count' => $row['item_count'],
                    'has_incomplete' => $row['has_incomplete'],
                    'targets' => $row['targets'],
                    'totals' => $this->presentTotals($row['totals']),
                ];
            }, $days),
            'current_target' => [
                'calories_kcal' => $profile['calories_kcal'],
                'protein_g' => $profile['protein_g'],
                'carbs_g' => $profile['carbs_g'],
                'fat_g' => $profile['fat_g'],
            ],
        ]);
    }

    public function saveDay(Request $request): JsonResponse
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'tracking_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $date = $this->parseTrackingDate($data['tracking_date']);
            $log = $this->tracker->saveDay((int) Auth::guard('user')->id(), $date);
            $summary = $this->tracker->daySummary((int) Auth::guard('user')->id(), $date);
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'saved' => true,
            'date' => $date,
            'is_saved' => true,
            'targets' => $summary['targets'],
            'totals' => $this->presentTotals($summary['totals']),
            'day_log_id' => (int) $log->id,
            'message' => 'Day saved to history',
        ]);
    }

    public function clearDay(Request $request): JsonResponse
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'tracking_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $date = $this->parseTrackingDate($data['tracking_date']);
            $summary = $this->tracker->daySummary((int) Auth::guard('user')->id(), $date);
            if (! $summary['has_entries']) {
                return response()->json([
                    'status' => 'success',
                    'cleared' => false,
                    'already_empty' => true,
                    'date' => $date,
                    'message' => 'This day is already empty',
                ]);
            }
            $this->tracker->clearDay((int) Auth::guard('user')->id(), $date);
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'cleared' => true,
            'date' => $date,
            'message' => 'Day cleared',
        ]);
    }

    public function deleteDay(Request $request): JsonResponse
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'tracking_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $date = $this->parseTrackingDate($data['tracking_date']);
            $this->tracker->deleteDay((int) Auth::guard('user')->id(), $date);
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'deleted' => true,
            'date' => $date,
            'message' => 'Day deleted',
        ]);
    }

    public function addFood(Request $request): JsonResponse
    {
        $this->requireOpenAuth();
        $user = Auth::guard('user')->user();
        $data = $request->validate([
            'food_id' => ['nullable', 'integer', 'exists:nutrition_foods,id'],
            'pack_id' => ['nullable', 'integer', 'exists:nutrition_user_pack_foods,id'],
            'meal' => ['required', 'string', Rule::in(array_keys(self::MEAL_SHORT))],
            'quantity' => ['required'],
            'unit' => ['required', 'string', 'max:40'],
            'serving_id' => ['nullable', 'integer'],
            'tracking_date' => ['nullable', 'date_format:Y-m-d'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'entry_id' => ['nullable', 'integer', 'exists:nutrition_meal_entries,id'],
            'sides' => ['nullable', 'array', 'max:20'],
            'sides.*.food_id' => ['required_with:sides', 'integer', 'exists:nutrition_foods,id'],
            'sides.*.quantity' => ['required_with:sides'],
            'sides.*.serving_id' => ['nullable', 'integer'],
            'sides.*.unit' => ['nullable', 'string', 'max:40'],
        ]);

        if (empty($data['food_id']) && empty($data['pack_id'])) {
            return response()->json(['status' => 'error', 'message' => 'Select a food or pack.'], 422);
        }

        $meal = self::MEAL_SHORT[$data['meal']];
        $idempotency = $data['idempotency_key'] ?? (string) Str::uuid();
        $trackingDate = $data['tracking_date'] ?? $this->tracker->today();
        $consumedAt = CarbonImmutable::createFromFormat('Y-m-d', $trackingDate, NutritionCatalog::TIMEZONE)
            ->setTime(12, 0);

        try {
            if (! empty($data['entry_id'])) {
                $entry = \App\Models\NutritionMealEntry::query()->findOrFail($data['entry_id']);
                if ((int) $entry->user_id !== (int) $user->id) {
                    return response()->json(['status' => 'error', 'message' => 'Entry not found.'], 404);
                }
                if (! empty($data['pack_id'])) {
                    $pack = NutritionUserPackFood::query()->findOrFail($data['pack_id']);
                    $entry = $this->tracker->updatePackMealEntry(
                        $entry,
                        $pack,
                        (string) $data['quantity'],
                        (string) $data['unit'],
                        $meal
                    );
                    $entry->sideEntries()->delete();

                    return response()->json([
                        'status' => 'success',
                        'saved' => true,
                        'entry' => $this->presentEntry($entry),
                        'sides' => [],
                    ]);
                }
                $food = NutritionFood::query()->with('servings')->findOrFail($data['food_id']);
                $entry = $this->tracker->updateMealEntry(
                    $entry,
                    $food,
                    (string) $data['quantity'],
                    (string) $data['unit'],
                    isset($data['serving_id']) ? (int) $data['serving_id'] : null,
                    $meal,
                    $user
                );
                // Replace sides: delete previous child sides then recreate.
                $entry->sideEntries()->delete();
                $sides = $this->persistSides(
                    (int) $user->id,
                    $entry,
                    $meal,
                    $data['sides'] ?? [],
                    $consumedAt,
                    $trackingDate,
                    $user
                );

                return response()->json([
                    'status' => 'success',
                    'saved' => true,
                    'entry' => $this->presentEntry($entry),
                    'sides' => $sides,
                ]);
            }

            if (! empty($data['pack_id'])) {
                $pack = NutritionUserPackFood::query()->findOrFail($data['pack_id']);
                $entry = $this->tracker->addPackMealEntry(
                    (int) $user->id,
                    $pack,
                    $meal,
                    (string) $data['quantity'],
                    (string) $data['unit'],
                    $idempotency,
                    $consumedAt,
                    $trackingDate
                );

                return response()->json([
                    'status' => 'success',
                    'saved' => true,
                    'entry' => $this->presentEntry($entry),
                    'sides' => [],
                ]);
            }

            $food = NutritionFood::query()->with('servings')->findOrFail($data['food_id']);
            $entry = $this->tracker->addMealEntry(
                (int) $user->id,
                $food,
                $meal,
                (string) $data['quantity'],
                (string) $data['unit'],
                $idempotency,
                $consumedAt,
                isset($data['serving_id']) ? (int) $data['serving_id'] : null,
                $user,
                null,
                $trackingDate
            );
            $sides = $this->persistSides(
                (int) $user->id,
                $entry,
                $meal,
                $data['sides'] ?? [],
                $consumedAt,
                $trackingDate,
                $user
            );

            return response()->json([
                'status' => 'success',
                'saved' => true,
                'entry' => $this->presentEntry($entry),
                'sides' => $sides,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $sides
     * @return list<array<string, mixed>>
     */
    private function persistSides(
        int $userId,
        $parent,
        string $meal,
        array $sides,
        CarbonImmutable $consumedAt,
        string $trackingDate,
        $user
    ): array {
        $out = [];
        foreach ($sides as $i => $side) {
            $qty = (float) ($side['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $sideFood = NutritionFood::query()->with('servings')->findOrFail($side['food_id']);
            $unit = (string) ($side['unit'] ?? 'serving');
            $servingId = isset($side['serving_id']) ? (int) $side['serving_id'] : null;
            if ($servingId === null) {
                $serving = $sideFood->servings->first();
                $servingId = $serving?->id;
                $unit = 'serving';
            }
            $child = $this->tracker->addMealEntry(
                $userId,
                $sideFood,
                $meal,
                (string) $qty,
                $unit,
                'side:'.$parent->id.':'.$sideFood->id.':'.$i.':'.$parent->idempotency_key,
                $consumedAt,
                $servingId,
                $user,
                (int) $parent->id,
                $trackingDate
            );
            $out[] = $this->presentEntry($child);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentFoodDetail(NutritionFood $food, bool $preview): array
    {
        $card = $this->search->presentFoodCard($food, $preview);
        $card['reference_basis'] = $food->reference_basis;
        $card['notes'] = $food->notes;
        $card['plate_composition_text'] = $food->plate_composition_text;
        $card['flag_reason'] = $food->flag_reason;
        $card['source_attribution'] = $food->source_attribution;
        $card['source_license'] = $food->source_license;
        $card['nutrients_per_basis'] = [
            'calories_kcal' => $food->calories_kcal !== null ? (float) $food->calories_kcal : null,
            'protein_g' => $food->protein_g !== null ? (float) $food->protein_g : null,
            'carbs_g' => $food->carbs_g !== null ? (float) $food->carbs_g : null,
            'fat_g' => $food->fat_g !== null ? (float) $food->fat_g : null,
            'fibre_g' => $food->fibre_g !== null ? (float) $food->fibre_g : null,
        ];
        $card['components'] = $food->relationLoaded('plateComponents')
            ? $food->plateComponents->map(fn ($c) => [
                'line_text' => $c->line_text,
                'component_name' => $c->component_name,
                'quantity_text' => $c->quantity_text,
                'grams_equivalent' => $c->grams_equivalent !== null ? (float) $c->grams_equivalent : null,
                'resolved' => $c->component_food_id !== null,
            ])->values()->all()
            : [];
        $card['servings'] = $food->servings->map(fn ($s) => [
            'id' => (int) $s->id,
            'label' => $s->measure_label ?: $s->label,
            'quantity' => (float) $s->quantity,
            'unit' => $s->unit,
            'equivalent_amount' => $s->equivalent_amount !== null ? (float) $s->equivalent_amount : null,
            'equivalent_unit' => $s->equivalent_unit,
            'is_default' => (bool) $s->is_default,
            'has_measure_nutrients' => $s->calories_kcal !== null,
            'calories_kcal' => $s->calories_kcal !== null ? (float) $s->calories_kcal : null,
            'protein_g' => $s->protein_g !== null ? (float) $s->protein_g : null,
            'carbs_g' => $s->carbs_g !== null ? (float) $s->carbs_g : null,
            'fat_g' => $s->fat_g !== null ? (float) $s->fat_g : null,
            'fibre_g' => $s->fibre_g !== null ? (float) $s->fibre_g : null,
            'supports_grams' => $s->equivalent_unit === 'g' && $s->equivalent_amount !== null,
            'supports_ml' => $s->equivalent_unit === 'ml' && $s->equivalent_amount !== null,
        ])->values()->all();

        return $card;
    }

    /**
     * @param  array<string, mixed>  $estimate
     * @return array<string, mixed>
     */
    private function presentPortion(array $estimate): array
    {
        $round = static fn ($v) => $v === null ? null : (int) round((float) $v);

        return [
            'calories_kcal' => $round($estimate['calories_kcal'] ?? null),
            'protein_g' => $round($estimate['protein_g'] ?? null),
            'carbs_g' => $round($estimate['carbs_g'] ?? null),
            'fat_g' => $round($estimate['fat_g'] ?? null),
            'fibre_g' => $round($estimate['fibre_g'] ?? null),
            'portion_grams' => isset($estimate['portion_grams']) ? (float) $estimate['portion_grams'] : null,
            'portion_ml' => isset($estimate['portion_ml']) ? (float) $estimate['portion_ml'] : null,
            'incomplete' => (bool) ($estimate['incomplete'] ?? false),
            'missing' => $estimate['missing'] ?? [],
            'basis' => $estimate['basis'] ?? null,
            'serving_label' => $estimate['serving_label'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPack(NutritionUserPackFood $pack): array
    {
        return [
            'id' => (int) $pack->id,
            'name' => $pack->name,
            'brand' => $pack->brand,
            'serving_size' => $pack->serving_size !== null ? (float) $pack->serving_size : null,
            'serving_size_unit' => $pack->serving_size_unit,
            'pack_size' => $pack->pack_size !== null ? (float) $pack->pack_size : null,
            'pack_size_unit' => $pack->pack_size_unit,
            'label_basis' => $pack->label_basis,
            'calories_kcal' => $pack->calories_kcal !== null ? (float) $pack->calories_kcal : null,
            'protein_g' => $pack->protein_g !== null ? (float) $pack->protein_g : null,
            'carbs_g' => $pack->carbs_g !== null ? (float) $pack->carbs_g : null,
            'fat_g' => $pack->fat_g !== null ? (float) $pack->fat_g : null,
            'fibre_g' => $pack->fibre_g !== null ? (float) $pack->fibre_g : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentEntry($entry): array
    {
        return [
            'id' => (int) $entry->id,
            'food_id' => $entry->nutrition_food_id ? (int) $entry->nutrition_food_id : null,
            'pack_id' => $entry->nutrition_user_pack_food_id ? (int) $entry->nutrition_user_pack_food_id : null,
            'serving_id' => $entry->nutrition_food_serving_id ? (int) $entry->nutrition_food_serving_id : null,
            'parent_entry_id' => $entry->parent_entry_id ? (int) $entry->parent_entry_id : null,
            'meal_type' => $entry->meal_type,
            'tracking_date' => optional($entry->tracking_date)->toDateString(),
            'name' => $entry->food_name_snapshot,
            'brand' => $entry->brand_snapshot,
            'amount_label' => $entry->serving_label_snapshot,
            'quantity' => (float) $entry->quantity,
            'unit' => $entry->unit,
            'calories_kcal' => $entry->calories_kcal_snapshot !== null ? (float) $entry->calories_kcal_snapshot : null,
            'protein_g' => $entry->protein_g_snapshot !== null ? (float) $entry->protein_g_snapshot : null,
            'carbs_g' => $entry->carbs_g_snapshot !== null ? (float) $entry->carbs_g_snapshot : null,
            'fat_g' => $entry->fat_g_snapshot !== null ? (float) $entry->fat_g_snapshot : null,
            'fibre_g' => $entry->fibre_g_snapshot !== null ? (float) $entry->fibre_g_snapshot : null,
            'saved' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $totals
     * @return array<string, mixed>
     */
    private function presentTotals(array $totals): array
    {
        $num = static function ($v) {
            if ($v === null || $v === '') {
                return null;
            }

            return round((float) $v, 1);
        };

        return [
            'calories_kcal' => $totals['calories_kcal'] !== null ? round((float) $totals['calories_kcal']) : null,
            'protein_g' => $num($totals['protein_g'] ?? null),
            'carbs_g' => $num($totals['carbs_g'] ?? null),
            'fat_g' => $num($totals['fat_g'] ?? null),
            'fibre_g' => $num($totals['fibre_g'] ?? null),
        ];
    }

    private function parseTrackingDate(mixed $raw): string
    {
        $raw = $raw ?: $this->tracker->today();
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', (string) $raw, NutritionCatalog::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return $this->tracker->today();
        }
    }

    private function requireOpen(): void
    {
        if (! $this->isOpen()) {
            abort(403);
        }
    }

    private function requireOpenAuth(): void
    {
        $this->requireOpen();
        if (! Auth::guard('user')->check()) {
            abort(401);
        }
    }

    private function isOpen(): bool
    {
        try {
            $tool = Tool::query()->where('slug', 'calorie-nutrition-tracker')->first();
        } catch (QueryException) {
            return false;
        }

        return $tool ? $tool->canLaunch() : false;
    }
}
