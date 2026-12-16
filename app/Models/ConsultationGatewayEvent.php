<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultationGatewayEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'amount_paise' => 'integer',
        'received_at' => 'immutable_datetime',
    ];

    public function checkoutIntent()
    {
        return $this->belongsTo(ConsultationCheckoutIntent::class);
    }
}
