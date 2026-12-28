<?php

namespace App\Services\Payments;

use App\Models\ConsultationCheckoutIntent;
use App\Models\ConsultationGatewayEvent;
use Illuminate\Database\Eloquent\Builder;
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

        $gateway = PaymentGatewaySupport::driver();

        return ConsultationCheckoutIntent::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'payment_gateway' => $gateway === MockConsultationGateway::NAME ? null : $gateway,
            'gateway_environment' => $gateway === PaymentGatewaySupport::DRIVER_CASHFREE
                ? (string) config('services.cashfree.env', 'sandbox')
                : null,
            'expected_amount_paise' => $amountPaise,
            'currency' => 'INR',
            'quote_snapshot' => $quote,
            'status' => 'creating',
        ]);
    }

    public function attachCashfreeOrder(
        ConsultationCheckoutIntent $intent,
        string $merchantOrderId,
        string $cfOrderId,
        string $paymentSessionId,
        ?\DateTimeInterface $orderExpiresAt = null,
    ): void {
        DB::transaction(function () use ($intent, $merchantOrderId, $cfOrderId, $paymentSessionId, $orderExpiresAt): void {
            $locked = ConsultationCheckoutIntent::query()->lockForUpdate()->findOrFail($intent->id);
            if ($locked->gateway_merchant_order_id && $locked->gateway_merchant_order_id !== $merchantOrderId) {
                throw new RuntimeException('Checkout intent is already bound to a different order.');
            }
            $locked->payment_gateway = PaymentGatewaySupport::DRIVER_CASHFREE;
            $locked->gateway_environment = (string) config('services.cashfree.env', 'sandbox');
            $locked->gateway_merchant_order_id = $merchantOrderId;
            $locked->cashfree_cf_order_id = $cfOrderId;
            $locked->payment_session_id = $paymentSessionId;
            $locked->order_expires_at = $orderExpiresAt;
            $locked->status = 'open';
            $this->applyCapturedEventToIntent($locked, $merchantOrderId);
            $locked->save();
        }, 3);
    }

    public function attachOrder(ConsultationCheckoutIntent $intent, string $orderId): void
    {
        DB::transaction(function () use ($intent, $orderId): void {
            $locked = ConsultationCheckoutIntent::query()->lockForUpdate()->findOrFail($intent->id);
            if ($locked->razorpay_order_id !== null && $locked->razorpay_order_id !== $orderId) {
                throw new RuntimeException('Checkout intent is already bound to a different order.');
            }
            $locked->payment_gateway = PaymentGatewaySupport::DRIVER_RAZORPAY;
            $locked->razorpay_order_id = $orderId;
            $locked->status = 'open';
            $this->applyCapturedEventToIntent($locked, $orderId);
            $locked->save();
        }, 3);
    }

    public function markCaptured(string $orderId, string $paymentId, int $amountPaise): ?ConsultationCheckoutIntent
    {
        return DB::transaction(function () use ($orderId, $paymentId, $amountPaise) {
            $intent = $this->intentByOrderReferenceQuery($orderId)->lockForUpdate()->first();
            if (! $intent) {
                return null;
            }
            if ($intent->expected_amount_paise !== $amountPaise || $intent->currency !== 'INR') {
                throw new RuntimeException('Captured consultation payment does not match its durable quote.');
            }
            if ($intent->payment_gateway === PaymentGatewaySupport::DRIVER_CASHFREE) {
                if ($intent->gateway_payment_id && $intent->gateway_payment_id !== $paymentId) {
                    throw new RuntimeException('Checkout intent already has a different captured payment.');
                }
                $intent->gateway_payment_id = $paymentId;
            } else {
                if ($intent->razorpay_payment_id && $intent->razorpay_payment_id !== $paymentId) {
                    throw new RuntimeException('Checkout intent already has a different captured payment.');
                }
                $intent->razorpay_payment_id = $paymentId;
            }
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
        $this->intentByOrderReferenceQuery($orderId)
            ->where(function (Builder $query) use ($paymentId) {
                $query->where('gateway_payment_id', $paymentId)
                    ->orWhere('razorpay_payment_id', $paymentId);
            })
            ->whereIn('status', ['captured_unconfirmed', 'confirmed'])
            ->update(['status' => 'confirmed', 'booking_confirmed_at' => now(), 'updated_at' => now()]);
    }

    public function markFailed(string $orderId): void
    {
        $this->intentByOrderReferenceQuery($orderId)
            ->whereIn('status', ['creating', 'open'])
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }

    public function markCreationFailed(ConsultationCheckoutIntent $intent): void
    {
        ConsultationCheckoutIntent::query()
            ->whereKey($intent->id)
            ->whereNull('razorpay_order_id')
            ->whereNull('gateway_merchant_order_id')
            ->where('status', 'creating')
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }

    public function intentByOrderReference(string $orderRef): ?ConsultationCheckoutIntent
    {
        return $this->intentByOrderReferenceQuery($orderRef)->first();
    }

    private function intentByOrderReferenceQuery(string $orderRef): Builder
    {
        return ConsultationCheckoutIntent::query()->where(function (Builder $query) use ($orderRef) {
            $query->where('gateway_merchant_order_id', $orderRef)
                ->orWhere('razorpay_order_id', $orderRef);
        });
    }

    private function applyCapturedEventToIntent(ConsultationCheckoutIntent $locked, string $orderRef): void
    {
        $capturedEvent = ConsultationGatewayEvent::query()
            ->where('checkout_intent_id', $locked->id)
            ->where(function (Builder $query) use ($orderRef) {
                $query->where('gateway_merchant_order_id', $orderRef)
                    ->orWhere('razorpay_order_id', $orderRef);
            })
            ->whereIn('gateway_status', ['captured', 'success', 'paid'])
            ->latest('id')
            ->first();
        if ($capturedEvent && (int) $capturedEvent->amount_paise === (int) $locked->expected_amount_paise
            && $capturedEvent->currency === 'INR') {
            $paymentId = $capturedEvent->gateway_payment_id ?: $capturedEvent->razorpay_payment_id;
            if ($paymentId) {
                if ($locked->payment_gateway === PaymentGatewaySupport::DRIVER_CASHFREE) {
                    $locked->gateway_payment_id = $paymentId;
                } else {
                    $locked->razorpay_payment_id = $paymentId;
                }
                $locked->captured_at = $capturedEvent->received_at;
                $locked->status = 'captured_unconfirmed';
            }
        }
    }

    /** Store only normalized gateway fields and a digest; raw webhook PII is not retained. */
    public function recordEvent(array $event, string $rawPayload, ?ConsultationCheckoutIntent $intent): void
    {
        $entity = data_get($event, 'payload.payment.entity', []);
        $refund = data_get($event, 'payload.refund.entity', []);
        $orderId = (string) ($entity['order_id'] ?? data_get($event, 'payload.order.entity.id', ''));
        $paymentId = (string) ($entity['id'] ?? $refund['payment_id'] ?? '');
        $eventKey = (string) ($event['event_id'] ?? $event['id'] ?? hash('sha256', $rawPayload));

        $isCashfree = isset($event['type']) || data_get($event, 'data.order.order_id');
        $merchantOrderId = (string) (data_get($event, 'data.order.order_id') ?? $orderId);
        $gatewayPaymentId = (string) (data_get($event, 'data.payment.cf_payment_id') ?? $paymentId);
        $gatewayStatusRaw = data_get($event, 'data.payment.payment_status')
            ?? ($entity['status'] ?? ($refund['status'] ?? null));

        $attributes = [
            'event_key' => $eventKey,
            'event_type' => substr((string) ($event['event'] ?? $event['type'] ?? 'unknown'), 0, 64),
            'payment_gateway' => $isCashfree ? PaymentGatewaySupport::DRIVER_CASHFREE : PaymentGatewaySupport::DRIVER_RAZORPAY,
            'checkout_intent_id' => $intent?->id,
            'gateway_merchant_order_id' => $merchantOrderId !== '' ? $merchantOrderId : null,
            'gateway_payment_id' => $gatewayPaymentId !== '' ? $gatewayPaymentId : null,
            'razorpay_order_id' => (! $isCashfree && $orderId !== '') ? $orderId : null,
            'razorpay_payment_id' => (! $isCashfree && $paymentId !== '') ? $paymentId : null,
            'gateway_status' => isset($gatewayStatusRaw) ? strtolower(substr((string) $gatewayStatusRaw, 0, 32)) : null,
            'amount_paise' => $isCashfree
                ? PaymentGatewaySupport::inrDecimalToPaise(data_get($event, 'data.payment.payment_amount', data_get($event, 'data.order.order_amount', 0)))
                : (isset($entity['amount']) ? max(0, (int) $entity['amount']) : (isset($refund['amount']) ? max(0, (int) $refund['amount']) : null)),
            'currency' => $isCashfree
                ? strtoupper(substr((string) data_get($event, 'data.payment.payment_currency', data_get($event, 'data.order.order_currency', 'INR')), 0, 3))
                : (isset($entity['currency']) ? strtoupper(substr((string) $entity['currency'], 0, 3)) : (isset($refund['currency']) ? strtoupper(substr((string) $refund['currency'], 0, 3)) : null)),
            'payload_sha256' => hash('sha256', $rawPayload),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('consultation_gateway_events')->insertOrIgnore($attributes);
    }
}
