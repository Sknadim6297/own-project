<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReferralReward extends Model
{
    protected $casts = [
        'amount_paise' => 'integer',
        'earned_at' => 'immutable_datetime',
    ];

    public function purchaseClaim(): BelongsTo
    {
        return $this->belongsTo(ReferralPurchaseClaim::class);
    }

    public function grantEntry(): HasOne
    {
        return $this->hasOne(ReferralCreditEntry::class)->where('kind', 'grant');
    }
}
