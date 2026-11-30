<?php

namespace App\Services;

use App\Models\BmiBmrCalculation;
use App\Services\YuktiRewards\YuktiCustomerRewardHooks;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class BmiBmrRecorder
{
    public function store(BmiBmrDraft $draft): BmiBmrCalculation
    {
        $userId = Auth::guard('user')->id();
        $key = $draft->completionKey();
        $result = $draft->result();
        $normalized = $draft->normalized();
        $editCalculationId = $draft->editCalculationId();

        if (! $userId || ! is_string($key) || ! is_array($result) || ! is_array($normalized)) {
            throw new InvalidArgumentException('The BMI/BMR draft is incomplete.');
        }

        return $this->storeForUser((int) $userId, $key, $result, $normalized, $editCalculationId);
    }

    /**
     * Persist for API / Sanctum customers without a session draft.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $normalized
     */
    public function storeForUser(
        int $userId,
        string $completionKey,
        array $result,
        array $normalized,
        ?int $editCalculationId = null,
    ): BmiBmrCalculation {
        $key = strtolower(trim($completionKey));
        if ($userId < 1 || $key === '' || $result === [] || $normalized === []) {
            throw new InvalidArgumentException('The BMI/BMR draft is incomplete.');
        }

        try {
            $record = $this->persist($userId, $key, $result, $normalized, $editCalculationId);
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                $record = $this->existingForUser($key, $userId);
            } else {
                throw $exception;
            }
        }

        $this->awardIfNew($record);

        return $record;
    }

    private function awardIfNew(BmiBmrCalculation $record): void
    {
        if (! $record->wasRecentlyCreated) {
            return;
        }

        app(YuktiCustomerRewardHooks::class)->onEligibleToolCompleted(
            (int) $record->user_id,
            'bmi-bmr-calculator',
            (string) $record->completion_key,
            (int) $record->id,
        );
    }

    private function persist(int $userId, string $key, array $result, array $normalized, ?int $editCalculationId = null): BmiBmrCalculation
    {
        return DB::transaction(function () use ($userId, $key, $result, $normalized, $editCalculationId) {
            if ($editCalculationId) {
                $record = BmiBmrCalculation::query()->lockForUpdate()->findOrFail($editCalculationId);
                $record = $this->owned($record, $userId);
                $record->formula_version = (string) $result['formula_version'];
                $record->age = (int) $normalized['age'];
                $record->height_cm = (float) $normalized['height_cm'];
                $record->weight_kg = (float) $normalized['weight_kg'];
                $record->sex = (string) $normalized['sex'];
                $record->activity = (string) $normalized['activity'];
                $record->activity_factor = (float) $result['inputs']['activity_factor'];
                $record->excluded_population = (bool) $normalized['excluded_population'];
                $record->bmi_exact = (float) $result['bmi']['exact'];
                $record->bmi_display = (float) $result['bmi']['display'];
                $record->bmi_category_key = $result['bmi']['category']['key'] ?? null;
                $record->bmi_category_label = $result['bmi']['category']['label'] ?? null;
                $record->bmr_kcal = $result['bmr']['display'];
                $record->tdee_kcal = $result['tdee']['display'];
                $record->payload = $this->withStoredInputs($result, $normalized);
                $record->save();

                return $record;
            }

            $existing = BmiBmrCalculation::query()->where('completion_key', $key)->lockForUpdate()->first();
            if ($existing) {
                return $this->owned($existing, $userId);
            }

            $record = new BmiBmrCalculation([
                'completion_key' => $key,
                'formula_version' => $result['formula_version'],
                'age' => $normalized['age'],
                'height_cm' => $normalized['height_cm'],
                'weight_kg' => $normalized['weight_kg'],
                'sex' => $normalized['sex'],
                'activity' => $normalized['activity'],
                'activity_factor' => $result['inputs']['activity_factor'],
                'excluded_population' => (bool) $normalized['excluded_population'],
                'bmi_exact' => $result['bmi']['exact'],
                'bmi_display' => $result['bmi']['display'],
                'bmi_category_key' => $result['bmi']['category']['key'] ?? null,
                'bmi_category_label' => $result['bmi']['category']['label'] ?? null,
                'bmr_kcal' => $result['bmr']['display'],
                'tdee_kcal' => $result['tdee']['display'],
                'payload' => $this->withStoredInputs($result, $normalized),
                'calculated_at' => now(),
            ]);
            $record->user_id = $userId;
            $record->save();

            return $record;
        });
    }

    private function existingForUser(string $key, int $userId): BmiBmrCalculation
    {
        $existing = BmiBmrCalculation::query()->where('completion_key', $key)->first();
        if (! $existing) {
            throw new RuntimeException('The calculation could not be saved.');
        }

        return $this->owned($existing, $userId);
    }

    private function owned(BmiBmrCalculation $record, int $userId): BmiBmrCalculation
    {
        if ((int) $record->user_id !== $userId) {
            abort(403);
        }

        return $record;
    }

    private function withStoredInputs(array $result, array $normalized): array
    {
        $result['stored_inputs'] = [
            'age' => (int) ($normalized['age'] ?? 0),
            'sex' => (string) ($normalized['sex'] ?? ''),
            'activity' => (string) ($normalized['activity'] ?? ''),
            'height_unit' => (string) ($normalized['height_unit'] ?? 'cm'),
            'weight_unit' => (string) ($normalized['weight_unit'] ?? 'kg'),
            'display_inputs' => is_array($normalized['display_inputs'] ?? null) ? $normalized['display_inputs'] : [],
        ];

        return $result;
    }
}
