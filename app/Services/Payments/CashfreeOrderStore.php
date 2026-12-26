<?php

namespace App\Services\Payments;

use App\Models\CashfreePaymentOrder;
use App\Models\ConsultationCheckoutIntent;
use Illuminate\Support\Facades\Schema;

class CashfreeOrderStore
{
    /**
     * @param  array<string, mixed>  $intent
     */
    public function remember(string $merchantOrderId, array $intent): void
    {
        if ($merchantOrderId === '' || ! Schema::hasTable('cashfree_payment_orders')) {
            return;
        }

        $paise = (int) ($intent['paise'] ?? 0);
        if ($paise < 1) {
            return;
        }

        $existing = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
        if ($existing && in_array($existing->status, ['finalized', 'captured', 'recovery_required', 'refund_review', 'awaiting_customer'], true)) {
            return;
        }

        $snapshot = $intent;
        if (! isset($snapshot['gateway_environment']) && PaymentGatewaySupport::driver() === PaymentGatewaySupport::DRIVER_CASHFREE) {
            $snapshot['gateway_environment'] = (string) config('services.cashfree.env', 'sandbox');
        }

        $classified = PaymentEnvironment::fromGatewayEvidence(
            isset($snapshot['gateway_environment']) ? (string) $snapshot['gateway_environment'] : null,
            ! empty($snapshot['fixture'])
        );
        $gatewayEnvironment = $classified === PaymentEnvironment::LIVE
            ? 'production'
            : ($classified === PaymentEnvironment::SANDBOX ? 'sandbox' : null);

        CashfreePaymentOrder::query()->updateOrCreate(
            ['merchant_order_id' => $merchantOrderId],
            [
                'source' => (string) ($intent['source'] ?? 'unknown'),
                'user_id' => $intent['user_id'] ?? null,
                'professional_id' => $intent['professional_id'] ?? null,
                'expected_amount_paise' => $paise,
                'currency' => 'INR',
                'gateway_environment' => $gatewayEnvironment,
                'intent_snapshot' => $snapshot,
                'status' => in_array($existing?->status, ['recovery_required', 'refund_review', 'awaiting_customer'], true)
                    ? $existing->status
                    : 'open',
            ]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recall(string $merchantOrderId): ?array
    {
        if ($merchantOrderId === '') {
            return null;
        }

        if (Schema::hasTable('cashfree_payment_orders')) {
            $order = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
            if ($order && is_array($order->intent_snapshot)) {
                return $order->intent_snapshot + [
                    'source' => $order->source,
                    'user_id' => $order->user_id,
                    'professional_id' => $order->professional_id,
                    'paise' => $order->expected_amount_paise,
                ];
            }
        }

        $consultation = ConsultationCheckoutIntent::query()
            ->where('gateway_merchant_order_id', $merchantOrderId)
            ->first();
        if (! $consultation) {
            return null;
        }

        $quote = is_array($consultation->quote_snapshot) ? $consultation->quote_snapshot : [];

        return [
            'source' => 'web_consultation',
            'user_id' => $consultation->user_id,
            'professional_id' => $quote['professional_id'] ?? ($quote['booking_data']['professional_id'] ?? null),
            'paise' => (int) $consultation->expected_amount_paise,
            'booking_data' => $quote['booking_data'] ?? [],
            'gst_details' => $quote['gst_details'] ?? [],
            'phone' => $quote['phone'] ?? null,
            'consultation_checkout_intent_id' => $consultation->id,
        ];
    }

    public function markCaptured(string $merchantOrderId, string $paymentId): void
    {
        if (! Schema::hasTable('cashfree_payment_orders')) {
            return;
        }

        CashfreePaymentOrder::query()
            ->where('merchant_order_id', $merchantOrderId)
            ->whereIn('status', ['open', 'captured', 'recovery_required', 'awaiting_customer'])
            ->update([
                'status' => 'captured',
                'gateway_payment_id' => $paymentId,
                'captured_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function markFinalized(string $merchantOrderId, string $paymentId, ?int $recordId = null): void
    {
        if (! Schema::hasTable('cashfree_payment_orders')) {
            return;
        }

        CashfreePaymentOrder::query()
            ->where('merchant_order_id', $merchantOrderId)
            ->update([
                'status' => 'finalized',
                'gateway_payment_id' => $paymentId,
                'finalized_record_id' => $recordId,
                'recovery_reason' => null,
                'recovery_detail' => null,
                'finalized_at' => now(),
                'captured_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function markRecovery(string $merchantOrderId, string $paymentId, string $reason, string $detail): void
    {
        if (! Schema::hasTable('cashfree_payment_orders')) {
            return;
        }

        $order = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
        if (! $order) {
            $intent = $this->recall($merchantOrderId) ?? [];
            $this->remember($merchantOrderId, $intent + ['paise' => (int) ($intent['paise'] ?? 0)]);
        }

        $blocked = in_array($reason, CashfreeRecoveryService::PERMANENT_REASONS, true);
        $payload = [
            'status' => 'recovery_required',
            'gateway_payment_id' => $paymentId !== '' ? $paymentId : null,
            'recovery_reason' => $reason,
            'recovery_detail' => $detail,
            'captured_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('cashfree_payment_orders', 'auto_retry_blocked')) {
            $payload['auto_retry_blocked'] = $blocked;
        }

        CashfreePaymentOrder::query()
            ->where('merchant_order_id', $merchantOrderId)
            ->where('status', '!=', 'finalized')
            ->update($payload);

        if (Schema::hasTable('cashfree_recovery_events')) {
            app(CashfreeRecoveryService::class)->record(
                $merchantOrderId,
                $reason === 'slot_conflict' ? 'slot_conflict' : 'finalization_failed',
                'system',
                null,
                $order?->status,
                'recovery_required',
                $detail,
                ['reason' => $reason]
            );
        }
    }
}
