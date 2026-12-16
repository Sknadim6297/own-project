<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralCreditEntry extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $casts = ['amount_paise' => 'integer'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(ReferralCreditAccount::class);
    }

    public function isCredit(): bool
    {
        return in_array($this->kind, ['grant', 'restore'], true);
    }
}
