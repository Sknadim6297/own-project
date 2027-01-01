<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\Booking\SessionPlanPurchaseService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionPlanPurchaseController extends Controller
{
    public function __construct(private readonly SessionPlanPurchaseService $purchases)
    {
        $this->middleware('auth:user');
    }

    public function page(): View
    {
        return view('customer.sessions.index');
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'purchases' => $this->purchases->listForCustomer((int) Auth::guard('user')->id()),
        ]);
    }

    public function schedule(Request $request, int $purchase): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time_slot' => ['required', 'string', 'max:40'],
        ]);

        try {
            $booking = $this->purchases->scheduleRemaining(
                Auth::guard('user')->user(),
                $purchase,
                $data['date'],
                $data['time_slot']
            );
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => collect($e->errors())->flatten()->first() ?: 'This session could not be booked.',
            ], 422);
        }

        try {
            app(\App\Services\Meetings\MeetingSessionService::class)->provisionBooking($booking, false);
            if (! $booking->is_mock_payment) {
                app(\App\Services\Booking\BookingConfirmationMailer::class)->send($booking->fresh(['timedates', 'professional']));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Session booked from your prepaid plan. No additional payment is due.',
            'booking_id' => $booking->id,
            'purchase' => $this->purchases->presentById($booking->session_plan_purchase_id),
        ]);
    }
}
