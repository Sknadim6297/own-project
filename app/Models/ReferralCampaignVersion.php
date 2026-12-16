<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class ReferralCampaignVersion extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $casts = [
        'version' => 'integer',
        'friend_discount_paise' => 'integer',
        'inviter_reward_paise' => 'integer',
        'max_credit_per_payment_paise' => 'integer',
        'monthly_reward_limit' => 'integer',
        'credit_validity_months' => 'integer',
    ];
}
