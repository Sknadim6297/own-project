<?php

namespace App\Services\Payments;

use App\Models\Admin;
use App\Models\BookingTimedate;
use App\Models\CashfreePaymentOrder;
use App\Models\CashfreeRecoveryEvent;
use App\Models\ConsultationCheckoutIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CashfreeRecoveryService
{
    public const PERMANENT_REASONS = [
        'slot_conflict',
        'missing_customer',
        'expert_unavailable',
        'consultation_unavailable',
        'missing_admin_booking_snapshot',
        'missing_event_booking_snapshot',
        'missing_additional_service',
        'missing_re_requested_service',
        'missing_plan_purchase',
        'ownership_mismatch',
        'unknown_source',
        'validation_mismatch',
    ];

    public function __construct(
        private readonly CashfreePaymentReconciler $reconciler,
        private readonly CashfreeOrderStore $orders,
    ) {
    }

    public function unresolvedQuery()
    {
        return CashfreePaymentOrder::query()
            ->whereIn('status', ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'])
            ->orderByDesc('id');
    }

    public function isHeldFromAutomaticRetry(CashfreePaymentOrder $order): bool
    {
        return self::heldFromAutomaticRetry($order);
    }

    public static function heldFromAutomaticRetry(CashfreePaymentOrder $order): bool
    {
        if (in_array($order->status, ['refund_review', 'awaiting_customer'], true)) {
            return true;
        }

        if ($order->auto_retry_blocked) {
            return true;
        }

        return $order->status === 'recovery_required'
            && in_array((string) $order->recovery_reason, self::PERMANENT_REASONS, true);
    }

    public static function adminCanAccess(?Admin $admin): bool
    {
        if (! $admin || ! $admin->is_active) {
            return false;
        }

        return $admin->role === 'super_admin'
            || $admin->hasMenuAccess('booking')
            || $admin->hasMenuAccess('payment.recovery');
    }

    public function record(string $merchantOrderId, string $action, string $actorType, ?int $actorId, ?string $from, ?string $to, ?string $detail = null, array $meta = []): void
    {
        if (! Schema::hasTable('cashfree_recovery_events')) {
            return;
        }

        $last = CashfreeRecoveryEvent::query()
            ->where('merchant_order_id', $merchantOrderId)
            ->orderByDesc('id')
            ->first();
        if ($last
            && $last->action === $action
            && (string) $last->detail === (string) $detail
            && (string) $last->to_status === (string) $to
            && (string) $last->actor_type === $actorType
            && (int) $last->actor_id === (int) $actorId) {
            return;
        }

        CashfreeRecoveryEvent::query()->create([
            'merchant_order_id' => $merchantOrderId,
            'action' => $action,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'from_status' => $from,
            'to_status' => $to,
            'detail' => $detail,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    public function retryFinalization(CashfreePaymentOrder $order, string $actorType, ?int $actorId): array
    {
        if ($order->status === 'finalized') {
            return ['status' => 'finalized', 'message' => 'This payment is already finalized.'];
        }
        if ($order->status === 'refund_review') {
            throw new RuntimeException('This payment is marked for refund review and cannot be finalized automatically.');
        }
        if ($order->status === 'awaiting_customer' && ! $order->customer_approved_at) {
            throw new RuntimeException('Customer approval is required before this alternative slot can be finalized.');
        }

        $from = $order->status;
        $result = $this->reconciler->reconcile($order->merchant_order_id, [], true);
        $order->refresh();
        $this->record(
            $order->merchant_order_id,
            'retry_finalization',
            $actorType,
            $actorId,
            $from,
            $order->status,
            (string) ($result['message'] ?? $result['status'] ?? ''),
            ['result' => $result['status'] ?? null]
        );

        return $result;
    }

    public function proposeAlternativeSlot(CashfreePaymentOrder $order, string $date, string $timeSlot, int $adminId): void
    {
        if (! in_array($order->status, ['recovery_required', 'awaiting_customer', 'captured'], true)) {
            throw new RuntimeException('An alternative slot can only be proposed for an unresolved captured payment.');
        }

        $professionalId = (int) ($order->professional_id ?: ($order->intent_snapshot['professional_id'] ?? 0));
        if ($professionalId < 1) {
            throw new RuntimeException('This payment has no professional to reschedule.');
        }
        if (BookingTimedate::isSlotBooked($professionalId, $date, $timeSlot)) {
            throw new RuntimeException('That alternative slot is no longer available.');
        }

        $current = is_array($order->proposed_slot) ? $order->proposed_slot : [];
        if ($order->status === 'awaiting_customer'
            && (string) ($current['date'] ?? '') === $date
            && (string) ($current['time_slot'] ?? '') === $timeSlot) {
            return;
        }

        $from = $order->status;
        $order->update([
            'status' => 'awaiting_customer',
            'auto_retry_blocked' => true,
            'proposed_slot' => ['date' => $date, 'time_slot' => $timeSlot],
            'customer_approved_at' => null,
        ]);
        $this->record($order->merchant_order_id, 'slot_proposed', 'admin', $adminId, $from, 'awaiting_customer', 'Alternative slot proposed and waiting for customer approval.', [
            'date' => $date,
            'time_slot' => $timeSlot,
        ]);
    }

    public function approveProposedSlot(CashfreePaymentOrder $order, int $userId): array
    {
        if ((int) $order->user_id !== $userId) {
            throw new RuntimeException('This payment does not belong to the current account.');
        }
        if ($order->status === 'finalized') {
            return ['status' => 'finalized', 'message' => 'This payment is already finalized.'];
        }
        if ($order->status !== 'awaiting_customer' || ! is_array($order->proposed_slot)) {
            throw new RuntimeException('There is no alternative slot waiting for approval.');
        }

        $date = (string) ($order->proposed_slot['date'] ?? '');
        $timeSlot = (string) ($order->proposed_slot['time_slot'] ?? '');
        $professionalId = (int) ($order->professional_id ?: ($order->intent_snapshot['professional_id'] ?? 0));
        if ($date === '' || $timeSlot === '' || BookingTimedate::isSlotBooked($professionalId, $date, $timeSlot)) {
            throw new RuntimeException('The proposed slot is no longer available. Support will review this payment.');
        }

        DB::transaction(function () use ($order, $date, $timeSlot) {
            $locked = CashfreePaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $snapshot = (array) $locked->intent_snapshot;
            $booking = (array) ($snapshot['booking_data'] ?? []);
            $bookings = (array) ($booking['bookings'] ?? $snapshot['bookings'] ?? []);
            if ($bookings === []) {
                $bookings = [['date' => $date, 'time_slot' => $timeSlot]];
            } else {
                $bookings[0]['date'] = $date;
                $bookings[0]['time_slot'] = $timeSlot;
            }
            $booking['bookings'] = $bookings;
            $snapshot['booking_data'] = $booking;
            $snapshot['bookings'] = $bookings;
            $locked->intent_snapshot = $snapshot;
            $locked->customer_approved_at = now();
            $locked->status = 'recovery_required';
            $locked->save();

            $intent = ConsultationCheckoutIntent::query()
                ->where('gateway_merchant_order_id', $locked->merchant_order_id)
                ->lockForUpdate()
                ->first();
            if ($intent) {
                $quote = is_array($intent->quote_snapshot) ? $intent->quote_snapshot : [];
                $quoteBooking = (array) ($quote['booking_data'] ?? []);
                $quoteBooking['bookings'] = $bookings;
                $quote['booking_data'] = $quoteBooking;
                $intent->quote_snapshot = $quote;
                $intent->save();
            }
        });

        $order->refresh();
        $this->record($order->merchant_order_id, 'customer_approved_slot', 'customer', $userId, 'awaiting_customer', $order->status, 'Customer approved the alternative slot.');

        return $this->retryFinalization($order, 'customer', $userId);
    }

    public function declineProposedSlot(CashfreePaymentOrder $order, int $userId): void
    {
        if ((int) $order->user_id !== $userId) {
            throw new RuntimeException('This payment does not belong to the current account.');
        }

        DB::transaction(function () use ($order, $userId) {
            $locked = CashfreePaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'recovery_required' && ! is_array($locked->proposed_slot)) {
                $alreadyDeclined = CashfreeRecoveryEvent::query()
                    ->where('merchant_order_id', $locked->merchant_order_id)
                    ->where('action', 'customer_declined_slot')
                    ->exists();
                if ($alreadyDeclined) {
                    return;
                }
            }
            if ($locked->status !== 'awaiting_customer' || ! is_array($locked->proposed_slot)) {
                throw new RuntimeException('There is no alternative slot waiting for a decision.');
            }

            $from = $locked->status;
            $slot = $locked->proposed_slot;
            $locked->update([
                'status' => 'recovery_required',
                'auto_retry_blocked' => true,
                'proposed_slot' => null,
                'customer_approved_at' => null,
            ]);
            $this->record(
                $locked->merchant_order_id,
                'customer_declined_slot',
                'customer',
                $userId,
                $from,
                'recovery_required',
                'Customer declined the alternative slot. Payment remains under admin review.',
                [
                    'date' => $slot['date'] ?? null,
                    'time_slot' => $slot['time_slot'] ?? null,
                ]
            );
        });
    }

    public function markRefundReview(CashfreePaymentOrder $order, int $adminId, ?string $note = null): void
    {
        if ($order->status === 'finalized') {
            throw new RuntimeException('A finalized payment cannot be marked for refund review from recovery.');
        }
        if ($order->status === 'refund_review') {
            return;
        }

        $from = $order->status;
        $order->update([
            'status' => 'refund_review',
            'auto_retry_blocked' => true,
            'refund_review_at' => now(),
            'recovery_detail' => $note ?: $order->recovery_detail,
        ]);
        $this->record($order->merchant_order_id, 'refund_review', 'admin', $adminId, $from, 'refund_review', $note ?: 'Marked for refund review. No refund was executed.');
    }

    public function history(string $merchantOrderId)
    {
        $order = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
        if ($order) {
            $this->backfillVerifiedHistory($order);
        }

        return CashfreeRecoveryEvent::query()
            ->where('merchant_order_id', $merchantOrderId)
            ->orderBy('id')
            ->get();
    }

    public function backfillVerifiedHistory(CashfreePaymentOrder $order): void
    {
        if (! Schema::hasTable('cashfree_recovery_events')) {
            return;
        }

        $existing = CashfreeRecoveryEvent::query()
            ->where('merchant_order_id', $order->merchant_order_id)
            ->pluck('action')
            ->all();

        if (! in_array('slot_conflict', $existing, true)
            && ! in_array('finalization_failed', $existing, true)
            && (string) $order->recovery_reason === 'slot_conflict'
            && (string) $order->gateway_payment_id !== ''
            && $order->captured_at) {
            $slot = $this->requestedSlot($order);
            $professionalId = (int) ($order->professional_id ?: ($order->intent_snapshot['professional_id'] ?? 0));
            $slotVerified = $slot
                && $professionalId > 0
                && BookingTimedate::isSlotBooked($professionalId, $slot['date'], $slot['time_slot']);
            if ($slotVerified) {
                $this->insertVerifiedEvent(
                    $order->merchant_order_id,
                    'slot_conflict',
                    'system',
                    null,
                    'captured',
                    'recovery_required',
                    'slot_conflict',
                    ['payment_id' => $order->gateway_payment_id, 'date' => $slot['date'], 'time_slot' => $slot['time_slot']],
                    $order->captured_at
                );
            }
        }

        if (! in_array('customer_approved_slot', $existing, true) && $order->customer_approved_at) {
            $this->insertVerifiedEvent(
                $order->merchant_order_id,
                'customer_approved_slot',
                'customer',
                $order->user_id ? (int) $order->user_id : null,
                'awaiting_customer',
                (string) $order->status,
                'Customer approved the alternative slot.',
                [],
                $order->customer_approved_at
            );
        }

        if (! in_array('refund_review', $existing, true) && $order->refund_review_at) {
            $this->insertVerifiedEvent(
                $order->merchant_order_id,
                'refund_review',
                'admin',
                null,
                null,
                'refund_review',
                $order->recovery_detail ?: 'Marked for refund review. No refund was executed.',
                [],
                $order->refund_review_at
            );
        }
    }

    /**
     * @return array{date: string, time_slot: string}|null
     */
    private function requestedSlot(CashfreePaymentOrder $order): ?array
    {
        $snapshot = (array) $order->intent_snapshot;
        $bookings = (array) (($snapshot['booking_data']['bookings'] ?? null) ?: ($snapshot['bookings'] ?? []));
        $first = (array) ($bookings[0] ?? []);
        $date = (string) ($first['date'] ?? '');
        $timeSlot = (string) ($first['time_slot'] ?? '');
        if ($date === '' || $timeSlot === '') {
            return null;
        }

        return ['date' => $date, 'time_slot' => $timeSlot];
    }

    private function insertVerifiedEvent(
        string $merchantOrderId,
        string $action,
        string $actorType,
        ?int $actorId,
        ?string $from,
        ?string $to,
        ?string $detail,
        array $meta,
        mixed $timestamp
    ): void {
        if (! $timestamp) {
            return;
        }

        CashfreeRecoveryEvent::query()->create([
            'merchant_order_id' => $merchantOrderId,
            'action' => $action,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'from_status' => $from,
            'to_status' => $to,
            'detail' => $detail,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
