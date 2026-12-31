<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrepaidPlanSettlementReview extends Model
{
    protected $fillable = [
        'session_plan_purchase_id',
        'booking_id',
        'context',
        'reason',
        'status',
        'created_by_type',
        'created_by_id',
        'admin_notes',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(SessionPlanPurchase::class, 'session_plan_purchase_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}