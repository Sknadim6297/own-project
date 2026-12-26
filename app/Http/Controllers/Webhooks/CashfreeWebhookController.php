<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\CashfreeWebhookEvent;
use App\Models\ConsultationCheckoutIntent;
use App\Models\PaymentFailureLog;
use App\Models\ProfessionalPlanPurchase;
use App\Services\Payments\CashfreeOrderStore;
use App\Services\Payments\CashfreePaymentReconciler;
use App\Services\Payments\CashfreePaymentService;
use App\Services\Payments\ConsultationCheckoutIntents;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CashfreeWebhookController extends Controller
{
    public function __construct(
        private readonly CashfreePaymentService $cashfree,
        private readonly ConsultationPaymentGateway $gateway,
        private readonly CashfreePaymentReconciler $reconciler,
        private readonly CashfreeOrderStore $orders,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $payload = $request->getContent();
        $signature = $request->header('x-webhook-signature');
        $timestamp = $request->header('x-webhook-timestamp');

        if (! $this->cashfree->verifyWebhookSignature($payload, $signature, $timestamp)) {
            Log::warning('Cashfree webhook rejected: invalid or missing signature');

            return response('Invalid signature', 400);
        }

        $event = json_decode($payload, true);
        if (! is_array($event)) {
            return response('Invalid payload', 400);
        }

        $type = strtoupper((string) ($event['type'] ?? ''));
        $merchantOrderId = (string) data_get($event, 'data.order.order_id', '');
        $cfPaymentId = (string) data_get($event, 'data.payment.cf_payment_id', '');
        $intentPublicId = (string) data_get($event, 'data.order.order_tags.consultation_checkout_intent', '');
        $idempotencyHeader = (string) $request->header('x-idempotency-header', '');

        $consultationIntent = $merchantOrderId !== ''
            ? ConsultationCheckoutIntent::query()->where('gateway_merchant_order_id', $merchantOrderId)->first()
            : null;
        if (! $consultationIntent && $intentPublicId !== '') {
            $consultationIntent = ConsultationCheckoutIntent::query()->where('public_id', $intentPublicId)->first();
        }

        if ($consultationIntent) {
            app(ConsultationCheckoutIntents::class)->recordEvent($event, $payload, $consultationIntent);
        }

        $eventKey = $idempotencyHeader !== ''
            ? substr($idempotencyHeader, 0, 128)
            : hash('sha256', $type.'|'.$merchantOrderId.'|'.$cfPaymentId.'|'.hash('sha256', $payload));

        if (! $this->claimDurableEvent($eventKey, $type, $merchantOrderId, $cfPaymentId, $payload)) {
            return response('Duplicate event', 200);
        }

        $lockKey = 'cashfree-webhook:'.$eventKey;
        $lock = Cache::lock($lockKey, 30);
        try {
            if (! $lock->get()) {
                $this->markEventFailed($eventKey);

                return response('Busy', 500);
            }
        } catch (\Throwable) {
            $lock = null;
            if (! Cache::add($lockKey.':soft', 1, 30)) {
                $this->markEventFailed($eventKey);

                return response('Busy', 500);
            }
        }

        try {
            match (true) {
                str_contains($type, 'SUCCESS') => $this->handlePaymentSuccess($event),
                str_contains($type, 'FAILED') => $this->handlePaymentFailed($event),
                str_contains($type, 'USER_DROPPED') => $this->handlePaymentDropped($event),
                default => Log::info('Cashfree webhook ignored event', ['type' => $type]),
            };
            $this->markEventProcessed($eventKey);
        } catch (\Throwable $e) {
            $this->markEventFailed($eventKey);
            Log::error('Cashfree webhook processing failed', [
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return response('Processing error', 500);
        } finally {
            optional($lock)->release();
        }

        return response('OK', 200);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handlePaymentSuccess(array $event): void
    {
        $merchantOrderId = (string) data_get($event, 'data.order.order_id', '');
        $cfPaymentId = (string) data_get($event, 'data.payment.cf_payment_id', '');
        $amountPaise = PaymentGatewaySupport::inrDecimalToPaise(data_get($event, 'data.payment.payment_amount', 0));
        $currency = strtoupper((string) data_get($event, 'data.payment.payment_currency', 'INR'));
        $status = strtoupper((string) data_get($event, 'data.payment.payment_status', ''));
        $orderAmountPaise = PaymentGatewaySupport::inrDecimalToPaise(data_get($event, 'data.order.order_amount', 0));
        $orderCurrency = strtoupper((string) data_get($event, 'data.order.order_currency', 'INR'));

        if ($merchantOrderId === '' || $cfPaymentId === '' || $status !== 'SUCCESS') {
            return;
        }
        if ($currency !== 'INR' || ($orderCurrency !== '' && $orderCurrency !== 'INR')) {
            throw new \RuntimeException('Cashfree webhook currency mismatch.');
        }

        $intent = $this->orders->recall($merchantOrderId) ?? $this->gateway->recallOrder($merchantOrderId);
        $expected = (int) ($intent['paise'] ?? 0);
        if ($expected > 0 && (($amountPaise > 0 && $expected !== $amountPaise) || ($orderAmountPaise > 0 && $expected !== $orderAmountPaise))) {
            $this->orders->markRecovery($merchantOrderId, $cfPaymentId, 'amount_mismatch', 'Webhook amount did not match the durable order.');
            Log::error('Cashfree webhook: amount mismatch', [
                'order_id' => $merchantOrderId,
                'expected' => $expected,
                'actual' => $amountPaise,
            ]);

            return;
        }

        $result = $this->reconciler->reconcile($merchantOrderId);
        $status = (string) ($result['status'] ?? '');
        if (in_array($status, ['unpaid', 'busy', 'missing_intent'], true)) {
            throw new \RuntimeException('Cashfree webhook success is not yet authoritative captured evidence.');
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handlePaymentFailed(array $event): void
    {
        $this->recordFailure($event, 'failed');
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handlePaymentDropped(array $event): void
    {
        $this->recordFailure($event, 'user_dropped');
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function recordFailure(array $event, string $reason): void
    {
        $merchantOrderId = (string) data_get($event, 'data.order.order_id', '');
        $cfPaymentId = (string) data_get($event, 'data.payment.cf_payment_id', '');
        $intent = $merchantOrderId !== '' ? ($this->orders->recall($merchantOrderId) ?? $this->gateway->recallOrder($merchantOrderId)) : null;

        if ($merchantOrderId !== '') {
            if ($this->reconciler->alreadyFinalized($merchantOrderId)) {
                return;
            }
            app(ConsultationCheckoutIntents::class)->markFailed($merchantOrderId);
        }

        try {
            PaymentFailureLog::query()->create([
                'user_id' => $intent['user_id'] ?? null,
                'professional_id' => $intent['professional_id'] ?? null,
                'booking_type' => $intent['source'] ?? 'cashfree_webhook',
                'razorpay_payment_id' => null,
                'razorpay_order_id' => null,
                'error_code' => (string) data_get($event, 'data.payment.payment_status', $reason),
                'error_description' => (string) data_get($event, 'data.payment.payment_message', 'Cashfree webhook payment update'),
                'error_reason' => $reason,
                'amount' => PaymentGatewaySupport::inrDecimalToPaise(data_get($event, 'data.payment.payment_amount', $intent['paise'] ?? 0)),
                'currency' => 'INR',
                'reference_id' => 'CF-WH-'.time().'-'.($intent['user_id'] ?? '0'),
                'user_details' => $intent ? [
                    'source' => $intent['source'] ?? null,
                    'order_id' => $merchantOrderId,
                    'gateway_payment_id' => $cfPaymentId,
                ] : null,
                'notes' => 'Recorded from Cashfree webhook',
            ]);
        } catch (\Throwable $e) {
            Log::error('Cashfree webhook: could not store payment failure', ['error' => $e->getMessage()]);
        }

        if (is_array($intent) && ($intent['source'] ?? '') === 'additional_service' && ! empty($intent['additional_service_id'])) {
            AdditionalService::whereKey($intent['additional_service_id'])
                ->where('payment_status', '!=', 'paid')
                ->update([
                    'payment_status' => 'failed',
                    'payment_failure_reason' => (string) data_get($event, 'data.payment.payment_message', 'Payment failed'),
                ]);
        }

        if (is_array($intent) && ($intent['source'] ?? '') === 'professional_plan' && ! empty($intent['purchase_id'])) {
            ProfessionalPlanPurchase::whereKey($intent['purchase_id'])
                ->where('payment_status', '!=', 'success')
                ->update(['payment_status' => 'failed']);
        }
    }

    private function claimDurableEvent(string $eventKey, string $type, string $merchantOrderId, string $paymentId, string $payload): bool
    {
        if (! Schema::hasTable('cashfree_webhook_events')) {
            return $this->gateway->claimEventOnce($eventKey);
        }

        $existing = CashfreeWebhookEvent::query()->where('event_key', $eventKey)->first();
        if ($existing && $existing->status === 'processed') {
            return false;
        }
        if ($existing) {
            $existing->update(['status' => 'received']);

            return true;
        }

        try {
            CashfreeWebhookEvent::query()->create([
                'event_key' => $eventKey,
                'event_type' => substr($type, 0, 64),
                'merchant_order_id' => $merchantOrderId !== '' ? $merchantOrderId : null,
                'gateway_payment_id' => $paymentId !== '' ? $paymentId : null,
                'status' => 'received',
                'payload_sha256' => hash('sha256', $payload),
            ]);
        } catch (\Throwable) {
            $race = CashfreeWebhookEvent::query()->where('event_key', $eventKey)->first();

            return ! ($race && $race->status === 'processed');
        }

        return true;
    }

    private function markEventProcessed(string $eventKey): void
    {
        if (! Schema::hasTable('cashfree_webhook_events')) {
            return;
        }

        CashfreeWebhookEvent::query()->where('event_key', $eventKey)->update([
            'status' => 'processed',
            'processed_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function markEventFailed(string $eventKey): void
    {
        if (! Schema::hasTable('cashfree_webhook_events')) {
            return;
        }

        CashfreeWebhookEvent::query()->where('event_key', $eventKey)->update([
            'status' => 'failed',
            'updated_at' => now(),
        ]);
    }
}
