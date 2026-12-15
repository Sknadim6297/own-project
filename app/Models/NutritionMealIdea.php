<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionMealIdea extends Model
{
    protected $fillable = [
        'meal_type',
        'cuisine',
        'client_food_id',
        'nutrition_food_id',
        'food_name',
        'default_measure',
        'calories_kcal',
        'display_order',
    ];

    protected $casts = [
        'calories_kcal' => 'decimal:4',
        'display_order' => 'integer',
    ];

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'nutrition_food_id');
    }

    public function scopeForMeal(Builder $query, string $mealType): Builder
    {
        return $query->where('meal_type', $mealType);
    }

    public function scopeForCuisine(Builder $query, string $cuisine): Builder
    {
        return $query->where('cuisine', $cuisine);
    }
}
