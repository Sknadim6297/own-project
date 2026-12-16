<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReferralCreditLot extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $casts = ['expires_at' => 'immutable_datetime'];

    public function grantEntry(): BelongsTo
    {
        return $this->belongsTo(ReferralCreditEntry::class)->where('kind', 'grant');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReferralCreditAllocation::class, 'lot_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(ReferralCreditReservation::class, 'lot_id');
    }
}
