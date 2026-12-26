<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashfreeWebhookEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'processed_at' => 'immutable_datetime',
    ];
}
