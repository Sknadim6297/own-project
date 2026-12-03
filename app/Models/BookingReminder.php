<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingReminder extends Model
{
    protected $fillable = [
        'booking_id',
        'booking_timedate_id',
        'recipient_type',
        'recipient_email',
        'channel',
        'offset_minutes',
        'remind_at',
        'sent_at',
        'cancelled_at',
    ];

    protected $casts = [
        'remind_at' => 'datetime',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'offset_minutes' => 'integer',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function timedate(): BelongsTo
    {
        return $this->belongsTo(BookingTimedate::class, 'booking_timedate_id');
    }

    public function isPending(): bool
    {
        return $this->sent_at === null && $this->cancelled_at === null;
    }
}
