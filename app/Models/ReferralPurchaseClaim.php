<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReferralPurchaseClaim extends Model
{
    protected $casts = [
        'paid_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'payment_evidence_at' => 'immutable_datetime',
    ];

    public function attribution(): BelongsTo
    {
        return $this->belongsTo(ReferralAttribution::class, 'referral_attribution_id');
    }

    public function campaignVersion(): BelongsTo
    {
        return $this->belongsTo(ReferralCampaignVersion::class);
    }

    public function reward(): HasOne
    {
        return $this->hasOne(ReferralReward::class, 'purchase_claim_id');
    }
}
