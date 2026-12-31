<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\PrepaidPlanSettlementReview;
use App\Models\SessionPlanPurchase;
use App\Support\Booking\PrepaidEntitlementPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 5B — professional/admin cancel and authorised no-show (feature-flagged).
 */
class PrepaidPlanSessionLifecycleActions
{
    public function __construct(
        private readonly PrepaidSessionEntitlementService $entitlements,
        private readonly ConsultationCancellationCoordinator $cancellations,
    ) {
    }

    public function assertEnabled(): void
    {
        if (! PrepaidEntitlementPolicy::proAdminEnabled()) {
            throw ValidationException::withMessages(['lifecycle' => 'Prepaid pro/admin session actions are not enabled.']);
        }
        if (! $this->entitlements->columnsReady()) {
            throw ValidationException::withMessages(['lifecycle' => 'Prepaid lifecycle columns are not ready.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelByProfessionalOrAdmin(Booking $booking, string $reason, string $actorType, ?int $actorId): array
    {
        $this->assertEnabled();
        if (! $booking->session_plan_purchase_id) {
            throw ValidationException::withMessages(['booking' => 'This booking is not part of a prepaid session plan.']);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A cancellation reason is required.']);
        }

        return DB::transaction(function () use ($booking, $reason, $actorType, $actorId) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->session_plan_purchase_id) {
                throw ValidationException::withMessages(['booking' => 'Booking not found.']);
            }

            if ($locked->plan_entitlement_released_at !== null || filled($locked->plan_cancel_outcome)) {
                return $this->result($locked, 'already_processed', null);
            }

            $today = $this->cancellations->todayString();
            $released = $this->cancellations->cancelUpcoming($locked, $today, null, false);
            if (($released['released_slots'] ?? 0) < 1) {
                throw ValidationException::withMessages(['booking' => 'No upcoming session to cancel on this booking.']);
            }
            $locked = $locked->fresh('timedates');

            $locked->plan_entitlement_released_at = now();
            $locked->plan_cancel_outcome = 'restored';
            $locked->plan_cancel_actor = $actorType;
            $locked->plan_cancel_reason = $reason;
            $locked->save();

            $purchase = SessionPlanPurchase::query()->whereKey($locked->session_plan_purchase_id)->lockForUpdate()->first();
            $review = null;
            if ($purchase) {
                $this->entitlements->recomputePurchaseOccupancy($purchase);
                if ($this->expiryBlocksCustomerRebook($purchase)) {
                    $review = $this->createSettlementReview($purchase, $locked, $actorType, $actorId, $reason);
                }
            }

            $fresh = $locked->fresh(['timedates', 'professional']);
            app(BookingCancellationNotifier::class)->notifyAfterStaffCancel(
                $fresh,
                $actorType,
                $reason,
                'restored'
            );

            return $this->result($fresh, 'restored', $review);
        }, 3);
    }

    /**
     * @return array<string, mixed>
     */
    public function recordCustomerNoShow(Booking $booking, string $actorType, ?int $actorId): array
    {
        $this->assertEnabled();
        if (! $booking->session_plan_purchase_id) {
            throw ValidationException::withMessages(['booking' => 'This booking is not part of a prepaid session plan.']);
        }

        return DB::transaction(function () use ($booking, $actorType, $actorId) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->session_plan_purchase_id) {
                throw ValidationException::withMessages(['booking' => 'Booking not found.']);
            }

            if (filled($locked->plan_cancel_outcome) || $locked->plan_no_show_recorded_at !== null) {
                return $this->result($locked, 'already_processed', null);
            }

            $slot = $locked->timedates()->orderBy('date')->first();
            if (! $slot || BookingTimedate::isReleasedStatus($slot->status)) {
                throw ValidationException::withMessages(['booking' => 'This session is not open for no-show recording.']);
            }

            $ends = $this->entitlements->sessionEndsAt((string) $slot->date, (string) $slot->time_slot);
            if (now(PrepaidEntitlementPolicy::timezone())->lt($ends)) {
                throw ValidationException::withMessages(['booking' => 'No-show can be recorded only after the session window ends (IST).']);
            }

            $locked->plan_cancel_outcome = 'no_show_customer';
            $locked->plan_no_show_recorded_at = now();
            $locked->plan_no_show_actor = $actorType;
            $locked->plan_cancel_reason = $locked->plan_cancel_reason ?: 'Customer no-show';
            $slot->status = 'cancelled';
            $slot->remarks = trim((string) ($slot->remarks ?? '')) === ''
                ? 'Customer no-show'
                : $slot->remarks.' · Customer no-show';
            $slot->save();
            $locked->save();

            $purchase = SessionPlanPurchase::query()->whereKey($locked->session_plan_purchase_id)->lockForUpdate()->first();
            if ($purchase) {
                $this->entitlements->recomputePurchaseOccupancy($purchase);
            }

            app(\App\Services\Meetings\MeetingSessionService::class)->cancelRemindersForTimedate($slot);

            return $this->result($locked->fresh(['timedates']), 'no_show_customer', null);
        }, 3);
    }

    public function expiryBlocksCustomerRebook(SessionPlanPurchase $purchase): bool
    {
        if (! $purchase->valid_till) {
            return false;
        }

        return $purchase->valid_till->lt(now(PrepaidEntitlementPolicy::timezone())->endOfDay());
    }

    private function createSettlementReview(
        SessionPlanPurchase $purchase,
        Booking $booking,
        string $actorType,
        ?int $actorId,
        string $reason
    ): PrepaidPlanSettlementReview {
        return PrepaidPlanSettlementReview::query()->firstOrCreate(
            [
                'booking_id' => $booking->id,
                'context' => 'expiry_blocks_rebook',
            ],
            [
                'session_plan_purchase_id' => $purchase->id,
                'reason' => $reason,
                'status' => 'pending_review',
                'created_by_type' => $actorType,
                'created_by_id' => $actorId,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Booking $booking, string $event, ?PrepaidPlanSettlementReview $review): array
    {
        return [
            'event' => $event,
            'booking_id' => $booking->id,
            'outcome' => $booking->plan_cancel_outcome,
            'entitlement_released' => $booking->plan_entitlement_released_at !== null,
            'settlement_review_id' => $review?->id,
            'purchase' => $booking->session_plan_purchase_id
                ? app(SessionPlanPurchaseService::class)->presentById((int) $booking->session_plan_purchase_id)
                : null,
        ];
    }
}