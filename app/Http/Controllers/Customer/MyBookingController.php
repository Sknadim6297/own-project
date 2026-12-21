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

        return view('customer.bookings.index', compact('bookings', 'hasSavedConsultation'));
    }
}
