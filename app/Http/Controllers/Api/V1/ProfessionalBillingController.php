<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Professional\BillingController;
use App\Models\Professional;
use App\Services\Professional\ProfessionalBillingManager;
use App\Services\Professional\ProfessionalModuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ProfessionalBillingController extends Controller
{
    public function earnings(Request $request, ProfessionalBillingManager $billing): JsonResponse
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        return response()->json([
            'status' => 'success',
            ...$billing->earningsPayload($request, $this->professional($request)),
        ]);
    }

    public function index(Request $request, ProfessionalBillingManager $billing): JsonResponse
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'plan_type' => 'nullable|string|max:40',
            'service' => 'nullable|string|max:255',
            'payment_status' => 'nullable|in:paid,unpaid',
        ]);

        return response()->json([
            'status' => 'success',
            ...$billing->listPayload($request, $this->professional($request)),
        ]);
    }

    public function show(Request $request, int $booking, ProfessionalBillingManager $billing): JsonResponse
    {
        try {
            $professional = $this->professional($request);
            $row = $billing->findOwnedBooking($professional, $booking);

            return response()->json([
                'status' => 'success',
                'invoice' => $billing->presentBookingDetails($row, $professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function invoicePdf(Request $request, int $booking, ProfessionalBillingManager $billing): Response|JsonResponse
    {
        return $this->pdf($request, $booking, $billing, 'professional');
    }

    public function customerInvoicePdf(Request $request, int $booking, ProfessionalBillingManager $billing): Response|JsonResponse
    {
        return $this->pdf($request, $booking, $billing, 'customer');
    }

    private function pdf(Request $request, int $bookingId, ProfessionalBillingManager $billing, string $kind): Response|JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $billing->findOwnedBooking($professional, $bookingId);
            Auth::guard('professional')->setUser($professional);
            $website = app(BillingController::class);
            $response = $kind === 'customer'
                ? $website->downloadCustomerInvoice($bookingId)
                : $website->downloadInvoice($bookingId);

            if (! $response instanceof Response || $response->getStatusCode() >= 300) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Could not generate this invoice.',
                ], 500);
            }

            $content = (string) $response->getContent();
            $trimmed = ltrim($content);
            if ($trimmed === '' || ! str_starts_with($trimmed, '%PDF')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The invoice file was empty or invalid.',
                ], 500);
            }

            return $response;
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        } catch (HttpExceptionInterface $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getStatusCode() === 403 ? 'Invoice not found.' : 'Invoice not found.',
            ], $exception->getStatusCode() === 403 ? 404 : $exception->getStatusCode());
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
