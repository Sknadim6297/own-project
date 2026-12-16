<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\EventBooking;
use App\Models\PaymentFailureLog;
use App\Models\ProfessionalPlanPurchase;
use App\Services\Payments\RazorpayPaymentGuard;
use App\Services\Payments\ConsultationCheckoutIntents;
use App\Models\ConsultationCheckoutIntent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Razorpay server-to-server reconciliation. Unsigned payloads are rejected.
 * Production webhook URL registration stays deferred until final activation approval.
 */
class RazorpayWebhookController extends Controller
{
    public function __construct(private readonly RazorpayPaymentGuard $guard)
    {
    }

    public function __invoke(Request $request): Response
    {
        $payload = $request->getContent();
        $signature = $request->header('X-Razorpay-Signature');

        if (! $this->guard->verifyWebhookSignature($payload, $signature)) {
            Log::warning('Razorpay webhook rejected: invalid or missing signature');

            return response('Invalid signature', 400);
        }

        $event = json_decode($payload, true);
        if (! is_array($event)) {
            return response('Invalid payload', 400);
        }

        $eventId = (string) ($event['event_id'] ?? $event['id'] ?? '');
        $eventName = (string) ($event['event'] ?? '');

        $paymentEntity = data_get($event, 'payload.payment.entity', []);
        $refundEntity = data_get($event, 'payload.refund.entity', []);
        $orderId = (string) ($paymentEntity['order_id'] ?? data_get($event, 'payload.order.entity.id', ''));
        $intentPublicId = (string) data_get($paymentEntity, 'notes.consultation_checkout_intent', '');
        $gatewayPaymentId = (string) ($paymentEntity['id'] ?? $refundEntity['payment_id'] ?? '');
        $consultationIntent = $orderId !== ''
            ? ConsultationCheckoutIntent::query()->where('razorpay_order_id', $orderId)->first()
            : ($gatewayPaymentId !== '' ? ConsultationCheckoutIntent::query()->where('razorpay_payment_id', $gatewayPaymentId)->first() : null);
        if (! $consultationIntent && $intentPublicId !== '') {
            $consultationIntent = ConsultationCheckoutIntent::query()->where('public_id', $intentPublicId)->first();
        }
        if ($consultationIntent) {
            app(ConsultationCheckoutIntents::class)->recordEvent($event, $payload, $consultationIntent);
        }

        if (! $this->guard->claimEventOnce($eventId !== '' ? $eventId : sha1($payload))) {
            return response('Duplicate event', 200);
        }

        $lockKey = 'razorpay-webhook:'.($eventId !== '' ? $eventId : sha1($payload));
        $lock = null;
        try {
            $lock = Cache::lock($lockKey, 30);
            if (! $lock->get()) {
                return response('Busy', 200);
            }
        } catch (\Throwable $e) {
            // Array/file cache drivers may not support atomic locks in local tests.
            $lock = null;
            if (! Cache::add($lockKey.':soft', 1, 30)) {
                return response('Busy', 200);
            }
        }

        try {
            match ($eventName) {
                'payment.captured', 'order.paid' => $this->handlePaymentSuccess($event),
                'payment.failed' => $this->handlePaymentFailed($event),
                'refund.created', 'refund.processed' => $this->handleRefund($event),
                default => Log::info('Razorpay webhook ignored event', ['event' => $eventName]),
            };
        } catch (\Throwable $e) {
            Log::error('Razorpay webhook processing failed', [
                'event' => $eventName,
                'error' => $e->getMessage(),
            ]);

            return response('Processing error', 500);
        } finally {
            if ($lock) {
                optional($lock)->release();
            }
        }

        return response('OK', 200);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handlePaymentSuccess(array $event): void
    {
        $payment = data_get($event, 'payload.payment.entity', []);
        $paymentId = (string) ($payment['id'] ?? '');
        $orderId = (string) ($payment['order_id'] ?? data_get($event, 'payload.order.entity.id', ''));
        $amount = (int) ($payment['amount'] ?? 0);
        $currency = strtoupper((string) ($payment['currency'] ?? 'INR'));

        if ($paymentId === '') {
            return;
        }

        $durableIntent = $orderId !== ''
            ? ConsultationCheckoutIntent::query()->where('razorpay_order_id', $orderId)->first()
            : null;
        if ($durableIntent && strtolower((string) ($payment['status'] ?? '')) === 'captured') {
            try {
                app(ConsultationCheckoutIntents::class)->markCaptured($orderId, $paymentId, $amount);
            } catch (\Throwable $e) {
                Log::error('Razorpay consultation webhook payment did not match its durable intent', [
                    'order_id' => $orderId,
                    'payment_id' => $paymentId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($this->paymentAlreadyRecorded($paymentId)) {
            return;
        }

        $intent = $orderId !== '' ? $this->guard->recallOrder($orderId) : null;
        if (! is_array($intent)) {
            Log::warning('Razorpay webhook: captured payment without local order intent — needs support review', [
                'payment_id' => $paymentId,
                'order_id' => $orderId,
                'amount' => $amount,
                'currency' => $currency,
            ]);

            return;
        }

        $expected = (int) ($intent['paise'] ?? 0);
        if ($expected > 0 && $amount > 0 && $expected !== $amount) {
            Log::error('Razorpay webhook: amount mismatch — not applying success', [
                'payment_id' => $paymentId,
                'order_id' => $orderId,
                'expected' => $expected,
                'actual' => $amount,
            ]);

            return;
        }

        $source = (string) ($intent['source'] ?? '');

        if ($source === 'additional_service' && ! empty($intent['additional_service_id'])) {
            $this->markAdditionalServicePaid((int) $intent['additional_service_id'], $paymentId, $intent);

            return;
        }

        if ($source === 'professional_plan' && ! empty($intent['purchase_id'])) {
            $this->markPlanPaid((int) $intent['purchase_id'], $paymentId);

            return;
        }

        // Consultation / event bookings still require the authenticated callback path that
        // owns slot conflict checks. Webhook only records reconciliation breadcrumbs.
        Log::info('Razorpay webhook: payment captured; awaiting verified checkout callback for booking confirmation', [
            'source' => $source,
            'payment_id' => $paymentId,
            'order_id' => $orderId,
            'user_id' => $intent['user_id'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handlePaymentFailed(array $event): void
    {
        $payment = data_get($event, 'payload.payment.entity', []);
        $paymentId = (string) ($payment['id'] ?? '');
        $orderId = (string) ($payment['order_id'] ?? '');
        $intent = $orderId !== '' ? $this->guard->recallOrder($orderId) : null;

        if ($orderId !== '') {
            app(ConsultationCheckoutIntents::class)->markFailed($orderId);
        }

        try {
            PaymentFailureLog::query()->create([
                'user_id' => $intent['user_id'] ?? null,
                'professional_id' => $intent['professional_id'] ?? null,
                'booking_type' => $intent['source'] ?? 'webhook',
                'razorpay_payment_id' => $paymentId ?: null,
                'razorpay_order_id' => $orderId ?: null,
                'error_code' => (string) ($payment['error_code'] ?? 'payment_failed'),
                'error_description' => (string) ($payment['error_description'] ?? 'Webhook payment.failed'),
                'error_reason' => (string) ($payment['error_reason'] ?? 'failed'),
                'amount' => (int) ($payment['amount'] ?? ($intent['paise'] ?? 0)),
                'currency' => strtoupper((string) ($payment['currency'] ?? 'INR')),
                'reference_id' => 'WH-FAIL-'.time().'-'.($intent['user_id'] ?? '0'),
                'user_details' => $intent ? [
                    'source' => $intent['source'] ?? null,
                    'order_id' => $orderId,
                ] : null,
                'notes' => 'Recorded from Razorpay webhook payment.failed',
            ]);
        } catch (\Throwable $e) {
            Log::error('Razorpay webhook: could not store payment failure', ['error' => $e->getMessage()]);
        }

        if (is_array($intent) && ($intent['source'] ?? '') === 'additional_service' && ! empty($intent['additional_service_id'])) {
            AdditionalService::whereKey($intent['additional_service_id'])
                ->where('payment_status', '!=', 'paid')
                ->update([
                    'payment_status' => 'failed',
                    'payment_failure_reason' => (string) ($payment['error_description'] ?? 'Payment failed'),
                ]);
        }

        if (is_array($intent) && ($intent['source'] ?? '') === 'professional_plan' && ! empty($intent['purchase_id'])) {
            ProfessionalPlanPurchase::whereKey($intent['purchase_id'])
                ->where('payment_status', '!=', 'success')
                ->update(['payment_status' => 'failed']);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handleRefund(array $event): void
    {
        $refund = data_get($event, 'payload.refund.entity', []);
        $paymentId = (string) ($refund['payment_id'] ?? '');
        if ($paymentId === '') {
            return;
        }

        Log::info('Razorpay webhook: refund event received (booking refund model remains pending)', [
            'payment_id' => $paymentId,
            'refund_id' => $refund['id'] ?? null,
            'amount' => $refund['amount'] ?? null,
            'status' => $refund['status'] ?? null,
        ]);
    }

    private function paymentAlreadyRecorded(string $paymentId): bool
    {
        if (Schema::hasTable('bookings') && Booking::where('payment_id', $paymentId)->exists()) {
            return true;
        }
        if (Schema::hasTable('event_bookings') && EventBooking::where('razorpay_payment_id', $paymentId)->exists()) {
            return true;
        }
        if (Schema::hasTable('additional_services') && AdditionalService::where('payment_id', $paymentId)->exists()) {
            return true;
        }
        if (Schema::hasTable('professional_plan_purchases') && ProfessionalPlanPurchase::where('payment_id', $paymentId)->exists()) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    private function markAdditionalServicePaid(int $serviceId, string $paymentId, array $intent): void
    {
        DB::transaction(function () use ($serviceId, $paymentId, $intent) {
            $service = AdditionalService::whereKey($serviceId)->lockForUpdate()->first();
            if (! $service) {
                return;
            }
            if ($service->payment_status === 'paid') {
                return;
            }
            if (! empty($intent['user_id']) && (int) $service->user_id !== (int) $intent['user_id']) {
                Log::error('Razorpay webhook: additional service ownership mismatch', [
                    'service_id' => $serviceId,
                    'payment_id' => $paymentId,
                ]);

                return;
            }
            $service->update([
                'payment_status' => 'paid',
                'payment_id' => $paymentId,
                'user_status' => 'paid',
            ]);
        });
    }

    private function markPlanPaid(int $purchaseId, string $paymentId): void
    {
        DB::transaction(function () use ($purchaseId, $paymentId) {
            $purchase = ProfessionalPlanPurchase::whereKey($purchaseId)->lockForUpdate()->first();
            if (! $purchase || $purchase->payment_status === 'success') {
                return;
            }
            $purchase->update([
                'payment_status' => 'success',
                'payment_id' => $paymentId,
            ]);
        });
    }
}
