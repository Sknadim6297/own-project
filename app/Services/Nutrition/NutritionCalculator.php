<?php

namespace App\Services\Nutrition;

use App\Support\Nutrition\NutritionCatalog;
use App\Support\Nutrition\NutritionProfileRules;
use InvalidArgumentException;

/**
 * Authoritative Nutrition Tracker calculations.
 * Mirrors the latest client HTML calcT / BMI rules (simplified — no lose/gain kcal adjustments).
 */
class NutritionCalculator
{
    /**
     * @param  array{
     *     sex: string,
     *     age: int|float|string,
     *     height_cm: int|float|string,
     *     weight_kg: int|float|string,
     *     activity_level: string|int,
     *     target_mode?: string|null,
     *     calories_kcal?: int|float|string|null
     * }  $input
     * @return array{
     *     sex: string,
     *     age: int,
     *     height_cm: float,
     *     weight_kg: float,
     *     activity_level: string,
     *     activity_index: int,
     *     activity_factor: float,
     *     bmr_kcal: float,
     *     tdee_kcal: float,
     *     active_calories_kcal: float,
     *     floor_kcal: int,
     *     floored: bool,
     *     recommended_calories_kcal: int,
     *     target_mode: string,
     *     calories_kcal: int,
     *     protein_g: int,
     *     carbs_g: int,
     *     fat_g: int,
     *     bmi: float,
     *     bmi_classification: string,
     *     bmi_class_key: string
     * }
     */
    public function calculate(array $input): array
    {
        $sex = strtolower(trim((string) ($input['sex'] ?? '')));
        if (! isset(NutritionCatalog::SEXES[$sex])) {
            throw new InvalidArgumentException('Sex is invalid.');
        }

        $age = (int) $input['age'];
        $height = (float) $input['height_cm'];
        $weight = (float) $input['weight_kg'];

        if ($age < NutritionProfileRules::AGE_MIN || $age > NutritionProfileRules::AGE_MAX) {
            throw new InvalidArgumentException('Age is out of range.');
        }
        if ($height < NutritionProfileRules::HEIGHT_CM_MIN || $height > NutritionProfileRules::HEIGHT_CM_MAX) {
            throw new InvalidArgumentException('Height is out of range.');
        }
        if ($weight < NutritionProfileRules::WEIGHT_KG_MIN || $weight > NutritionProfileRules::WEIGHT_KG_MAX) {
            throw new InvalidArgumentException('Weight is out of range.');
        }

        $activity = $input['activity_level'] ?? null;
        if (($activity === null || $activity === '') && array_key_exists('activity_index', $input)) {
            $activity = $input['activity_index'];
        }
        [$activityKey, $activityIndex, $factor] = $this->resolveActivity($activity);

        // Mifflin–St Jeor (matches client: 10×wt + 6.25×ht − 5×age ± sex constant).
        $bmr = (10 * $weight) + (6.25 * $height) - (5 * $age) + ($sex === 'm' ? 5 : -161);
        $tdee = $bmr * $factor;
        $active = $tdee - $bmr;

        $floor = $sex === 'm' ? 1500 : 1200;
        $floored = $tdee < $floor;
        // Exact client sequence: max(tdee, floor) then round to nearest 10.
        $recommended = (int) (round(max($tdee, $floor) / 10) * 10);

        $mode = strtolower(trim((string) ($input['target_mode'] ?? 'recommended')));
        if ($mode === '' || $mode === 'recommended') {
            $mode = 'recommended';
        } elseif ($mode !== 'custom') {
            throw new InvalidArgumentException('Target mode is invalid.');
        }

        $selected = $recommended;
        if ($mode === 'custom') {
            if (! array_key_exists('calories_kcal', $input) || $input['calories_kcal'] === null || $input['calories_kcal'] === '') {
                throw new InvalidArgumentException('Custom calorie target is required.');
            }
            $custom = (int) $input['calories_kcal'];
            if ($custom < NutritionProfileRules::CUSTOM_CALORIES_MIN
                || $custom > NutritionProfileRules::CUSTOM_CALORIES_MAX
                || $custom % NutritionProfileRules::CUSTOM_CALORIES_STEP !== 0) {
                throw new InvalidArgumentException('Custom calorie target is invalid.');
            }
            // Client snaps near-suggested values back to recommended (< 10 kcal away).
            if (abs($custom - $recommended) < 10) {
                $mode = 'recommended';
                $selected = $recommended;
            } else {
                $selected = $custom;
            }
        }

        $macros = $this->macrosForTarget($selected, $weight);
        $bmi = $this->bmi($weight, $height);
        [$bmiLabel, $bmiKey] = $this->bmiClassification($bmi);

        return [
            'sex' => $sex,
            'age' => $age,
            'height_cm' => $height,
            'weight_kg' => $weight,
            'activity_level' => $activityKey,
            'activity_index' => $activityIndex,
            'activity_factor' => $factor,
            'bmr_kcal' => $bmr,
            'tdee_kcal' => $tdee,
            'active_calories_kcal' => $active,
            'floor_kcal' => $floor,
            'floored' => $floored,
            'recommended_calories_kcal' => $recommended,
            'target_mode' => $mode,
            'calories_kcal' => $selected,
            'protein_g' => $macros['protein_g'],
            'carbs_g' => $macros['carbs_g'],
            'fat_g' => $macros['fat_g'],
            'bmi' => $bmi,
            'bmi_classification' => $bmiLabel,
            'bmi_class_key' => $bmiKey,
        ];
    }

    /**
     * @return array{protein_g: int, carbs_g: int, fat_g: int}
     */
    public function macrosForTarget(int $caloriesKcal, float $weightKg): array
    {
        $protein = (int) round($weightKg * 1.0);
        $fat = (int) round(($caloriesKcal * 0.25) / 9);
        $carbs = (int) max(0, round(($caloriesKcal - ($protein * 4) - ($fat * 9)) / 4));

        return [
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
        ];
    }

    public function bmi(float $weightKg, float $heightCm): float
    {
        $metres = $heightCm / 100;

        return $weightKg / ($metres * $metres);
    }

    /**
     * Asian-Indian cut-offs from the latest client HTML.
     *
     * @return array{0: string, 1: string} [label, css key]
     */
    public function bmiClassification(float $bmi): array
    {
        if ($bmi < 18.5) {
            return ['Underweight', 'u'];
        }
        if ($bmi < 23) {
            return ['Healthy', 'h'];
        }
        if ($bmi < 25) {
            return ['Overweight', 'o'];
        }

        return ['Obese', 'x'];
    }

    /**
     * Constants shared with the frontend so live slider math stays aligned.
     *
     * @return array<string, mixed>
     */
    public static function clientConstants(): array
    {
        $factors = [];
        $hints = [
            'sitting' => 'Desk job, little walking',
            'light' => 'Some walking or light exercise most days',
            'active' => 'Exercise or sport 3–5 days a week',
            'very_active' => 'Hard exercise or physical work most days',
        ];
        foreach (NutritionCatalog::ACTIVITY_LEVELS as $key => $meta) {
            $factors[(int) $meta['index']] = $meta['multiplier'];
        }

        return [
            'activity_factors' => $factors,
            'activity_keys' => array_keys(NutritionCatalog::ACTIVITY_LEVELS),
            'activity_hints' => array_values($hints),
            'floors' => ['f' => 1200, 'm' => 1500],
            'custom_min' => NutritionProfileRules::CUSTOM_CALORIES_MIN,
            'custom_max' => NutritionProfileRules::CUSTOM_CALORIES_MAX,
            'custom_step' => NutritionProfileRules::CUSTOM_CALORIES_STEP,
            'bmi_thresholds' => [18.5, 23, 25],
            'bmi_labels' => ['Underweight', 'Healthy', 'Overweight', 'Obese'],
        ];
    }

    /**
     * @return array{0: string, 1: int, 2: float}
     */
    private function resolveActivity(string|int|null $activity): array
    {
        if (is_int($activity) || (is_string($activity) && ctype_digit($activity))) {
            $index = (int) $activity;
            foreach (NutritionCatalog::ACTIVITY_LEVELS as $key => $meta) {
                if ((int) $meta['index'] === $index) {
                    return [$key, $index, (float) $meta['multiplier']];
                }
            }
            throw new InvalidArgumentException('Activity level is invalid.');
        }

        $key = strtolower(trim((string) $activity));
        if (! isset(NutritionCatalog::ACTIVITY_LEVELS[$key])) {
            throw new InvalidArgumentException('Activity level is invalid.');
        }

        $meta = NutritionCatalog::ACTIVITY_LEVELS[$key];

        return [$key, (int) $meta['index'], (float) $meta['multiplier']];
    }
}
