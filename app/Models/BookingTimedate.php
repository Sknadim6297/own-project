<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingTimedate extends Model
{
    use HasFactory;
    protected $fillable = [
        'booking_id',
        'date',
        'time_slot',
        'status',
        'meeting_link',
        'remarks',
    ];

    public function timedates()
    {
        return $this->hasMany(BookingTimedate::class);
    }
    // app/Models/BookingTimedate.php

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Normalize time slot format
     */
    public static function normalizeTimeSlot($timeSlot)
    {
        // Convert "06:00 PM to 06:30 PM" to "06:00 PM - 06:30 PM"
        return str_replace(' to ', ' - ', $timeSlot);
    }

    /** Statuses that free a slot for new bookings. */
    public const RELEASED_STATUSES = ['cancelled', 'canceled'];

    public static function isReleasedStatus(?string $status): bool
    {
        return in_array(strtolower((string) $status), self::RELEASED_STATUSES, true);
    }

    /**
     * Check if a time slot is already booked for a professional.
     * Cancelled/canceled timedates do not block the slot.
     */
    public static function isSlotBooked($professionalId, $date, $timeSlot)
    {
        $normalizedTimeSlot = self::normalizeTimeSlot($timeSlot);

        return self::whereHas('booking', function ($query) use ($professionalId) {
            $query->where('professional_id', $professionalId);
        })
        ->where('date', $date)
        ->where(function ($query) use ($timeSlot, $normalizedTimeSlot) {
            $query->where('time_slot', $timeSlot)
                ->orWhere('time_slot', $normalizedTimeSlot);
        })
        ->whereNotIn('status', self::RELEASED_STATUSES)
        ->exists();
    }

    /**
     * Get all booked slots for a professional
     */
    public static function getBookedSlots($professionalId)
    {
        return self::whereHas('booking', function ($query) use ($professionalId) {
            $query->where('professional_id', $professionalId);
        })
        ->whereNotIn('status', self::RELEASED_STATUSES)
        ->get()
        ->groupBy('date')
        ->map(function ($slots) {
            return $slots->pluck('time_slot')->map(function ($timeSlot) {
                return self::normalizeTimeSlot($timeSlot);
            })->toArray();
        })
        ->toArray();
    }
}
