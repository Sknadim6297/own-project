<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionFoodServing extends Model
{
    protected $fillable = [
        'nutrition_food_id',
        'client_food_id',
        'label',
        'measure_label',
        'quantity',
        'unit',
        'grams_equivalent',
        'equivalent_amount',
        'equivalent_unit',
        'is_default',
        'calories_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'fibre_g',
        'source_type',
        'source_metadata',
        'display_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'grams_equivalent' => 'decimal:4',
        'equivalent_amount' => 'decimal:4',
        'is_default' => 'boolean',
        'calories_kcal' => 'decimal:4',
        'protein_g' => 'decimal:4',
        'carbs_g' => 'decimal:4',
        'fat_g' => 'decimal:4',
        'fibre_g' => 'decimal:4',
        'source_metadata' => 'array',
        'display_order' => 'integer',
    ];

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'nutrition_food_id');
    }

    public function usesMillilitres(): bool
    {
        return $this->equivalent_unit === 'ml';
    }

    public function usesGrams(): bool
    {
        return $this->equivalent_unit === 'g';
    }
}
