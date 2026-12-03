<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BmiBmrCalculation;
use App\Models\Tool;
use App\Models\User;
use App\Services\BmiBmrCalculator;
use App\Services\BmiBmrInputNormalizer;
use App\Services\BmiBmrRecorder;
use App\Services\ExpertsDiscovery;
use App\Support\BmiBmr\BmiBmrCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * BMI & BMR for the mobile app — same calculator, normalizer, recorder and table as the website.
 */
class MyBmiBmrController extends Controller
{
    private const HISTORY_PAGE_SIZE = 8;

    private const HISTORY_TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private BmiBmrInputNormalizer $normalizer,
        private BmiBmrCalculator $calculator,
        private BmiBmrRecorder $recorder,
    ) {
    }

    /** Guest-safe catalogue + openness (website guest-try). */
    public function options(): JsonResponse
    {
        if (! $this->isOpen()) {
            return $this->closed();
        }

        return response()->json([
            'status' => 'success',
            'open' => true,
            'formula_version' => BmiBmrCatalog::FORMULA_VERSION,
            'timezone' => self::HISTORY_TIMEZONE,
            'sex_options' => collect(BmiBmrCatalog::webSexKeys())->map(fn (string $key) => [
                'key' => $key,
                'label' => match ($key) {
                    'female' => 'Female',
                    'male' => 'Male',
                    default => ucfirst($key),
                },
            ])->values(),
            'activities' => collect(BmiBmrCatalog::ACTIVITIES)->map(fn (array $row) => [
                'key' => $row['key'],
                'label' => $row['label'],
                'description' => $row['description'],
                'factor' => $row['factor'],
            ])->values(),
            'height_units' => ['cm', 'ft_in'],
            'weight_units' => ['kg', 'lb'],
            'blurbs' => BmiBmrCatalog::RESULT_BLURBS,
            'categories' => collect(BmiBmrCatalog::BMI_CATEGORIES)->map(fn (array $row) => [
                'key' => $row['key'],
                'label' => $row['label'],
            ])->values(),
            'disclaimer' => 'Educational screening estimates from your measurements—not medical advice.',
            'connect' => $this->connectTabs(),
        ]);
    }

    /**
     * Nutritionist + fitness trainer tabs (same Explore category; dual CTAs match the website).
     *
     * @return array{tabs: list<array{key: string, label: string, cta: string, category: ?string, url: string}>}
     */
    private function connectTabs(): array
    {
        $discovery = app(ExpertsDiscovery::class);
        $nutritionist = $discovery->nutritionist();
        $fitness = $discovery->fitnessTrainer();

        return [
            'tabs' => [
                [
                    'key' => 'nutritionist',
                    'label' => 'Nutritionist',
                    'cta' => $nutritionist['label'],
                    'category' => $nutritionist['category'],
                    'url' => $nutritionist['url'],
                ],
                [
                    'key' => 'fitness_trainer',
                    'label' => 'Fitness trainer',
                    'cta' => $fitness['label'],
                    'category' => $fitness['category'],
                    'url' => $fitness['url'],
                ],
            ],
        ];
    }

    /** Score without saving (guest preview). */
    public function preview(Request $request): JsonResponse
    {
        if (! $this->isOpen()) {
            return $this->closed();
        }

        [$normalized, $result] = $this->compute($request);

        return response()->json([
            'status' => 'success',
            'saved' => false,
            'result' => $this->presentResult($result, $normalized),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        if (! $this->isOpen()) {
            return $this->closed();
        }

        $validated = $request->validate([
            'completion_key' => ['required', 'string', 'uuid'],
            'edit_calculation_id' => ['nullable', 'integer'],
        ] + $this->inputRules());

        [$normalized, $result] = $this->compute($request);

        $editId = null;
        if ($request->filled('edit_calculation_id')) {
            $existing = BmiBmrCalculation::query()->findOrFail((int) $request->input('edit_calculation_id'));
            $this->owned($existing, (int) $user->id);
            $editId = (int) $existing->id;
        }

        try {
            $record = $this->recorder->storeForUser(
                (int) $user->id,
                strtolower($validated['completion_key']),
                $result,
                $normalized,
                $editId,
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['entry' => $exception->getMessage()]);
        } catch (QueryException) {
            throw ValidationException::withMessages(['entry' => 'Your result could not be saved. Please try again.']);
        }

        return response()->json([
            'status' => 'success',
            'created' => $record->wasRecentlyCreated && $editId === null,
            'calculation' => $this->presentCalculation($record),
        ], ($record->wasRecentlyCreated && $editId === null) ? 201 : 200);
    }

    public function history(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        if (! $this->isOpen()) {
            return $this->closed();
        }

        $page = max(1, (int) $request->query('page', 1));
        $rows = BmiBmrCalculation::query()
            ->where('user_id', (int) $user->id)
            ->orderByDesc('calculated_at')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PAGE_SIZE, ['*'], 'page', $page);

        return response()->json([
            'status' => 'success',
            'timezone' => self::HISTORY_TIMEZONE,
            'calculations' => collect($rows->items())->map(
                fn (BmiBmrCalculation $row) => $this->presentCalculation($row, compact: true)
            )->values(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function show(Request $request, int $calculation): JsonResponse
    {
        $user = $this->customer($request);
        if (! $this->isOpen()) {
            return $this->closed();
        }

        $record = BmiBmrCalculation::query()->findOrFail($calculation);
        $this->owned($record, (int) $user->id);

        return response()->json([
            'status' => 'success',
            'timezone' => self::HISTORY_TIMEZONE,
            'calculation' => $this->presentCalculation($record),
        ]);
    }

    public function destroy(Request $request, int $calculation): JsonResponse
    {
        $user = $this->customer($request);
        if (! $this->isOpen()) {
            return $this->closed();
        }

        $record = BmiBmrCalculation::query()->findOrFail($calculation);
        $this->owned($record, (int) $user->id);
        $record->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Saved calculation deleted.',
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function compute(Request $request): array
    {
        $request->validate($this->inputRules());

        try {
            $normalized = $this->normalizer->normalize($request->all());
            $result = $this->calculator->calculate($normalized);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['calculate' => $exception->getMessage()]);
        }

        return [$normalized, $result];
    }

    /**
     * @return array<string, mixed>
     */
    private function inputRules(): array
    {
        return [
            'age' => ['required'],
            'height_unit' => ['required', Rule::in(['cm', 'ft_in'])],
            'weight_unit' => ['required', Rule::in(['kg', 'lb'])],
            'sex' => ['required', Rule::in(BmiBmrCatalog::webSexKeys())],
            'activity' => ['required', Rule::in(BmiBmrCatalog::activityKeys())],
            'excluded_population' => ['sometimes', 'boolean'],
            'height_cm' => ['nullable'],
            'height_ft' => ['nullable'],
            'height_in' => ['nullable'],
            'weight_kg' => ['nullable'],
            'weight_lb' => ['nullable'],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    private function presentResult(array $result, array $normalized): array
    {
        return [
            'formula_version' => $result['formula_version'] ?? BmiBmrCatalog::FORMULA_VERSION,
            'inputs' => [
                'age' => (int) ($normalized['age'] ?? 0),
                'height_cm' => (float) ($normalized['height_cm'] ?? 0),
                'weight_kg' => (float) ($normalized['weight_kg'] ?? 0),
                'sex' => (string) ($normalized['sex'] ?? ''),
                'activity' => (string) ($normalized['activity'] ?? ''),
                'activity_label' => $result['inputs']['activity_label'] ?? null,
                'activity_factor' => $result['inputs']['activity_factor'] ?? null,
                'excluded_population' => (bool) ($normalized['excluded_population'] ?? false),
                'height_unit' => (string) ($normalized['height_unit'] ?? 'cm'),
                'weight_unit' => (string) ($normalized['weight_unit'] ?? 'kg'),
                'display_inputs' => is_array($normalized['display_inputs'] ?? null)
                    ? $normalized['display_inputs']
                    : [],
            ],
            'bmi' => $result['bmi'] ?? null,
            'bmr' => $result['bmr'] ?? null,
            'tdee' => $result['tdee'] ?? null,
            'flags' => $result['flags'] ?? null,
            'guidance' => $result['guidance'] ?? null,
            'blurbs' => BmiBmrCatalog::RESULT_BLURBS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCalculation(BmiBmrCalculation $row, bool $compact = false): array
    {
        $payload = is_array($row->payload) ? $row->payload : [];
        $calculatedAt = $row->calculated_at
            ? CarbonImmutable::parse($row->calculated_at)->timezone(self::HISTORY_TIMEZONE)->toIso8601String()
            : null;

        $base = [
            'id' => (int) $row->id,
            'completion_key' => (string) $row->completion_key,
            'formula_version' => (string) $row->formula_version,
            'age' => (int) $row->age,
            'height_cm' => (float) $row->height_cm,
            'weight_kg' => (float) $row->weight_kg,
            'sex' => (string) $row->sex,
            'activity' => (string) $row->activity,
            'bmi_display' => (float) $row->bmi_display,
            'bmi_category_key' => $row->bmi_category_key,
            'bmi_category_label' => $row->bmi_category_label,
            'bmr_kcal' => $row->bmr_kcal,
            'tdee_kcal' => $row->tdee_kcal,
            'excluded_population' => (bool) $row->excluded_population,
            'calculated_at' => $calculatedAt,
        ];

        if ($compact) {
            return $base;
        }

        $stored = is_array($payload['stored_inputs'] ?? null) ? $payload['stored_inputs'] : [];
        $display = is_array($stored['display_inputs'] ?? null) ? $stored['display_inputs'] : [];

        return $base + [
            'activity_factor' => (float) $row->activity_factor,
            'bmi_exact' => (float) $row->bmi_exact,
            'display_inputs' => $display !== [] ? $display : [
                'age' => $row->age,
                'height_unit' => 'cm',
                'weight_unit' => 'kg',
                'height_cm' => rtrim(rtrim(number_format((float) $row->height_cm, 2, '.', ''), '0'), '.'),
                'weight_kg' => rtrim(rtrim(number_format((float) $row->weight_kg, 2, '.', ''), '0'), '.'),
                'sex' => $row->sex,
                'activity' => $row->activity,
                'excluded_population' => (bool) $row->excluded_population,
            ],
            'result' => $payload,
        ];
    }

    private function owned(BmiBmrCalculation $record, int $userId): void
    {
        if ((int) $record->user_id !== $userId) {
            abort(403);
        }
    }

    private function isOpen(): bool
    {
        try {
            $tool = Tool::query()->where('slug', 'bmi-bmr-calculator')->first();
        } catch (QueryException) {
            return false;
        }

        return $tool ? $tool->canLaunch() : false;
    }

    private function closed(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'open' => false,
            'message' => 'This tool is not available right now.',
        ], 403);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
