<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionFoodSideOption extends Model
{
    protected $fillable = [
        'nutrition_food_id',
        'food_client_food_id',
        'side_food_id',
        'side_client_food_id',
        'display_order',
    ];

    protected $casts = [
        'display_order' => 'integer',
    ];

    public function food(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'nutrition_food_id');
    }

    public function sideFood(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'side_food_id');
    }
}
