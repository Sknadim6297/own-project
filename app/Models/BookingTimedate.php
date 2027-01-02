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
        'meeting_provider',
        'google_calendar_event_id',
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
        $normalized = str_replace([' to ', ' – ', '–'], [' - ', ' - ', '-'], (string) $timeSlot);
        $normalized = preg_replace('/\s+/', ' ', trim($normalized)) ?? trim($normalized);

        return $normalized;
    }

    public static function timeSlotsMatch($left, $right): bool
    {
        return strcasecmp(self::normalizeTimeSlot($left), self::normalizeTimeSlot($right)) === 0;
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
        ->whereNotIn('status', self::RELEASED_STATUSES)
        ->get(['time_slot'])
        ->contains(fn ($row) => self::timeSlotsMatch($row->time_slot, $normalizedTimeSlot) || self::timeSlotsMatch($row->time_slot, $timeSlot));
    }

    /**
     * @param  array<int, array{date?: string, time_slot?: string}>  $slots
     *
     * @throws \RuntimeException slot_conflict|invalid_slot
     */
    public static function assertSlotsAvailableForProfessional(int $professionalId, array $slots): void
    {
        foreach ($slots as $slot) {
            $date = (string) ($slot['date'] ?? '');
            $timeSlot = (string) ($slot['time_slot'] ?? '');
            if ($date === '' || $timeSlot === '') {
                throw new \RuntimeException('invalid_slot');
            }
            if (self::isSlotBooked($professionalId, $date, $timeSlot)) {
                throw new \RuntimeException('slot_conflict');
            }
        }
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
