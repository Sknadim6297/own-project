<?php

namespace App\Services\Booking;

use App\Helpers\ImageHelper;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\Rate;
use App\Models\SessionPlanPurchase;
use App\Models\User;
use App\Services\Mobile\ExpertBookingCatalog;
use App\Support\Catalogue\YuktiOneSessionPlans;
use App\Support\Experts\ExpertEligibility;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Pay-once multi-session entitlements. Remaining sessions never create a new payment.
 */
class SessionPlanPurchaseService
{
    public function __construct(private readonly ExpertBookingCatalog $catalog)
    {
    }

    public function tableReady(): bool
    {
        return Schema::hasTable('session_plan_purchases')
            && Schema::hasColumn('bookings', 'session_plan_purchase_id');
    }

    public function isPayOnceCheckout(?Rate $rate, int $pickCount): bool
    {
        return $rate instanceof Rate
            && YuktiOneSessionPlans::isMultiSession($rate->session_type)
            && $pickCount === 1;
    }

    public function checkoutSlotCount(Rate $rate, int $pickCount): int
    {
        $sessions = max(1, (int) $rate->num_sessions);
        if (YuktiOneSessionPlans::isMultiSession($rate->session_type) && $pickCount === 1) {
            return 1;
        }

        return $sessions;
    }

    /**
     * @return array{plan_total_sessions: int, checkout_slots: int, session_number: int, remaining_after_this: int, validity_label: ?string, pay_once: bool}
     */
    public function checkoutPresentation(?Rate $rate, int $pickCount): array
    {
        $sessions = max(1, (int) ($rate?->num_sessions ?? 1));
        $payOnce = $this->isPayOnceCheckout($rate, $pickCount);

        return [
            'plan_total_sessions' => $sessions,
            'checkout_slots' => $payOnce ? 1 : $sessions,
            'session_number' => 1,
            'remaining_after_this' => $payOnce ? max(0, $sessions - 1) : 0,
            'validity_label' => $rate ? YuktiOneSessionPlans::validityLabel($rate->session_type) : null,
            'pay_once' => $payOnce,
        ];
    }

    /**
     * Create the entitlement after a verified successful payment. Idempotent on payment reference.
     *
     * @param  array{payment_reference: string, merchant_order_id?: ?string, payment_id?: ?string, paid_amount: float|int|string, is_mock?: bool, is_sandbox?: bool, consultation_checkout_intent_id?: ?int}  $payment
     */
    public function attachPaidFirstSession(Booking $booking, ?Rate $rate, int $slotCount, array $payment): ?SessionPlanPurchase
    {
        if (! $this->tableReady() || ! $rate || ! $this->isPayOnceCheckout($rate, $slotCount)) {
            return null;
        }

        $reference = trim((string) ($payment['payment_reference'] ?? ''));
        if ($reference === '') {
            throw new RuntimeException('missing_plan_payment_reference');
        }

        $validTill = YuktiOneSessionPlans::validTill((string) $rate->session_type, now());
        if (! $validTill) {
            throw new RuntimeException('missing_plan_validity');
        }

        return DB::transaction(function () use ($booking, $rate, $payment, $reference, $validTill) {
            $existing = SessionPlanPurchase::query()
                ->where('payment_reference', $reference)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $this->linkBooking($booking, $existing, 1);

                return $existing;
            }

            $orderId = filled($payment['merchant_order_id'] ?? null) ? (string) $payment['merchant_order_id'] : null;
            if ($orderId) {
                $byOrder = SessionPlanPurchase::query()
                    ->where('gateway_merchant_order_id', $orderId)
                    ->lockForUpdate()
                    ->first();
                if ($byOrder) {
                    $this->linkBooking($booking, $byOrder, 1);

                    return $byOrder;
                }
            }

            $plan = YuktiOneSessionPlans::find($rate->session_type);
            $purchase = SessionPlanPurchase::query()->create([
                'user_id' => (int) $booking->user_id,
                'professional_id' => (int) $booking->professional_id,
                'rate_id' => (int) $rate->id,
                'plan_code' => $plan['code'] ?? $rate->plan_code,
                'plan_name' => (string) $rate->session_type,
                'duration' => $rate->duration,
                'session_count' => (int) $rate->num_sessions,
                'sessions_used' => 1,
                'package_price' => $rate->final_rate,
                'paid_amount' => $payment['paid_amount'],
                'payment_reference' => $reference,
                'gateway_merchant_order_id' => $orderId,
                'payment_id' => $payment['payment_id'] ?? $booking->payment_id,
                'consultation_checkout_intent_id' => $payment['consultation_checkout_intent_id'] ?? $booking->consultation_checkout_intent_id,
                'first_booking_id' => $booking->id,
                'valid_from' => now(),
                'valid_till' => $validTill,
                'status' => 'active',
                'is_mock_payment' => (bool) ($payment['is_mock'] ?? $booking->is_mock_payment),
                'is_sandbox_payment' => (bool) ($payment['is_sandbox'] ?? $booking->is_sandbox_payment),
            ]);

            $this->linkBooking($booking, $purchase, 1);

            return $purchase;
        }, 3);
    }

    public function rateForBooking(Booking $booking, ?int $rateId = null): ?Rate
    {
        if ($rateId) {
            $rate = Rate::query()->find($rateId);
            if ($rate && (int) $rate->professional_id === (int) $booking->professional_id) {
                return $rate;
            }
        }

        $plan = str_replace('_', ' ', (string) $booking->plan_type);

        return Rate::query()
            ->where('professional_id', $booking->professional_id)
            ->where(function ($query) use ($booking, $plan) {
                $query->where('session_type', $booking->plan_type)
                    ->orWhere('session_type', $plan)
                    ->orWhereRaw('LOWER(REPLACE(session_type, " ", "_")) = ?', [strtolower((string) $booking->plan_type)]);
            })
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForCustomer(int $userId): array
    {
        if (! $this->tableReady()) {
            return [];
        }

        return SessionPlanPurchase::query()
            ->with(['professional.profile', 'bookings.timedates'])
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (SessionPlanPurchase $purchase) => $this->present($purchase))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(SessionPlanPurchase $purchase): array
    {
        $expired = $purchase->valid_till && $purchase->valid_till->lt(now());
        $remaining = $purchase->remainingSessions();
        $canSchedule = ! $expired && $remaining > 0 && $purchase->status === 'active';
        $sessions = array_map(function (array $row) use ($canSchedule) {
            $row['can_book'] = $canSchedule && $row['status'] === 'unscheduled';

            return $row;
        }, $this->sessionRows($purchase));
        $completed = collect($sessions)->where('status', 'completed')->count();
        $booked = collect($sessions)->where('status', 'booked')->count();
        $purchase->loadMissing(['professional.profile', 'bookings.timedates']);

        return [
            'id' => $purchase->id,
            'professional' => [
                'id' => $purchase->professional_id,
                'name' => $purchase->professional?->name,
                'photo_url' => ImageHelper::professionalPhotoUrl($purchase->professional?->profile?->photo),
            ],
            'plan_name' => $purchase->plan_name,
            'plan_code' => $purchase->plan_code,
            'duration' => $purchase->duration,
            'session_count' => (int) $purchase->session_count,
            'sessions_used' => (int) $purchase->sessions_used,
            'sessions_booked' => $booked,
            'sessions_completed' => $completed,
            'remaining_sessions' => $remaining,
            'purchased_at' => optional($purchase->created_at)->toDateString(),
            'valid_from' => optional($purchase->valid_from)->toDateString(),
            'valid_till' => optional($purchase->valid_till)->toDateString(),
            'validity_label' => YuktiOneSessionPlans::validityLabel($purchase->plan_name),
            'status' => $expired ? 'expired' : ($remaining < 1 ? 'exhausted' : $purchase->status),
            'bucket' => ($expired || $purchase->status === 'cancelled') ? 'past' : 'active',
            'can_schedule' => $canSchedule,
            'sessions' => $sessions,
        ];
    }

    public function presentById(?int $purchaseId): ?array
    {
        if (! $purchaseId || ! $this->tableReady()) {
            return null;
        }

        $purchase = SessionPlanPurchase::query()
            ->with(['professional.profile', 'bookings.timedates'])
            ->find($purchaseId);

        return $purchase ? $this->present($purchase) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sessionRows(SessionPlanPurchase $purchase): array
    {
        $purchase->loadMissing('bookings.timedates');
        $byIndex = $purchase->bookings->keyBy(fn (Booking $booking) => (int) $booking->session_plan_index);
        if (! $byIndex->has(1) && $purchase->first_booking_id) {
            $first = $purchase->bookings->firstWhere('id', $purchase->first_booking_id)
                ?? Booking::query()->with('timedates')->find($purchase->first_booking_id);
            if ($first) {
                $byIndex->put(1, $first);
            }
        }

        $rows = [];
        for ($index = 1; $index <= (int) $purchase->session_count; $index++) {
            $booking = $byIndex->get($index);
            $slot = $booking?->timedates?->sortBy('date')->first();
            $status = $this->sessionStatus($booking, $slot);
            $rows[] = [
                'index' => $index,
                'status' => $status,
                'label' => ucfirst($status),
                'booking_id' => $booking?->id,
                'date' => $slot?->date ? substr((string) $slot->date, 0, 10) : null,
                'time_slot' => $slot?->time_slot ? BookingTimedate::normalizeTimeSlot($slot->time_slot) : null,
                'can_book' => $status === 'unscheduled',
            ];
        }

        return $rows;
    }

    private function sessionStatus(?Booking $booking, mixed $slot): string
    {
        if (! $booking) {
            return 'unscheduled';
        }
        $slotStatus = strtolower((string) ($slot->status ?? ''));
        $bookingStatus = strtolower((string) $booking->status);
        if (BookingTimedate::isReleasedStatus($slotStatus) || in_array($bookingStatus, ['cancelled', 'canceled'], true)) {
            return 'cancelled';
        }
        if (in_array($slotStatus, ['completed', 'complete', 'done'], true) || $bookingStatus === 'completed') {
            return 'completed';
        }

        return 'booked';
    }

    public function scheduleRemaining(User $user, int $purchaseId, string $date, string $timeSlot): Booking
    {
        if (! $this->tableReady()) {
            throw ValidationException::withMessages(['purchase' => 'Prepaid sessions are not available yet.']);
        }

        return DB::transaction(function () use ($user, $purchaseId, $date, $timeSlot) {
            $purchase = SessionPlanPurchase::query()->whereKey($purchaseId)->lockForUpdate()->first();
            if (! $purchase || (int) $purchase->user_id !== (int) $user->id) {
                throw ValidationException::withMessages(['purchase' => 'This session plan was not found.']);
            }
            if ($purchase->status !== 'active') {
                throw ValidationException::withMessages(['purchase' => 'This session plan is not active.']);
            }
            if ($purchase->valid_till && $purchase->valid_till->lt(now())) {
                $purchase->status = 'expired';
                $purchase->save();
                throw ValidationException::withMessages(['purchase' => 'This session plan has expired.']);
            }
            if ($purchase->remainingSessions() < 1) {
                $purchase->status = 'exhausted';
                $purchase->save();
                throw ValidationException::withMessages(['purchase' => 'All sessions on this plan are already booked.']);
            }
            if (Carbon::parse($date)->endOfDay()->gt($purchase->valid_till)) {
                throw ValidationException::withMessages(['date' => 'Choose a date before this plan expires.']);
            }

            $professional = Professional::query()->lockForUpdate()->find($purchase->professional_id);
            if (! $professional) {
                throw ValidationException::withMessages(['purchase' => 'This expert is no longer available.']);
            }
            $block = app(ExpertEligibility::class)->bookingBlockReason($professional);
            if ($block !== null) {
                throw ValidationException::withMessages(['purchase' => $block]);
            }

            $rate = $purchase->rate_id ? Rate::query()->find($purchase->rate_id) : null;
            if (! $rate) {
                $rate = new Rate([
                    'professional_id' => $purchase->professional_id,
                    'session_type' => $purchase->plan_name,
                    'num_sessions' => 1,
                    'duration' => $purchase->duration,
                    'final_rate' => $purchase->package_price,
                ]);
            }
            $one = clone $rate;
            $one->num_sessions = 1;
            $pick = $this->catalog->validatePicks((int) $professional->id, $one, [[
                'date' => $date,
                'time_slot' => $timeSlot,
            ]])[0];

            if (BookingTimedate::isSlotBooked($professional->id, $pick['date'], $pick['time_slot'])) {
                throw ValidationException::withMessages(['slots' => 'That time is no longer available.']);
            }

            $index = (int) $purchase->sessions_used + 1;
            $first = Booking::query()->find($purchase->first_booking_id);
            $booking = new Booking();
            $booking->user_id = $user->id;
            $booking->professional_id = $professional->id;
            $booking->plan_type = $first?->plan_type ?: strtolower(str_replace(' ', '_', (string) $purchase->plan_name));
            $booking->session_plan_purchase_id = $purchase->id;
            $booking->session_plan_index = $index;
            $booking->is_prepaid_session = true;
            $booking->customer_phone = $first?->customer_phone ?: $user->phone;
            $booking->service_name = $first?->service_name ?: 'N/A';
            $booking->service_id = $first?->service_id;
            $booking->sub_service_id = $first?->sub_service_id;
            $booking->sub_service_name = $first?->sub_service_name;
            $booking->session_type = 'online';
            $booking->customer_name = $user->name;
            $booking->customer_email = $user->email;
            $booking->amount = 0;
            $booking->base_amount = 0;
            $booking->cgst_amount = 0;
            $booking->sgst_amount = 0;
            $booking->igst_amount = 0;
            $booking->payment_status = 'prepaid';
            $booking->paid_status = 'prepaid';
            $booking->payment_method = 'prepaid_plan';
            $booking->month = Carbon::parse($pick['date'])->format('M');
            $booking->booking_date = $pick['date'];
            $booking->days = json_encode([Carbon::parse($pick['date'])->day]);
            $booking->time_slot = json_encode([$pick['time_slot']]);
            $booking->status = 'pending';
            $booking->is_mock_payment = (bool) $purchase->is_mock_payment;
            $booking->is_sandbox_payment = (bool) $purchase->is_sandbox_payment;
            $booking->save();

            BookingTimedate::create([
                'booking_id' => $booking->id,
                'date' => $pick['date'],
                'time_slot' => $pick['time_slot'],
                'status' => 'pending',
            ]);

            $purchase->sessions_used = $index;
            if ($purchase->remainingSessions() < 1) {
                $purchase->status = 'exhausted';
            }
            $purchase->save();

            return $booking->fresh('timedates');
        }, 3);
    }

    public function assertBookableRate(?Rate $rate, int $professionalId): Rate
    {
        if (! $rate instanceof Rate || (int) $rate->professional_id !== $professionalId) {
            throw ValidationException::withMessages(['rate' => 'Selected consultation plan is no longer available.']);
        }
        if (! YuktiOneSessionPlans::isCustomerVisible($rate)) {
            throw ValidationException::withMessages(['rate' => 'This plan is not available for new bookings.']);
        }

        return $rate;
    }

    private function linkBooking(Booking $booking, SessionPlanPurchase $purchase, int $index): void
    {
        if (! Schema::hasColumn('bookings', 'session_plan_purchase_id')) {
            return;
        }
        $booking->session_plan_purchase_id = $purchase->id;
        $booking->session_plan_index = $index;
        $booking->is_prepaid_session = false;
        $booking->save();
    }
}
