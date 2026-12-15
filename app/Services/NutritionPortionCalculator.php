<?php

namespace App\Services;

use App\Models\NutritionFood;
use App\Models\NutritionFoodServing;
use App\Models\NutritionUserPackFood;
use App\Support\Nutrition\NutritionCatalog;
use InvalidArgumentException;

class NutritionPortionCalculator
{
    /**
     * @return array{
     *     portion_grams: ?string,
     *     portion_ml: ?string,
     *     multiplier: string,
     *     calories_kcal: ?string,
     *     protein_g: ?string,
     *     carbs_g: ?string,
     *     fat_g: ?string,
     *     fibre_g: ?string,
     *     incomplete: bool,
     *     missing: array<int, string>,
     *     basis: string,
     *     serving_label: ?string
     * }
     */
    public function estimate(NutritionFood $food, string $quantity, string $unit, ?int $servingId = null): array
    {
        if (! is_numeric($quantity) || ! is_finite((float) $quantity) || (float) $quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be a positive finite number.');
        }
        $qty = bcadd((string) $quantity, '0', 4);
        $unit = strtolower(trim($unit));

        $portionGrams = null;
        $portionMl = null;
        $multiplier = null;
        $servingLabel = null;
        $basis = (string) $food->reference_basis;

        // Prefer measure-row nutrients when the selected serving carries them (plates / ml measures).
        if ($servingId || (! $this->isMassUnit($unit) && ! $this->isVolumeUnit($unit) && $unit !== 'g' && $unit !== 'ml')) {
            $serving = $this->requireServing($food, $servingId);
            $servingLabel = $serving->measure_label ?: $serving->label;

            if ($this->servingHasMeasureNutrients($serving)
                && ! $this->isMassUnit($unit)
                && ! $this->isVolumeUnit($unit)
            ) {
                $servingQty = bcadd((string) $serving->quantity, '0', 4);
                if (bccomp($servingQty, '0', 4) <= 0) {
                    throw new InvalidArgumentException('Serving quantity is invalid.');
                }
                $multiplier = bcdiv($qty, $servingQty, 8);
                if ($serving->equivalent_unit === 'g' && $serving->equivalent_amount !== null) {
                    $portionGrams = bcmul($multiplier, (string) $serving->equivalent_amount, 4);
                } elseif ($serving->equivalent_unit === 'ml' && $serving->equivalent_amount !== null) {
                    $portionMl = bcmul($multiplier, (string) $serving->equivalent_amount, 4);
                }

                return $this->scaleMeasureNutrients($serving, $multiplier, $portionGrams, $portionMl, 'measure_row', $servingLabel);
            }
        }

        if ($food->reference_basis === 'per_100g') {
            if ($this->isVolumeUnit($unit) || $unit === 'ml') {
                throw new InvalidArgumentException(
                    'This food is stored per 100 g. Millilitre amounts cannot be converted without a verified density. Choose a gram amount or a serving that provides its own nutrient values.'
                );
            }
            if ($this->isMassUnit($unit) || $unit === 'g') {
                $portionGrams = $qty;
                $multiplier = bcdiv($portionGrams, '100', 8);
                $servingLabel = $qty.' g';
            } else {
                $serving = $this->requireServing($food, $servingId);
                $servingLabel = $serving->measure_label ?: $serving->label;
                if ($serving->equivalent_unit === 'ml') {
                    if ($this->servingHasMeasureNutrients($serving)) {
                        $servingQty = bcadd((string) $serving->quantity, '0', 4);
                        $multiplier = bcdiv($qty, $servingQty, 8);
                        $portionMl = $serving->equivalent_amount !== null
                            ? bcmul($multiplier, (string) $serving->equivalent_amount, 4)
                            : null;

                        return $this->scaleMeasureNutrients($serving, $multiplier, null, $portionMl, 'measure_row', $servingLabel);
                    }
                    throw new InvalidArgumentException(
                        'This serving is in millilitres and has no measure-specific nutrients. Conversion to grams is not assumed.'
                    );
                }
                if ($serving->equivalent_unit !== 'g' || $serving->equivalent_amount === null) {
                    if ($this->servingHasMeasureNutrients($serving)) {
                        $servingQty = bcadd((string) $serving->quantity, '0', 4);
                        $multiplier = bcdiv($qty, $servingQty, 8);

                        return $this->scaleMeasureNutrients($serving, $multiplier, null, null, 'measure_row', $servingLabel);
                    }
                    throw new InvalidArgumentException(
                        'This serving has no confirmed gram equivalent. Use grams, or a serving with nutrient values.'
                    );
                }
                $servingQty = bcadd((string) $serving->quantity, '0', 4);
                $portions = bcdiv($qty, $servingQty, 8);
                $portionGrams = bcmul($portions, (string) $serving->equivalent_amount, 4);
                $multiplier = bcdiv($portionGrams, '100', 8);
            }
            $basis = 'per_100g';
        } elseif ($food->reference_basis === 'per_100ml') {
            if ($this->isMassUnit($unit) || $unit === 'g') {
                throw new InvalidArgumentException(
                    'This food is stored per 100 ml. Grams cannot be converted without a verified density.'
                );
            }
            if ($this->isVolumeUnit($unit) || $unit === 'ml') {
                $portionMl = $qty;
                $multiplier = bcdiv($portionMl, '100', 8);
                $servingLabel = $qty.' ml';
            } else {
                $serving = $this->requireServing($food, $servingId);
                $servingLabel = $serving->measure_label ?: $serving->label;
                if ($serving->equivalent_unit !== 'ml' || $serving->equivalent_amount === null) {
                    throw new InvalidArgumentException('This serving has no confirmed millilitre equivalent.');
                }
                $servingQty = bcadd((string) $serving->quantity, '0', 4);
                $portions = bcdiv($qty, $servingQty, 8);
                $portionMl = bcmul($portions, (string) $serving->equivalent_amount, 4);
                $multiplier = bcdiv($portionMl, '100', 8);
            }
            $basis = 'per_100ml';
        } elseif ($food->reference_basis === 'per_serving') {
            $serving = $this->requireServing($food, $servingId);
            $servingLabel = $serving->measure_label ?: $serving->label;
            if ($this->servingHasMeasureNutrients($serving) && ! $this->isMassUnit($unit) && ! $this->isVolumeUnit($unit)) {
                $servingQty = bcadd((string) $serving->quantity, '0', 4);
                $multiplier = bcdiv($qty, $servingQty, 8);

                return $this->scaleMeasureNutrients($serving, $multiplier, null, null, 'per_serving_measure', $servingLabel);
            }
            // Fall back to food-level per-serving nutrients (complete plates).
            $servingQty = bcadd((string) ($serving->quantity ?: 1), '0', 4);
            $multiplier = bcdiv($qty, $servingQty, 8);
            $basis = 'per_serving';
        } else {
            throw new InvalidArgumentException('Unknown nutrition reference basis.');
        }

        return $this->scaleFoodNutrients($food, $multiplier, $portionGrams, $portionMl, $basis, $servingLabel);
    }

    /**
     * Custom pack portion from nutrition label (per 100 g/ml stored as per100 values).
     *
     * @return array<string, mixed>
     */
    public function estimatePack(NutritionUserPackFood $pack, string $quantity, string $unit): array
    {
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be a positive finite number.');
        }
        $qty = bcadd((string) $quantity, '0', 4);
        $unit = strtolower(trim($unit));
        $servingSize = $pack->serving_size !== null ? (float) $pack->serving_size : null;
        $servingUnit = strtolower((string) ($pack->serving_size_unit ?: 'g'));

        if ($unit === 'serving' || $unit === 'servings') {
            if ($servingSize === null || $servingSize <= 0) {
                throw new InvalidArgumentException('This pack has no serving size.');
            }
            $amount = bcmul($qty, (string) $servingSize, 4);
            $unit = $servingUnit;
            $qty = $amount;
        }

        if ($pack->label_basis === 'per_100ml') {
            if (! $this->isVolumeUnit($unit) && $unit !== 'ml') {
                throw new InvalidArgumentException('This pack label is per 100 ml. Use millilitres.');
            }
            $multiplier = bcdiv($qty, '100', 8);
            $portionMl = $qty;
            $portionGrams = null;
        } else {
            // Default per_100g
            if ($this->isVolumeUnit($unit) || $unit === 'ml') {
                throw new InvalidArgumentException('This pack label is per 100 g. Millilitres are not converted without density.');
            }
            $multiplier = bcdiv($qty, '100', 8);
            $portionGrams = $qty;
            $portionMl = null;
        }

        $scale = function ($value) use ($multiplier) {
            if ($value === null) {
                return null;
            }

            return bcmul((string) $value, $multiplier, 4);
        };

        $calories = $scale($pack->calories_kcal);
        $protein = $scale($pack->protein_g);
        $carbs = $scale($pack->carbs_g);
        $fat = $scale($pack->fat_g);
        $fibre = $scale($pack->fibre_g);
        $missing = [];
        foreach (['calories' => $calories, 'protein' => $protein, 'carbohydrates' => $carbs, 'fat' => $fat] as $label => $value) {
            if ($value === null) {
                $missing[] = $label;
            }
        }

        return [
            'portion_grams' => $portionGrams,
            'portion_ml' => $portionMl,
            'multiplier' => $multiplier,
            'calories_kcal' => $calories,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
            'fibre_g' => $fibre,
            'incomplete' => $missing !== [],
            'missing' => $missing,
            'basis' => (string) $pack->label_basis,
            'serving_label' => null,
        ];
    }

    private function servingHasMeasureNutrients(NutritionFoodServing $serving): bool
    {
        return $serving->calories_kcal !== null
            || $serving->protein_g !== null
            || $serving->carbs_g !== null
            || $serving->fat_g !== null
            || $serving->fibre_g !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function scaleMeasureNutrients(
        NutritionFoodServing $serving,
        string $multiplier,
        ?string $portionGrams,
        ?string $portionMl,
        string $basis,
        ?string $servingLabel
    ): array {
        $scale = function ($value) use ($multiplier) {
            if ($value === null) {
                return null;
            }

            return bcmul((string) $value, $multiplier, 4);
        };

        $calories = $scale($serving->calories_kcal);
        $protein = $scale($serving->protein_g);
        $carbs = $scale($serving->carbs_g);
        $fat = $scale($serving->fat_g);
        $fibre = $scale($serving->fibre_g);
        $missing = [];
        foreach (['calories' => $calories, 'protein' => $protein, 'carbohydrates' => $carbs, 'fat' => $fat] as $label => $value) {
            if ($value === null) {
                $missing[] = $label;
            }
        }

        return [
            'portion_grams' => $portionGrams,
            'portion_ml' => $portionMl,
            'multiplier' => $multiplier,
            'calories_kcal' => $calories,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
            'fibre_g' => $fibre,
            'incomplete' => $missing !== [],
            'missing' => $missing,
            'basis' => $basis,
            'serving_label' => $servingLabel,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scaleFoodNutrients(
        NutritionFood $food,
        string $multiplier,
        ?string $portionGrams,
        ?string $portionMl,
        string $basis,
        ?string $servingLabel
    ): array {
        $scale = function (?string $value) use ($multiplier): ?string {
            if ($value === null) {
                return null;
            }

            return bcmul($value, $multiplier, 4);
        };

        $calories = $scale($food->calories_kcal !== null ? (string) $food->calories_kcal : null);
        $protein = $scale($food->protein_g !== null ? (string) $food->protein_g : null);
        $carbs = $scale($food->carbs_g !== null ? (string) $food->carbs_g : null);
        $fat = $scale($food->fat_g !== null ? (string) $food->fat_g : null);
        $fibre = $scale($food->fibre_g !== null ? (string) $food->fibre_g : null);

        $missing = [];
        foreach ([
            'calories' => $calories,
            'protein' => $protein,
            'carbohydrates' => $carbs,
            'fat' => $fat,
        ] as $label => $value) {
            if ($value === null) {
                $missing[] = $label;
            }
        }

        return [
            'portion_grams' => $portionGrams,
            'portion_ml' => $portionMl,
            'multiplier' => $multiplier,
            'calories_kcal' => $calories,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
            'fibre_g' => $fibre,
            'incomplete' => $missing !== [],
            'missing' => $missing,
            'basis' => $basis,
            'serving_label' => $servingLabel,
        ];
    }

    private function requireServing(NutritionFood $food, ?int $servingId): NutritionFoodServing
    {
        if ($food->relationLoaded('servings')) {
            $serving = $servingId
                ? $food->servings->firstWhere('id', $servingId)
                : $food->servings->sortBy('display_order')->sortBy('id')->first();
            if ($serving) {
                return $serving;
            }
        }

        $query = $food->servings();
        $serving = $servingId
            ? $query->whereKey($servingId)->first()
            : $query->orderBy('display_order')->orderBy('id')->first();
        if (! $serving) {
            throw new InvalidArgumentException('No serving definition is available for this food.');
        }

        return $serving;
    }

    private function isMassUnit(string $unit): bool
    {
        return in_array($unit, NutritionCatalog::MASS_UNITS, true);
    }

    private function isVolumeUnit(string $unit): bool
    {
        return in_array($unit, NutritionCatalog::VOLUME_UNITS, true);
    }
}
