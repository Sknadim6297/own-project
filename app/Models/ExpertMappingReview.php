<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpertMappingReview extends Model
{
    protected $fillable = [
        'professional_id',
        'status',
        'existing_specialization',
        'existing_service_id',
        'proposed_category_id',
        'proposed_service_id',
        'evidence',
        'conflict_reason',
        'admin_notes',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saved(fn () => ExpertCategory::clearCaches());
        static::deleted(fn () => ExpertCategory::clearCaches());
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function existingService(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'existing_service_id');
    }

    public function proposedCategory(): BelongsTo
    {
        return $this->belongsTo(ExpertCategory::class, 'proposed_category_id');
    }

    public function proposedService(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'proposed_service_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
