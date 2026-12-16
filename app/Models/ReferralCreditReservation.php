<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralCreditReservation extends Model
{
    protected $casts = [
        'amount_paise' => 'integer',
        'resolved_at' => 'immutable_datetime',
    ];
}
