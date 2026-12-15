<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionPlateComponent extends Model
{
    protected $fillable = [
        'plate_food_id',
        'plate_client_food_id',
        'component_food_id',
        'component_client_food_id',
        'component_name',
        'quantity_text',
        'quantity',
        'unit',
        'grams_equivalent',
        'line_text',
        'display_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'grams_equivalent' => 'decimal:4',
        'display_order' => 'integer',
    ];

    public function plate(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'plate_food_id');
    }

    public function componentFood(): BelongsTo
    {
        return $this->belongsTo(NutritionFood::class, 'component_food_id');
    }
}
