<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MyBookingController extends Controller
{
    public function index()
    {
        $userId = Auth::guard('user')->id();

        if (!$userId) {
            abort(401);
        }

        $bookings = Booking::with(['professional', 'service', 'timedates'])
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10);

        $mockAvailable = app(\App\Services\Payments\MockConsultationGateway::class)->available();
        if ($mockAvailable) {
            \App\Support\SavedConsultationDraft::restoreInto((int) $userId);
        }
        $hasSavedConsultation = $mockAvailable
            && session('booking_data.draft_owner_id') === (int) $userId
            && session()->has('booking_data.mock_details');

        $paymentReviews = \App\Models\CashfreePaymentOrder::query()
            ->where('user_id', $userId)
            ->whereIn('status', ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'])
            ->latest('id')
            ->get()
            ->map(function ($order) {
                $state = \App\Services\Payments\CashfreePaymentStatus::present($order->status);

                return [
                    'order_id' => $order->merchant_order_id,
                    'label' => $state['label'],
                    'message' => $state['message'],
                    'amount' => $order->expected_amount_paise / 100,
                    'review_url' => route('user.booking.payment-review', $order->merchant_order_id),
                    'awaiting_customer' => $order->status === 'awaiting_customer',
                ];
            });

        return view('customer.bookings.index', compact('bookings', 'hasSavedConsultation', 'paymentReviews'));
    }
}
