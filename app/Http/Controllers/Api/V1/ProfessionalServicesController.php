<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalOtherInformationManager;
use App\Services\Professional\ProfessionalOwnedServiceManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalServicesController extends Controller
{
    public function index(Request $request, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$services->listPayload($this->professional($request)),
        ]);
    }

    public function options(Request $request, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$services->optionsPayload($this->professional($request)),
        ]);
    }

    public function subServices(Request $request, int $serviceId, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'sub_services' => $services->subServicesFor($this->professional($request), $serviceId),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function show(Request $request, int $service, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        try {
            $owned = $services->findOwned($this->professional($request), $service);

            return response()->json([
                'status' => 'success',
                'service' => $services->present($owned),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function store(Request $request, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $created = $services->store($request, $professional);

            return response()->json([
                'status' => 'success',
                'message' => 'Service has been added successfully.',
                'service' => $services->present($created),
                ...$services->mutationMeta($professional),
            ], 201);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function update(Request $request, int $service, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $updated = $services->update($request, $professional, $service);

            return response()->json([
                'status' => 'success',
                'message' => 'Service has been updated successfully.',
                'service' => $services->present($updated),
                ...$services->mutationMeta($professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function destroy(Request $request, int $service, ProfessionalOwnedServiceManager $services): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $services->destroy($professional, $service);

            return response()->json([
                'status' => 'success',
                'message' => 'Service has been deleted successfully.',
                ...$services->mutationMeta($professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function otherIndex(Request $request, ProfessionalOtherInformationManager $information): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$information->listPayload($this->professional($request)),
        ]);
    }

    public function otherShow(Request $request, int $informationId, ProfessionalOtherInformationManager $information): JsonResponse
    {
        try {
            $owned = $information->findOwned($this->professional($request), $informationId);

            return response()->json([
                'status' => 'success',
                'record' => $information->present($owned),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function otherStore(Request $request, ProfessionalOtherInformationManager $information): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $created = $information->store($request, $professional);

            return response()->json([
                'status' => 'success',
                'message' => 'Other Information added successfully.',
                'record' => $information->present($created),
                ...$information->mutationMeta($professional),
            ], 201);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function otherUpdate(Request $request, int $informationId, ProfessionalOtherInformationManager $information): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $updated = $information->update($request, $professional, $informationId);

            return response()->json([
                'status' => 'success',
                'message' => 'Other Information updated successfully.',
                'record' => $information->present($updated),
                ...$information->mutationMeta($professional),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function otherDestroy(Request $request, int $informationId, ProfessionalOtherInformationManager $information): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $information->destroy($professional, $informationId);

            return response()->json([
                'status' => 'success',
                'message' => 'Other Information deleted successfully.',
                ...$information->mutationMeta($professional),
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
