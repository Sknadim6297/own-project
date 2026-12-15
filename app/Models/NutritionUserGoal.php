<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionUserGoal extends Model
{
    protected $fillable = [
        'user_id',
        'sex',
        'age',
        'height_cm',
        'weight_kg',
        'activity_level',
        'target_mode',
        'bmr_kcal',
        'recommended_calories_kcal',
        'track_only',
        'calories_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'bmi',
        'bmi_classification',
    ];

    protected $casts = [
        'age' => 'integer',
        'height_cm' => 'decimal:2',
        'weight_kg' => 'decimal:2',
        'bmr_kcal' => 'decimal:2',
        'recommended_calories_kcal' => 'integer',
        'track_only' => 'boolean',
        'calories_kcal' => 'integer',
        'protein_g' => 'decimal:2',
        'carbs_g' => 'decimal:2',
        'fat_g' => 'decimal:2',
        'bmi' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function usesCustomTarget(): bool
    {
        return $this->target_mode === 'custom';
    }

    public function selectedDailyCalories(): ?int
    {
        if ($this->calories_kcal !== null) {
            return (int) $this->calories_kcal;
        }

        return $this->recommended_calories_kcal !== null
            ? (int) $this->recommended_calories_kcal
            : null;
    }
}
