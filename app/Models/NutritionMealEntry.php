<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionMealEntry extends Model
{
    protected $fillable = [
        'user_id',
        'nutrition_food_id',
        'nutrition_food_serving_id',
        'nutrition_user_pack_food_id',
        'parent_entry_id',
        'meal_type',
        'tracking_date',
        'quantity',
        'unit',
        'portion_grams',
        'portion_ml',
        'consumed_at',
        'food_name_snapshot',
        'brand_snapshot',
        'serving_label_snapshot',
        'calories_kcal_snapshot',
        'protein_g_snapshot',
        'carbs_g_snapshot',
        'fat_g_snapshot',
        'fibre_g_snapshot',
        'incomplete_nutrients',
        'calories_target_snapshot',
        'protein_target_snapshot',
        'carbs_target_snapshot',
        'fat_target_snapshot',
        'idempotency_key',
    ];

    protected $casts = [
        'tracking_date' => 'date',
        'quantity' => 'decimal:4',
        'portion_grams' => 'decimal:4',
        'portion_ml' => 'decimal:4',
        'consumed_at' => 'datetime',
        'calories_kcal_snapshot' => 'decimal:4',
        'protein_g_snapshot' => 'decimal:4',
        'carbs_g_snapshot' => 'decimal:4',
        'fat_g_snapshot' => 'decimal:4',
        'fibre_g_snapshot' => 'decimal:4',
        'incomplete_nutrients' => 'boolean',
        'calories_target_snapshot' => 'integer',
        'protein_target_snapshot' => 'decimal:2',
        'carbs_target_snapshot' => 'decimal:2',
        'fat_target_snapshot' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'nutrition_food_id');
    }

    public function serving(): BelongsTo
    {
        return $this->belongsTo(NutritionFoodServing::class, 'nutrition_food_serving_id');
    }

    public function packFood(): BelongsTo
    {
        return $this->belongsTo(NutritionUserPackFood::class, 'nutrition_user_pack_food_id');
    }

    public function parentEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_entry_id');
    }

    public function sideEntries(): HasMany
    {
        return $this->hasMany(self::class, 'parent_entry_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForTrackingDate(Builder $query, string $localDate): Builder
    {
        return $query->whereDate('tracking_date', $localDate);
    }
}
