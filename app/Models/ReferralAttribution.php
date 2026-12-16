<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ReferralAttribution extends Model
{
    public const TYPES = ['general', 'tool', 'expert'];

    public const STATUSES = ['invited', 'joined', 'activated', 'rewarded', 'rejected'];

    protected $fillable = [
        'referrer_user_id',
        'referee_user_id',
        'referral_code',
        'referral_type',
        'target_type',
        'target_id',
        'status',
        'idempotency_key',
        'signed_up_at',
        'activated_at',
        'rewarded_at',
        'activation_meta',
    ];

    protected $casts = [
        'target_id' => 'integer',
        'signed_up_at' => 'datetime',
        'activated_at' => 'datetime',
        'rewarded_at' => 'datetime',
        'activation_meta' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $attribution) {
            if ($attribution->isDirty('campaign_version_id') && $attribution->getOriginal('campaign_version_id') !== null) {
                throw new LogicException('A referral campaign version cannot be reassigned.');
            }
        });
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function referee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referee_user_id');
    }

    public function campaignVersion(): BelongsTo
    {
        return $this->belongsTo(ReferralCampaignVersion::class);
    }

    public function purchaseClaim(): HasOne
    {
        return $this->hasOne(ReferralPurchaseClaim::class);
    }
}
