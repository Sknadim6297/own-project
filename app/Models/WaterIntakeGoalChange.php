<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaterIntakeGoalChange extends Model
{
    protected $fillable = [
        'effective_on',
        'goal_ml',
    ];

    protected $casts = [
        'goal_ml' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
