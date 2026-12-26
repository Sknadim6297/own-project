<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashfreePaymentOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'intent_snapshot' => 'array',
        'proposed_slot' => 'array',
        'expected_amount_paise' => 'integer',
        'auto_retry_blocked' => 'boolean',
        'captured_at' => 'immutable_datetime',
        'finalized_at' => 'immutable_datetime',
        'customer_approved_at' => 'immutable_datetime',
        'refund_review_at' => 'immutable_datetime',
    ];
}
