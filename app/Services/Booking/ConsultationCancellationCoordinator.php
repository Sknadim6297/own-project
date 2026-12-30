<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Services\Meetings\MeetingSessionService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Shared customer consultation cancel (web + API). Legacy bookings unchanged except slot release.
 */
class ConsultationCancellationCoordinator
{
    public function __construct(
        private readonly MeetingSessionService $meetings,
        private readonly PrepaidSessionEntitlementService $entitlements,
    ) {
    }

    /**
     * @return array{released_slots: int, entitlement: ?array}
     */
    public function cancelUpcoming(Booking $booking, string $today, ?string $reason = null, bool $applyCustomerEntitlement = true): array
    {
        $released = $this->releaseUpcomingSlots($booking, $today);
        $entitlement = null;
        if ($applyCustomerEntitlement && $released > 0) {
            $entitlement = $this->entitlements->handleCustomerCancelledBooking($booking->fresh('timedates'));
        }

        return [
            'released_slots' => $released,
            'entitlement' => $entitlement,
        ];
    }

    public function releaseUpcomingSlots(Booking $booking, string $today): int
    {
        $booking->loadMissing('timedates');
        /** @var Collection<int, BookingTimedate> $upcoming */
        $upcoming = $booking->timedates
            ->filter(fn ($timedate) => $timedate->date >= $today && ! BookingTimedate::isReleasedStatus($timedate->status));

        if ($upcoming->isEmpty()) {
            return 0;
        }

        foreach ($upcoming as $timedate) {
            $timedate->status = 'cancelled';
            $timedate->save();
            $this->meetings->cancelRemindersForTimedate($timedate);
        }

        return $upcoming->count();
    }

    public function todayString(string $timezone = 'Asia/Kolkata'): string
    {
        return Carbon::today($timezone)->toDateString();
    }
}