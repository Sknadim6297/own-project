<?php

namespace App\Support\Nutrition;

use Illuminate\Validation\Rule;

/**
 * Validation envelopes for My Target profile fields.
 */
class NutritionProfileRules
{
    public const AGE_MIN = 18;

    public const AGE_MAX = 80;

    public const HEIGHT_CM_MIN = 140;

    public const HEIGHT_CM_MAX = 200;

    public const WEIGHT_KG_MIN = 35;

    public const WEIGHT_KG_MAX = 150;

    public const CUSTOM_CALORIES_MIN = 1000;

    public const CUSTOM_CALORIES_MAX = 4000;

    public const CUSTOM_CALORIES_STEP = 10;

    public const PENDING_SESSION_KEY = 'nutrition.pending_profile';

    /** Guest pending My Target payload expires after this many seconds. */
    public const PENDING_TTL_SECONDS = 7200;

    /**
     * @return array<string, list<mixed>>
     */
    public static function profileFieldRules(): array
    {
        $activity = implode(',', array_keys(NutritionCatalog::ACTIVITY_LEVELS));
        $modes = implode(',', array_keys(NutritionCatalog::TARGET_MODES));
        $sexes = implode(',', array_keys(NutritionCatalog::SEXES));

        return [
            'sex' => ['nullable', 'string', 'in:'.$sexes],
            'age' => ['nullable', 'integer', 'min:'.self::AGE_MIN, 'max:'.self::AGE_MAX],
            'height_cm' => ['nullable', 'numeric', 'min:'.self::HEIGHT_CM_MIN, 'max:'.self::HEIGHT_CM_MAX],
            'weight_kg' => ['nullable', 'numeric', 'min:'.self::WEIGHT_KG_MIN, 'max:'.self::WEIGHT_KG_MAX],
            'activity_level' => ['nullable', 'string', 'in:'.$activity],
            'activity_index' => ['nullable', 'integer', 'min:0', 'max:3'],
            'target_mode' => ['nullable', 'string', 'in:'.$modes],
            'calories_kcal' => [
                'nullable',
                'integer',
                'min:'.self::CUSTOM_CALORIES_MIN,
                'max:'.self::CUSTOM_CALORIES_MAX,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if ((int) $value % self::CUSTOM_CALORIES_STEP !== 0) {
                        $fail('The calorie target must be in steps of '.self::CUSTOM_CALORIES_STEP.'.');
                    }
                },
            ],
            'protein_g' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'carbs_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'fat_g' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ];
    }

    /**
     * Required inputs for Start tracking / Edit Target save.
     * Calculated BMR/BMI/macros are never accepted from the client.
     *
     * @return array<string, list<mixed>>
     */
    public static function saveRules(): array
    {
        $activity = array_keys(NutritionCatalog::ACTIVITY_LEVELS);
        $modes = array_keys(NutritionCatalog::TARGET_MODES);
        $sexes = array_keys(NutritionCatalog::SEXES);

        return [
            'sex' => ['required', 'string', Rule::in($sexes)],
            'age' => ['required', 'integer', 'min:'.self::AGE_MIN, 'max:'.self::AGE_MAX],
            'height_cm' => ['required', 'numeric', 'min:'.self::HEIGHT_CM_MIN, 'max:'.self::HEIGHT_CM_MAX],
            'weight_kg' => ['required', 'numeric', 'min:'.self::WEIGHT_KG_MIN, 'max:'.self::WEIGHT_KG_MAX],
            'activity_level' => ['required_without:activity_index', 'nullable', 'string', Rule::in($activity)],
            'activity_index' => ['required_without:activity_level', 'nullable', 'integer', 'min:0', 'max:3'],
            'target_mode' => ['required', 'string', Rule::in($modes)],
            'calories_kcal' => [
                'nullable',
                'integer',
                'min:'.self::CUSTOM_CALORIES_MIN,
                'max:'.self::CUSTOM_CALORIES_MAX,
                'required_if:target_mode,custom',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if ((int) $value % self::CUSTOM_CALORIES_STEP !== 0) {
                        $fail('The calorie target must be in steps of '.self::CUSTOM_CALORIES_STEP.'.');
                    }
                },
            ],
        ];
    }
}
