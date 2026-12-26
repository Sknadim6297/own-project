<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CashfreePaymentOrder;
use App\Models\CashfreeWebhookEvent;
use App\Services\Payments\CashfreePaymentStatus;
use App\Services\Payments\CashfreeRecoveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class PaymentRecoveryController extends Controller
{
    public function __construct(private readonly CashfreeRecoveryService $recovery)
    {
        $this->middleware(function ($request, $next) {
            abort_unless(CashfreeRecoveryService::adminCanAccess(auth('admin')->user()), 403, 'You do not have permission to access payment recovery.');

            return $next($request);
        });
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $query = $this->recovery->unresolvedQuery();
        if (in_array($status, ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'], true)) {
            $query->where('status', $status);
        }

        $orders = $query->paginate(20)->withQueryString();
        $counts = [
            'all' => $this->recovery->unresolvedQuery()->count(),
            'recovery_required' => $this->recovery->unresolvedQuery()->where('status', 'recovery_required')->count(),
            'awaiting_customer' => $this->recovery->unresolvedQuery()->where('status', 'awaiting_customer')->count(),
            'refund_review' => $this->recovery->unresolvedQuery()->where('status', 'refund_review')->count(),
        ];

        return view('admin.payment-recovery.index', compact('orders', 'counts', 'status'));
    }

    public function show(string $order): View
    {
        $payment = CashfreePaymentOrder::query()->where('merchant_order_id', $order)->firstOrFail();
        $history = $this->recovery->history($payment->merchant_order_id);
        $webhooks = CashfreeWebhookEvent::query()
            ->where('merchant_order_id', $payment->merchant_order_id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();
        $booking = Booking::query()->where('gateway_merchant_order_id', $payment->merchant_order_id)->first();
        $state = CashfreePaymentStatus::present($payment->status, $booking?->payment_status);

        return view('admin.payment-recovery.show', compact('payment', 'history', 'webhooks', 'booking', 'state'));
    }

    public function retry(string $order): RedirectResponse
    {
        $payment = CashfreePaymentOrder::query()->where('merchant_order_id', $order)->firstOrFail();
        try {
            $result = $this->recovery->retryFinalization($payment, 'admin', (int) auth('admin')->id());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if (($result['status'] ?? '') === 'finalized') {
            return back()->with('success', 'Payment finalized without creating a duplicate record.');
        }

        return back()->with('error', $result['message'] ?? 'Finalization still needs review.');
    }

    public function proposeSlot(Request $request, string $order): RedirectResponse
    {
        $data = $request->validate([
            'date' => 'required|date',
            'time_slot' => 'required|string|max:64',
        ]);
        $payment = CashfreePaymentOrder::query()->where('merchant_order_id', $order)->firstOrFail();
        try {
            $this->recovery->proposeAlternativeSlot($payment, $data['date'], $data['time_slot'], (int) auth('admin')->id());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Alternative slot proposed. The booking will finalize only after the customer approves it.');
    }

    public function refundReview(Request $request, string $order): RedirectResponse
    {
        $payment = CashfreePaymentOrder::query()->where('merchant_order_id', $order)->firstOrFail();
        try {
            $this->recovery->markRefundReview($payment, (int) auth('admin')->id(), $request->input('note'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Payment marked for refund review. No refund was executed.');
    }
}
