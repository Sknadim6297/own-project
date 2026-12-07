<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PsychologyGuidedMeditationSession extends Model
{
    protected $fillable = [
        'user_id',
        'meditation_key',
        'duration_minutes',
        'mood_after',
        'language',
        'reflections',
        'completed_at',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'mood_after' => 'integer',
        'reflections' => 'array',
        'completed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
