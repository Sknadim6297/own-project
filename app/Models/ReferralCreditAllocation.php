<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralCreditAllocation extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $casts = ['amount_paise' => 'integer'];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ReferralCreditEntry::class);
    }
}
