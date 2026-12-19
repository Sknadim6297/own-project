<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalAvailabilityManager;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalRateManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalRatesController extends Controller
{
    public function index(Request $request, ProfessionalRateManager $rates): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$rates->listPayload($this->professional($request)),
        ]);
    }

    public function sessionTypes(Request $request, ProfessionalRateManager $rates): JsonResponse
    {
        $validated = $request->validate([
            'professional_service_id' => 'required|integer',
        ]);

        try {
            return response()->json([
                'status' => 'success',
                'rates' => $rates->usedCombinations($this->professional($request), (int) $validated['professional_service_id']),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function show(Request $request, int $rate, ProfessionalRateManager $rates): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'rate' => $rates->present($rates->findOwned($this->professional($request), $rate)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function store(Request $request, ProfessionalRateManager $rates): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $created = $rates->store($request, $professional);

            return response()->json([
                'status' => 'success',
                'message' => 'Rates added successfully.',
                'rates' => collect($created)->map(fn ($rate) => $rates->present($rate->load(['professionalService.service', 'subService'])))->values()->all(),
                ...$rates->mutationMeta($professional),
            ], 201);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function update(Request $request, int $rate, ProfessionalRateManager $rates): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $updated = $rates->update($request, $professional, $rate);

            return response()->json([
                'status' => 'success',
                'message' => 'Rate updated successfully.',
                'rate' => $rates->present($updated),
                ...$rates->mutationMeta($professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function destroy(Request $request, int $rate, ProfessionalRateManager $rates): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $rates->destroy($professional, $rate);

            return response()->json([
                'status' => 'success',
                'message' => 'Rate has been deleted successfully.',
                ...$rates->mutationMeta($professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function availabilityIndex(Request $request, ProfessionalAvailabilityManager $availability): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$availability->listPayload(
                $this->professional($request),
                $request->filled('search_month') ? (string) $request->input('search_month') : null,
            ),
        ]);
    }

    public function availabilityShow(Request $request, int $availabilityId, ProfessionalAvailabilityManager $availability): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'availability' => $availability->present($availability->findOwned($this->professional($request), $availabilityId)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function availabilityStore(Request $request, ProfessionalAvailabilityManager $availability): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $result = $availability->store($request, $professional);

            return response()->json([
                'status' => 'success',
                'message' => $result['message'] !== '' ? $result['message'] : 'Availability saved.',
                'successful_months' => $result['successful_months'],
                'skipped_months' => $result['skipped_months'],
                ...$availability->mutationMeta($professional),
            ], 201);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function availabilityUpdate(Request $request, int $availabilityId, ProfessionalAvailabilityManager $availability): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $result = $availability->update($request, $professional, $availabilityId);

            return response()->json([
                'status' => 'success',
                'message' => $result['message'] !== '' ? $result['message'] : 'Availability saved.',
                'successful_months' => $result['successful_months'],
                'skipped_months' => $result['skipped_months'],
                ...$availability->mutationMeta($professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function availabilityDestroy(Request $request, int $availabilityId, ProfessionalAvailabilityManager $availability): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $availability->destroy($professional, $availabilityId);

            return response()->json([
                'status' => 'success',
                'message' => 'Availability deleted successfully',
                ...$availability->mutationMeta($professional),
            ]);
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
