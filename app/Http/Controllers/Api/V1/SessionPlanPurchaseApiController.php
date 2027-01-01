<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Booking\SessionPlanPurchaseService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SessionPlanPurchaseApiController extends Controller
{
    public function __construct(private readonly SessionPlanPurchaseService $purchases)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        return response()->json([
            'status' => 'success',
            'purchases' => $this->purchases->listForCustomer((int) $user->id),
        ]);
    }

    public function schedule(Request $request, int $purchase): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time_slot' => ['required', 'string', 'max:40'],
        ]);

        try {
            $booking = $this->purchases->scheduleRemaining($user, $purchase, $data['date'], $data['time_slot']);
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
            'booking' => [
                'id' => $booking->id,
                'professional_id' => $booking->professional_id,
                'date' => $booking->booking_date,
                'payment_status' => $booking->payment_status,
                'amount' => (float) $booking->amount,
                'prepaid' => true,
            ],
            'purchase' => $this->purchases->presentById($booking->session_plan_purchase_id),
        ]);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Please sign in with a customer account to book.',
            ], 403));
        }

        return $user;
    }
}
