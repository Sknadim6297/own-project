<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionUserPackFood extends Model
{
    protected $table = 'nutrition_user_pack_foods';

    protected $fillable = [
        'user_id',
        'name',
        'brand',
        'pack_size',
        'pack_size_unit',
        'serving_size',
        'serving_size_unit',
        'label_basis',
        'calories_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'fibre_g',
    ];

    protected $casts = [
        'pack_size' => 'decimal:4',
        'serving_size' => 'decimal:4',
        'calories_kcal' => 'decimal:4',
        'protein_g' => 'decimal:4',
        'carbs_g' => 'decimal:4',
        'fat_g' => 'decimal:4',
        'fibre_g' => 'decimal:4',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mealEntries(): HasMany
    {
        return $this->hasMany(NutritionMealEntry::class, 'nutrition_user_pack_food_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
