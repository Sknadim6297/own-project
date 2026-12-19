<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Professional\AdditionalServiceController;
use App\Models\Professional;
use App\Services\Professional\ProfessionalAdditionalServiceManager;
use App\Services\Professional\ProfessionalModuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalAdditionalServicesController extends Controller
{
    public function index(Request $request, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$services->listPayload($request, $this->professional($request)),
        ]);
    }

    public function createOptions(Request $request, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                ...$services->createOptions($request, $this->professional($request)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function quote(Request $request, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        $validated = $request->validate([
            'base_price' => 'required|numeric|min:0',
        ]);

        return response()->json([
            'status' => 'success',
            'quote' => $services->quote((float) $validated['base_price']),
        ]);
    }

    public function bookings(Request $request, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'bookings' => $services->eligibleBookings($this->professional($request), trim((string) $request->input('search', ''))),
        ]);
    }

    public function store(Request $request, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        $professional = $this->professional($request);
        $duplicate = $services->recentDuplicate(
            $professional,
            (int) $request->input('booking_id'),
            trim((string) $request->input('service_name', '')),
            (float) $request->input('base_price', 0),
        );
        if ($duplicate) {
            return response()->json([
                'status' => 'success',
                'duplicate' => true,
                'message' => 'Additional service created successfully and notifications sent to all parties.',
                'service' => $services->presentDetails($services->findOwned($professional, (int) $duplicate->id)),
            ]);
        }

        $response = $this->website($request, $professional)->store($request);

        return $this->fromWebsite($response, $services, $professional, $this->createdId($professional, $request));
    }

    public function show(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'service' => $services->presentDetails($services->findOwned($this->professional($request), $service)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function respondNegotiation(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $services->findOwned($professional, $service);
            $request->merge(['min_price' => $services->minimumProfessionalPrice($row)]);
            $response = $this->website($request, $professional)->respondToNegotiation($request, $service);

            return $this->fromWebsite($response, $services, $professional, $service);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function updatePrice(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $services->findOwned($professional, $service);
            $request->merge(['min_price' => $services->minimumProfessionalPrice($row)]);
            $response = $this->website($request, $professional)->updatePrice($request, $service);

            return $this->fromWebsite($response, $services, $professional, $service);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function setDeliveryDate(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return $this->mutate($request, $service, $services, fn ($controller) => $controller->setDeliveryDate($request, $service));
    }

    public function updateDeliveryDate(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return $this->mutate($request, $service, $services, fn ($controller) => $controller->updateDeliveryDate($request, $service));
    }

    public function startConsultation(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return $this->mutate($request, $service, $services, fn ($controller) => $controller->startConsultation($request, $service));
    }

    public function markCompleted(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return $this->mutate($request, $service, $services, fn ($controller) => $controller->markConsultationCompleted($request, $service));
    }

    public function completeConsultation(Request $request, int $service, ProfessionalAdditionalServiceManager $services): JsonResponse
    {
        return $this->mutate($request, $service, $services, fn ($controller) => $controller->completeConsultation($service));
    }

    public function invoicePdf(Request $request, int $service, ProfessionalAdditionalServiceManager $services): Response|JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $services->findOwned($professional, $service);
            if ($row->consulting_status !== 'done' || $row->payment_status !== 'paid') {
                throw new ProfessionalModuleException('Service not found or not eligible for invoice generation.', 404);
            }

            return $this->website($request, $professional)->generatePdfInvoice($service);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    private function mutate(Request $request, int $service, ProfessionalAdditionalServiceManager $services, callable $callback): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $services->findOwned($professional, $service);
            $response = $callback($this->website($request, $professional));

            return $this->fromWebsite($response, $services, $professional, $service);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    private function website(Request $request, Professional $professional): AdditionalServiceController
    {
        Auth::guard('professional')->setUser($professional);
        $request->headers->set('Accept', 'application/json');

        return app(AdditionalServiceController::class);
    }

    private function fromWebsite($response, ProfessionalAdditionalServiceManager $services, Professional $professional, ?int $serviceId): JsonResponse
    {
        $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 200;
        $payload = method_exists($response, 'getData') ? $response->getData(true) : [];
        $ok = ($payload['success'] ?? false) === true;
        $service = null;
        if ($ok && $serviceId) {
            try {
                $service = $services->presentDetails($services->findOwned($professional, $serviceId));
            } catch (ProfessionalModuleException) {
                $service = null;
            }
        }

        return response()->json([
            'status' => $ok ? 'success' : 'error',
            'message' => $payload['message'] ?? ($ok ? 'Updated.' : 'Unable to update this service.'),
            'service' => $service,
        ], $ok ? 200 : ($status >= 400 ? $status : 422));
    }

    private function createdId(Professional $professional, Request $request): ?int
    {
        $row = \App\Models\AdditionalService::query()
            ->where('professional_id', $professional->id)
            ->where('booking_id', (int) $request->input('booking_id'))
            ->where('service_name', trim((string) $request->input('service_name', '')))
            ->latest('id')
            ->first();

        return $row?->id;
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
