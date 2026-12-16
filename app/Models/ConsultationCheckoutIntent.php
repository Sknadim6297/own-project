<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultationCheckoutIntent extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'quote_snapshot' => 'array',
        'expected_amount_paise' => 'integer',
        'captured_at' => 'immutable_datetime',
        'booking_confirmed_at' => 'immutable_datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
