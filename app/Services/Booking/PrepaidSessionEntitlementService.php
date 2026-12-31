<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\SessionPlanPurchase;
use App\Support\Booking\PrepaidEntitlementPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Central prepaid plan entitlement lifecycle for web + API (Phase 5A).
 */
class PrepaidSessionEntitlementService
{
    public function columnsReady(): bool
    {
        return Schema::hasColumn('bookings', 'plan_entitlement_released_at')
            && Schema::hasColumn('bookings', 'plan_cancel_outcome');
    }

    public function shouldSkipCompletionRewards(Booking $booking): bool
    {
        if (! $booking->session_plan_purchase_id) {
            return false;
        }

        if ($booking->is_prepaid_session) {
            return true;
        }

        return (int) $booking->session_plan_index > 1;
    }

    /**
     * After customer cancel released timedates (booking row locked in caller transaction optional).
     */
    public function handleCustomerCancelledBooking(Booking $booking, ?string $reason = null): ?array
    {
        if (! $booking->session_plan_purchase_id || ! $this->columnsReady() || ! PrepaidEntitlementPolicy::enabled()) {
            return null;
        }

        return DB::transaction(function () use ($booking, $reason) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->session_plan_purchase_id) {
                return null;
            }

            if ($locked->plan_entitlement_released_at !== null || filled($locked->plan_cancel_outcome)) {
                return $this->presentOutcome($locked, 'already_processed');
            }

            $slot = $locked->timedates()->orderBy('date')->first();
            if (! $slot || ! BookingTimedate::isReleasedStatus($slot->status)) {
                return null;
            }

            $sessionStart = $this->sessionStartsAt((string) $slot->date, (string) $slot->time_slot);
            $eligibleRestore = PrepaidEntitlementPolicy::enabled()
                && PrepaidEntitlementPolicy::isBeforeCutoff($sessionStart);

            $locked->plan_cancel_actor = 'customer';
            if ($reason !== null && trim($reason) !== '') {
                $locked->plan_cancel_reason = trim($reason);
            }
            if ($eligibleRestore) {
                $locked->plan_entitlement_released_at = now();
                $locked->plan_cancel_outcome = 'restored';
            } else {
                $locked->plan_cancel_outcome = 'forfeited';
            }
            $locked->save();

            $purchase = SessionPlanPurchase::query()
                ->whereKey($locked->session_plan_purchase_id)
                ->lockForUpdate()
                ->first();
            if ($purchase) {
                $this->recomputePurchaseOccupancy($purchase);
            }

            return $this->presentOutcome($locked->fresh(), $eligibleRestore ? 'restored' : 'forfeited');
        }, 3);
    }

    public function assertRescheduleAllowed(Booking $booking, string $newDate): void
    {
        if (! $booking->session_plan_purchase_id) {
            return;
        }

        $purchase = SessionPlanPurchase::query()->find($booking->session_plan_purchase_id);
        if (! $purchase) {
            return;
        }

        if ($purchase->valid_till && Carbon::parse($newDate)->endOfDay()->gt($purchase->valid_till)) {
            throw ValidationException::withMessages([
                'new_date' => 'Choose a date before this prepaid plan expires.',
            ]);
        }

        if ($purchase->valid_till && $purchase->valid_till->lt(now())) {
            throw ValidationException::withMessages([
                'new_date' => 'This prepaid plan has expired.',
            ]);
        }

        if (! PrepaidEntitlementPolicy::enabled()) {
            return;
        }

        $upcoming = $booking->timedates
            ->filter(fn ($td) => ! BookingTimedate::isReleasedStatus($td->status))
            ->sortBy('date')
            ->first();

        if (! $upcoming) {
            return;
        }

        $sessionStart = $this->sessionStartsAt((string) $upcoming->date, (string) $upcoming->time_slot);
        if (! PrepaidEntitlementPolicy::isBeforeCutoff($sessionStart)) {
            throw ValidationException::withMessages([
                'new_date' => 'Reschedule is only free at least '.PrepaidEntitlementPolicy::cutoffHours().' hours before the session (IST).',
            ]);
        }
    }

    /**
     * @return array{sessions_booked: int, sessions_completed: int, sessions_remaining: int, sessions_cancelled: int, sessions_forfeited: int, sessions_restored: int}
     */
    public function countSessions(SessionPlanPurchase $purchase): array
    {
        $purchase->loadMissing('bookings.timedates');
        $counts = [
            'sessions_booked' => 0,
            'sessions_completed' => 0,
            'sessions_remaining' => 0,
            'sessions_cancelled' => 0,
            'sessions_forfeited' => 0,
            'sessions_restored' => 0,
        ];

        for ($index = 1; $index <= (int) $purchase->session_count; $index++) {
            $state = $this->resolveIndexState($purchase, $index);
            match ($state['status']) {
                'booked' => $counts['sessions_booked']++,
                'completed' => $counts['sessions_completed']++,
                'unscheduled' => $counts['sessions_remaining']++,
                'cancelled' => $counts['sessions_cancelled']++,
                'forfeited' => $counts['sessions_forfeited']++,
                default => null,
            };
            if (($state['restored'] ?? false) === true) {
                $counts['sessions_restored']++;
            }
        }

        return $counts;
    }

    /**
     * @return array{status: string, restored?: bool, booking_id?: ?int, can_book?: bool}
     */
    public function resolveIndexState(SessionPlanPurchase $purchase, int $index): array
    {
        $active = $this->activeBookingForIndex($purchase, $index);
        if (! $active) {
            return ['status' => 'unscheduled', 'booking_id' => null, 'can_book' => true, 'restored' => $this->hadRestoredCancellation($purchase, $index)];
        }

        $slot = $active->timedates?->sortBy('date')->first();
        $slotStatus = strtolower((string) ($slot->status ?? ''));
        $bookingStatus = strtolower((string) $active->status);

        if (in_array($slotStatus, ['completed', 'complete', 'done'], true) || $bookingStatus === 'completed') {
            return ['status' => 'completed', 'booking_id' => $active->id, 'can_book' => false];
        }

        if ($active->plan_cancel_outcome === 'no_show_customer') {
            return ['status' => 'forfeited', 'booking_id' => $active->id, 'can_book' => false];
        }

        if (BookingTimedate::isReleasedStatus($slotStatus)) {
            $outcome = (string) $active->plan_cancel_outcome;
            if (in_array($outcome, ['forfeited', 'no_show_customer'], true) || $outcome === '') {
                return ['status' => $outcome === '' ? 'cancelled' : 'forfeited', 'booking_id' => $active->id, 'can_book' => false];
            }

            return ['status' => 'cancelled', 'booking_id' => $active->id, 'can_book' => false];
        }

        return ['status' => 'booked', 'booking_id' => $active->id, 'can_book' => false];
    }

    public function activeBookingForIndex(SessionPlanPurchase $purchase, int $index): ?Booking
    {
        return $purchase->bookings
            ->filter(fn (Booking $b) => (int) $b->session_plan_index === $index
                && $b->plan_entitlement_released_at === null)
            ->sortByDesc('id')
            ->first();
    }

    public function firstAvailableIndex(SessionPlanPurchase $purchase): ?int
    {
        for ($index = 1; $index <= (int) $purchase->session_count; $index++) {
            $state = $this->resolveIndexState($purchase, $index);
            if ($state['status'] === 'unscheduled') {
                return $index;
            }
        }

        return null;
    }

    public function recomputePurchaseOccupancy(SessionPlanPurchase $purchase): void
    {
        $purchase->loadMissing('bookings.timedates');
        $counts = $this->countSessions($purchase);
        $remaining = $counts['sessions_remaining'];
        $purchase->sessions_used = max(0, (int) $purchase->session_count - $remaining);
        if ($remaining > 0) {
            $purchase->status = 'active';
        } elseif ($counts['sessions_booked'] === 0) {
            $purchase->status = 'exhausted';
        }
        $purchase->save();
    }

    public function sessionEndsAt(string $date, string $timeSlot): Carbon
    {
        $normalized = BookingTimedate::normalizeTimeSlot($timeSlot);
        $end = $normalized;
        if (str_contains($normalized, ' - ')) {
            $end = trim(explode(' - ', $normalized, 2)[1]);
        }

        try {
            return Carbon::parse($date.' '.$end, PrepaidEntitlementPolicy::timezone());
        } catch (\Throwable) {
            return Carbon::parse($date.' 23:59', PrepaidEntitlementPolicy::timezone());
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function entitlementPresentation(?Booking $booking): ?array
    {
        if (! $booking || ! $booking->session_plan_purchase_id) {
            return null;
        }

        $processedAt = $booking->plan_entitlement_released_at
            ?? ($booking->plan_cancel_outcome ? $booking->updated_at : null);

        return [
            'outcome' => $booking->plan_cancel_outcome,
            'outcome_label' => $this->outcomeLabel((string) $booking->plan_cancel_outcome),
            'actor' => $booking->plan_cancel_actor ?: $booking->plan_no_show_actor,
            'reason' => $booking->plan_cancel_reason,
            'released_at' => optional($booking->plan_entitlement_released_at)->toDateTimeString(),
            'processed_at' => optional($processedAt)->toDateTimeString(),
            'no_show_at' => optional($booking->plan_no_show_recorded_at)->toDateTimeString(),
            'plan_valid_till' => optional(
                SessionPlanPurchase::query()->find($booking->session_plan_purchase_id)?->valid_till
            )?->toDateString(),
        ];
    }

    public function outcomeLabel(string $outcome): string
    {
        return match ($outcome) {
            'restored' => 'Restored to plan',
            'forfeited' => 'Forfeited',
            'no_show_customer' => 'No-show (used)',
            default => $outcome !== '' ? ucfirst(str_replace('_', ' ', $outcome)) : '—',
        };
    }

    public function latestBookingForIndex(SessionPlanPurchase $purchase, int $index): ?Booking
    {
        return $purchase->bookings
            ->filter(fn (Booking $b) => (int) $b->session_plan_index === $index)
            ->sortByDesc('id')
            ->first();
    }

    public function sessionStartsAt(string $date, string $timeSlot): Carbon
    {
        $normalized = BookingTimedate::normalizeTimeSlot($timeSlot);
        $start = $normalized;
        if (str_contains($normalized, ' - ')) {
            $start = trim(explode(' - ', $normalized, 2)[0]);
        }

        try {
            return Carbon::parse($date.' '.$start, PrepaidEntitlementPolicy::timezone());
        } catch (\Throwable) {
            return Carbon::parse($date.' 00:00', PrepaidEntitlementPolicy::timezone())->endOfDay();
        }
    }

    private function hadRestoredCancellation(SessionPlanPurchase $purchase, int $index): bool
    {
        if (! $this->columnsReady()) {
            return false;
        }

        return $purchase->bookings
            ->contains(fn (Booking $b) => (int) $b->session_plan_index === $index
                && $b->plan_cancel_outcome === 'restored');
    }

    private function presentOutcome(Booking $booking, string $event): array
    {
        return [
            'event' => $event,
            'booking_id' => $booking->id,
            'outcome' => $booking->plan_cancel_outcome,
            'entitlement_released' => $booking->plan_entitlement_released_at !== null,
            'purchase' => $booking->session_plan_purchase_id
                ? app(SessionPlanPurchaseService::class)->presentById((int) $booking->session_plan_purchase_id)
                : null,
        ];
    }
}