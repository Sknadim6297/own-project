<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionPlanPurchase extends Model
{
    protected $fillable = [
        'user_id',
        'professional_id',
        'rate_id',
        'plan_code',
        'plan_name',
        'duration',
        'session_count',
        'sessions_used',
        'package_price',
        'paid_amount',
        'payment_reference',
        'gateway_merchant_order_id',
        'payment_id',
        'consultation_checkout_intent_id',
        'first_booking_id',
        'valid_from',
        'valid_till',
        'status',
        'is_mock_payment',
        'is_sandbox_payment',
    ];

    protected $casts = [
        'session_count' => 'integer',
        'sessions_used' => 'integer',
        'package_price' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'valid_from' => 'datetime',
        'valid_till' => 'datetime',
        'is_mock_payment' => 'boolean',
        'is_sandbox_payment' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'session_plan_purchase_id');
    }

    public function remainingSessions(): int
    {
        return max(0, (int) $this->session_count - (int) $this->sessions_used);
    }
}
