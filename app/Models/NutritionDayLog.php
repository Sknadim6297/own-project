<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionDayLog extends Model
{
    protected $fillable = [
        'user_id',
        'tracking_date',
        'is_saved',
        'calories_target_snapshot',
        'protein_target_snapshot',
        'carbs_target_snapshot',
        'fat_target_snapshot',
    ];

    protected $casts = [
        'tracking_date' => 'date',
        'is_saved' => 'boolean',
        'calories_target_snapshot' => 'integer',
        'protein_target_snapshot' => 'decimal:2',
        'carbs_target_snapshot' => 'decimal:2',
        'fat_target_snapshot' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeSaved(Builder $query): Builder
    {
        return $query->where('is_saved', true);
    }
}
