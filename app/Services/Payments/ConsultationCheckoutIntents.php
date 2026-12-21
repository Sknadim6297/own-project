<?php

namespace App\Services\Payments;

use App\Models\ConsultationCheckoutIntent;
use App\Models\ConsultationGatewayEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Durable local record for consultation orders and recovery after lost callbacks. */
class ConsultationCheckoutIntents
{
    public function beginMock(int $userId, int $amountPaise, array $quote): ConsultationCheckoutIntent
    {
        app(MockConsultationGateway::class)->requireAvailable();

        return DB::transaction(function () use ($userId, $amountPaise, $quote) {
            $intent = $this->begin($userId, $amountPaise, $quote);
            $intent->forceFill([
                'mock_order_reference' => 'mock_order_'.Str::uuid(),
                'status' => 'open',
            ])->save();

            return $intent;
        });
    }

    public function ownedMock(string $publicId, int $userId, bool $lock = false): ConsultationCheckoutIntent
    {
        app(MockConsultationGateway::class)->requireAvailable();

        return ConsultationCheckoutIntent::query()
            ->where('public_id', $publicId)
            ->where('user_id', $userId)
            ->whereNotNull('mock_order_reference')
            ->whereNull('razorpay_order_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->firstOrFail();
    }

    /**
     * The confirmed checkout that completed the same booking attempt as an unpaid one: either a
     * recorded retry of it or a checkout opened from the same server-issued draft.
     */
    public function confirmedReplacement(ConsultationCheckoutIntent $checkout): ?ConsultationCheckoutIntent
    {
        if ($checkout->status === 'confirmed') {
            return null;
        }
        $draftId = $checkout->quote_snapshot['booking_data']['draft_id'] ?? null;

        return ConsultationCheckoutIntent::query()
            ->where('user_id', $checkout->user_id)
            ->whereKeyNot($checkout->id)
            ->where('status', 'confirmed')
            ->whereNotNull('mock_order_reference')
            ->where(fn ($query) => $query->where('quote_snapshot->retry_of', $checkout->public_id)
                ->when(filled($draftId), fn ($query) => $query->orWhere('quote_snapshot->booking_data->draft_id', $draftId)))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('bookings')
                ->whereColumn('bookings.consultation_checkout_intent_id', 'consultation_checkout_intents.id')
                ->where('bookings.is_mock_payment', true))
            ->latest('id')
            ->first();
    }

    public function begin(int $userId, int $amountPaise, array $quote): ConsultationCheckoutIntent
    {
        if ($amountPaise < 1) {
            throw new RuntimeException('Consultation payment amount must be positive.');
        }

        return ConsultationCheckoutIntent::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'expected_amount_paise' => $amountPaise,
            'currency' => 'INR',
            'quote_snapshot' => $quote,
            'status' => 'creating',
        ]);
    }

    public function attachOrder(ConsultationCheckoutIntent $intent, string $orderId): void
    {
        DB::transaction(function () use ($intent, $orderId): void {
            $locked = ConsultationCheckoutIntent::query()->lockForUpdate()->findOrFail($intent->id);
            if ($locked->razorpay_order_id !== null && $locked->razorpay_order_id !== $orderId) {
                throw new RuntimeException('Checkout intent is already bound to a different order.');
            }
            $locked->razorpay_order_id = $orderId;
            $locked->status = 'open';
            $capturedEvent = ConsultationGatewayEvent::query()
                ->where('checkout_intent_id', $locked->id)
                ->where('razorpay_order_id', $orderId)
                ->where('gateway_status', 'captured')
                ->latest('id')
                ->first();
            if ($capturedEvent && (int) $capturedEvent->amount_paise === (int) $locked->expected_amount_paise
                && $capturedEvent->currency === 'INR' && $capturedEvent->razorpay_payment_id) {
                $locked->razorpay_payment_id = $capturedEvent->razorpay_payment_id;
                $locked->captured_at = $capturedEvent->received_at;
                $locked->status = 'captured_unconfirmed';
            }
            $locked->save();
        }, 3);
    }

    public function markCaptured(string $orderId, string $paymentId, int $amountPaise): ?ConsultationCheckoutIntent
    {
        return DB::transaction(function () use ($orderId, $paymentId, $amountPaise) {
            $intent = ConsultationCheckoutIntent::query()->where('razorpay_order_id', $orderId)->lockForUpdate()->first();
            if (! $intent) {
                return null;
            }
            if ($intent->expected_amount_paise !== $amountPaise || $intent->currency !== 'INR') {
                throw new RuntimeException('Captured consultation payment does not match its durable quote.');
            }
            if ($intent->razorpay_payment_id && $intent->razorpay_payment_id !== $paymentId) {
                throw new RuntimeException('Checkout intent already has a different captured payment.');
            }
            $intent->razorpay_payment_id = $paymentId;
            $intent->captured_at ??= now();
            if ($intent->status !== 'confirmed') {
                $intent->status = 'captured_unconfirmed';
            }
            $intent->save();

            return $intent;
        }, 3);
    }

    public function markConfirmed(string $orderId, string $paymentId): void
    {
        ConsultationCheckoutIntent::query()->where('razorpay_order_id', $orderId)
            ->where('razorpay_payment_id', $paymentId)
            ->whereIn('status', ['captured_unconfirmed', 'confirmed'])
            ->update(['status' => 'confirmed', 'booking_confirmed_at' => now(), 'updated_at' => now()]);
    }

    public function markFailed(string $orderId): void
    {
        ConsultationCheckoutIntent::query()->where('razorpay_order_id', $orderId)
            ->whereIn('status', ['creating', 'open'])
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }

    public function markCreationFailed(ConsultationCheckoutIntent $intent): void
    {
        ConsultationCheckoutIntent::query()
            ->whereKey($intent->id)
            ->whereNull('razorpay_order_id')
            ->where('status', 'creating')
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }

    /** Store only normalized gateway fields and a digest; raw webhook PII is not retained. */
    public function recordEvent(array $event, string $rawPayload, ?ConsultationCheckoutIntent $intent): void
    {
        $entity = data_get($event, 'payload.payment.entity', []);
        $refund = data_get($event, 'payload.refund.entity', []);
        $orderId = (string) ($entity['order_id'] ?? data_get($event, 'payload.order.entity.id', ''));
        $paymentId = (string) ($entity['id'] ?? $refund['payment_id'] ?? '');
        $eventKey = (string) ($event['event_id'] ?? $event['id'] ?? hash('sha256', $rawPayload));

        $attributes = [
            'event_key' => $eventKey,
            'event_type' => substr((string) ($event['event'] ?? 'unknown'), 0, 64),
            'checkout_intent_id' => $intent?->id,
            'razorpay_order_id' => $orderId !== '' ? $orderId : null,
            'razorpay_payment_id' => $paymentId !== '' ? $paymentId : null,
            'gateway_status' => isset($entity['status']) ? strtolower(substr((string) $entity['status'], 0, 32)) : (isset($refund['status']) ? strtolower(substr((string) $refund['status'], 0, 32)) : null),
            'amount_paise' => isset($entity['amount']) ? max(0, (int) $entity['amount']) : (isset($refund['amount']) ? max(0, (int) $refund['amount']) : null),
            'currency' => isset($entity['currency']) ? strtoupper(substr((string) $entity['currency'], 0, 3)) : (isset($refund['currency']) ? strtoupper(substr((string) $refund['currency'], 0, 3)) : null),
            'payload_sha256' => hash('sha256', $rawPayload),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('consultation_gateway_events')->insertOrIgnore($attributes);
    }
}
