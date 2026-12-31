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
        $booking->loadMissing('timedates');

        if ($this->alreadyCancelled($booking, $today)) {
            return [
                'released_slots' => 0,
                'entitlement' => $this->existingEntitlementSnapshot($booking),
                'duplicate' => true,
            ];
        }

        $released = $this->releaseUpcomingSlots($booking, $today, $reason);
        $entitlement = null;
        if ($applyCustomerEntitlement && $released > 0) {
            $entitlement = $this->entitlements->handleCustomerCancelledBooking($booking->fresh('timedates'), $reason);
        }

        if ($released > 0) {
            app(BookingCancellationNotifier::class)->notifyAfterCustomerCancel(
                $booking->fresh(['timedates', 'professional']),
                $reason,
                $entitlement
            );
        }

        return [
            'released_slots' => $released,
            'entitlement' => $entitlement,
            'duplicate' => false,
        ];
    }

    public function alreadyCancelled(Booking $booking, string $today): bool
    {
        $booking->loadMissing('timedates');
        $hasUpcoming = $booking->timedates
            ->contains(fn ($timedate) => $timedate->date >= $today && ! BookingTimedate::isReleasedStatus($timedate->status));

        if ($hasUpcoming) {
            return false;
        }

        if ($booking->session_plan_purchase_id && filled($booking->plan_cancel_outcome)) {
            return true;
        }

        return $booking->timedates
            ->filter(fn ($timedate) => $timedate->date >= $today)
            ->isNotEmpty()
            && $booking->timedates
                ->filter(fn ($timedate) => $timedate->date >= $today)
                ->every(fn ($timedate) => BookingTimedate::isReleasedStatus($timedate->status));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function existingEntitlementSnapshot(Booking $booking): ?array
    {
        if (! $booking->session_plan_purchase_id) {
            return null;
        }

        return $this->entitlements->entitlementPresentation($booking->fresh());
    }

    public function releaseUpcomingSlots(Booking $booking, string $today, ?string $reason = null): int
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
            if ($reason !== null && trim($reason) !== '') {
                $note = 'Customer cancelled: '.trim($reason);
                $timedate->remarks = filled($timedate->remarks)
                    ? $timedate->remarks.' · '.$note
                    : $note;
            }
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