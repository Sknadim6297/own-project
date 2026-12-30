<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalBookingManager;
use App\Services\Professional\ProfessionalModuleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function __construct(
        private readonly ProfessionalBookingManager $bookings,
    ) {
    }

    public function index(Request $request)
    {
        $professional = $this->professional();
        $query = $this->bookings->filteredQuery($request, $professional);
        $hasAnyBookings = \App\Models\Booking::where('professional_id', $professional->id)->exists();
        $bookings = $query->orderBy('booking_date', 'desc')->paginate(15)->withQueryString();
        $planTypes = \App\Models\Booking::where('professional_id', $professional->id)
            ->select('plan_type')
            ->distinct()
            ->pluck('plan_type');

        return view('professional.booking.index', compact('bookings', 'planTypes', 'hasAnyBookings'));
    }

    public function create()
    {
    }

    public function store(Request $request)
    {
    }

    public function uploadDocuments(Request $request, $bookingId)
    {
        try {
            $result = $this->bookings->uploadDocument($request, $this->professional(), (int) $bookingId);

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'file_path' => $result['file_path'],
            ]);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status === 404 ? 404 : 200);
        } catch (\Exception $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Error uploading document: '.$exception->getMessage(),
            ]);
        }
    }

    public function show(string $id)
    {
        try {
            $booking = $this->bookings->findOwned($this->professional(), (int) $id);
        } catch (ProfessionalModuleException $exception) {
            abort(404);
        }

        return redirect()->route('professional.booking.index', ['search_name' => $booking->customer_name]);
    }

    public function edit(string $id)
    {
    }

    public function update(Request $request, string $id)
    {
    }

    public function destroy(string $id)
    {
    }

    public function details($id)
    {
        try {
            $booking = $this->bookings->findOwned($this->professional(), (int) $id);

            return response()->json([
                'dates' => $this->bookings->websiteDates($booking),
                'prepaid' => $this->bookings->prepaidLifecyclePayload($booking->loadMissing('timedates')),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json(['error' => 'Booking not found'], 404);
        }
    }

    public function cancelPrepaidSession(Request $request, int $booking)
    {
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        try {
            $owned = $this->bookings->findOwned($this->professional(), $booking);
            $result = app(\App\Services\Booking\PrepaidPlanSessionLifecycleActions::class)
                ->cancelByProfessionalOrAdmin($owned, $request->input('reason'), 'professional', (int) $this->professional()->id);

            return response()->json(['success' => true, 'message' => 'Session cancelled. Entitlement returned to the customer plan.', 'result' => $result]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        } catch (ProfessionalModuleException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], $exception->status);
        }
    }

    public function recordPrepaidNoShow(int $booking)
    {
        try {
            $owned = $this->bookings->findOwned($this->professional(), $booking);
            $result = app(\App\Services\Booking\PrepaidPlanSessionLifecycleActions::class)
                ->recordCustomerNoShow($owned, 'professional', (int) $this->professional()->id);

            return response()->json(['success' => true, 'message' => 'Customer no-show recorded. This session is used up.', 'result' => $result]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        } catch (ProfessionalModuleException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], $exception->status);
        }
    }

    public function updateStatus(Request $request)
    {
        try {
            $result = $this->bookings->updateStatus($request, $this->professional());

            return response()->json(['success' => true, 'message' => $result['message']]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status === 404 ? 404 : 200);
        }
    }

    public function getQuestionnaireAnswers($bookingId)
    {
        try {
            return response()->json($this->bookings->questionnaire($this->professional(), (int) $bookingId));
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Booking not found.',
            ], 404);
        } catch (\Exception $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving questionnaire answers: '.$exception->getMessage(),
            ]);
        }
    }

    private function professional(): Professional
    {
        return Professional::findOrFail(Auth::guard('professional')->id());
    }
}
