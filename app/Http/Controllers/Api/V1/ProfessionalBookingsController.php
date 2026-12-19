<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalBookingManager;
use App\Services\Professional\ProfessionalModuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalBookingsController extends Controller
{
    public function index(Request $request, ProfessionalBookingManager $bookings): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$bookings->listPayload($request, $this->professional($request)),
        ]);
    }

    public function show(Request $request, int $booking, ProfessionalBookingManager $bookings): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'booking' => $bookings->presentDetails($bookings->findOwned($this->professional($request), $booking)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function questionnaire(Request $request, int $booking, ProfessionalBookingManager $bookings): JsonResponse
    {
        try {
            $payload = $bookings->questionnaire($this->professional($request), $booking);

            return response()->json([
                'status' => $payload['success'] ? 'success' : 'empty',
                ...$payload,
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function updateStatus(Request $request, ProfessionalBookingManager $bookings): JsonResponse
    {
        try {
            $result = $bookings->updateStatus($request, $this->professional($request));

            return response()->json([
                'status' => 'success',
                ...$result,
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function uploadDocument(Request $request, int $booking, ProfessionalBookingManager $bookings): JsonResponse
    {
        try {
            $result = $bookings->uploadDocument($request, $this->professional($request), $booking);

            return response()->json([
                'status' => 'success',
                ...$result,
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function downloadProfessionalDocument(Request $request, int $booking, ProfessionalBookingManager $bookings): BinaryFileResponse|Response|JsonResponse
    {
        try {
            return $bookings->downloadDocument($this->professional($request), $booking, 'professional');
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function downloadCustomerDocument(Request $request, int $booking, int $index, ProfessionalBookingManager $bookings): BinaryFileResponse|Response|JsonResponse
    {
        try {
            return $bookings->downloadDocument($this->professional($request), $booking, 'customer', $index);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();
        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }
        $professional->loadMissing('profile');

        return $professional;
    }

    private function error(ProfessionalModuleException $exception): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $exception->getMessage(),
        ], $exception->status);
    }
}
