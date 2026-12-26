<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\CashfreePaymentOrder;
use App\Services\Payments\CashfreePaymentStatus;
use App\Services\Payments\CashfreeRecoveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class PaymentRecoveryController extends Controller
{
    public function show(string $order): View
    {
        $payment = $this->owned($order);
        $state = CashfreePaymentStatus::present($payment->status);
        $history = app(CashfreeRecoveryService::class)->history($payment->merchant_order_id);

        return view('customer.booking.payment-review', compact('payment', 'state', 'history'));
    }

    public function approveSlot(Request $request, string $order): RedirectResponse
    {
        $payment = $this->owned($order);
        try {
            $result = app(CashfreeRecoveryService::class)->approveProposedSlot($payment, (int) Auth::guard('user')->id());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if (($result['status'] ?? '') === 'finalized') {
            return redirect()->route('user.my-bookings')->with('success', 'Payment Successful. Your booking is confirmed.');
        }

        return back()->with('error', $result['message'] ?? 'Payment Received, Booking Under Review. Please do not pay again.');
    }

    public function declineSlot(Request $request, string $order): RedirectResponse
    {
        $payment = $this->owned($order);
        try {
            app(CashfreeRecoveryService::class)->declineProposedSlot($payment, (int) Auth::guard('user')->id());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Alternative slot declined. Your payment remains under review. Please do not pay again.');
    }

    private function owned(string $order): CashfreePaymentOrder
    {
        return CashfreePaymentOrder::query()
            ->where('merchant_order_id', $order)
            ->where('user_id', Auth::guard('user')->id())
            ->firstOrFail();
    }
}
