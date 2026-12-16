<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReferralCreditAccount extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id'];

    public function entries(): HasMany
    {
        return $this->hasMany(ReferralCreditEntry::class, 'account_id');
    }

    public function lots(): HasMany
    {
        return $this->hasMany(ReferralCreditLot::class, 'account_id');
    }
}
