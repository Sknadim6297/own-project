<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CashfreePaymentOrder;
use App\Models\User;
use App\Services\Payments\CashfreePaymentStatus;
use App\Services\Payments\CashfreeRecoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class CustomerPaymentRecoveryController extends Controller
{
    public function show(Request $request, string $order): JsonResponse
    {
        $user = $this->customer($request);
        $payment = $this->owned($order, $user);
        $state = CashfreePaymentStatus::present($payment->status);
        $history = app(CashfreeRecoveryService::class)->history($payment->merchant_order_id);

        return response()->json([
            'status' => 'success',
            'recovery' => $this->payload($payment, $state, $history),
        ]);
    }

    public function approveSlot(Request $request, string $order): JsonResponse
    {
        $user = $this->customer($request);
        $payment = $this->owned($order, $user);

        try {
            $result = app(CashfreeRecoveryService::class)->approveProposedSlot($payment, (int) $user->id);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        $payment->refresh();
        $state = CashfreePaymentStatus::present($payment->status);

        return response()->json([
            'status' => 'success',
            'message' => ($result['status'] ?? '') === 'finalized'
                ? 'Payment successful. Your booking is confirmed.'
                : ($result['message'] ?? 'Payment received. Your booking is under review. Please do not pay again.'),
            'result' => $result,
            'recovery' => $this->payload($payment, $state, app(CashfreeRecoveryService::class)->history($payment->merchant_order_id)),
        ]);
    }

    public function declineSlot(Request $request, string $order): JsonResponse
    {
        $user = $this->customer($request);
        $payment = $this->owned($order, $user);

        try {
            app(CashfreeRecoveryService::class)->declineProposedSlot($payment, (int) $user->id);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        $payment->refresh();
        $state = CashfreePaymentStatus::present($payment->status);

        return response()->json([
            'status' => 'success',
            'message' => 'Alternative slot declined. Your payment remains under review. Please do not pay again.',
            'recovery' => $this->payload($payment, $state, app(CashfreeRecoveryService::class)->history($payment->merchant_order_id)),
        ]);
    }

  /**
     * @param  iterable<int, \App\Models\CashfreeRecoveryEvent>  $history
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function payload(CashfreePaymentOrder $payment, array $state, iterable $history): array
    {
        $proposed = is_array($payment->proposed_slot) ? $payment->proposed_slot : null;

        return [
            'order_id' => $payment->merchant_order_id,
            'payment_label' => $state['label'],
            'payment_state' => $state['code'],
            'can_pay' => (bool) ($state['can_pay'] ?? false),
            'message' => $state['message'],
            'amount' => round($payment->expected_amount_paise / 100, 2),
            'currency' => $payment->currency ?: 'INR',
            'order_status' => $payment->status,
            'awaiting_customer' => $payment->status === 'awaiting_customer',
            'recovery_reason' => $payment->recovery_reason,
            'recovery_detail' => $payment->recovery_detail,
            'proposed_slot' => $proposed,
            'can_approve_slot' => $payment->status === 'awaiting_customer' && $proposed !== null,
            'can_decline_slot' => $payment->status === 'awaiting_customer' && $proposed !== null,
            'history' => collect($history)->map(fn ($event) => [
                'id' => (int) $event->id,
                'action' => (string) $event->action,
                'detail' => $event->detail,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'created_at' => optional($event->created_at)?->timezone('Asia/Kolkata')?->toIso8601String(),
            ])->values(),
        ];
    }

    private function owned(string $order, User $user): CashfreePaymentOrder
    {
        return CashfreePaymentOrder::query()
            ->where('merchant_order_id', $order)
            ->where('user_id', $user->id)
            ->firstOrFail();
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}