<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalOwnedServiceManager;
use App\Support\Experts\ExpertConsultationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ServiceController extends Controller
{
    public function __construct(
        private readonly ProfessionalOwnedServiceManager $services,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $professional = Auth::guard('professional')->user();
        $professional?->load(['professionalServices.service', 'professionalServices.subServices']);
        $services = $professional
            ? app(ExpertConsultationAccess::class)->uniqueConsultationLinks($professional)
            : collect();
        $services->load(['service', 'subServices']);

        return view('professional.service.index', compact('services'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $professional = Auth::guard('professional')->user();
        $context = $this->services->createContext($professional);

        if (ProfessionalService::where('professional_id', $professional->id)->exists()) {
            return redirect()->route('professional.service.index')
                ->with('error', 'You can only add one service. Please edit your existing service instead.');
        }

        if ($context['error']) {
            return redirect()->route('professional.service.index')->with('error', $context['error']);
        }

        $services = $context['services'];
        $specialization = $context['specialization'];
        $matchingServiceId = $context['matchingServiceId'];
        $mappedHub = $context['mappedHub'];
        $catalogueMappingLocked = $context['catalogueMappingLocked'];
        $requiresCatalogueMapping = $context['requiresCatalogueMapping'];

        return view('professional.service.create', compact(
            'services',
            'specialization',
            'matchingServiceId',
            'mappedHub',
            'catalogueMappingLocked',
            'requiresCatalogueMapping',
        ));
    }

    /**
     * Get sub-services for a given service category
     */
    public function getSubServices(Request $request)
    {
        $professional = Auth::guard('professional')->user();
        $expertCategoryId = (int) $request->query('expert_category_id', 0);
        $serviceId = (int) $request->query('service_id', 0);

        if ($expertCategoryId <= 0 && $serviceId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Category or service id is required',
            ], 400);
        }

        try {
            if ($expertCategoryId > 0) {
                $subServices = $this->services->subcategoriesForExpertCategory($professional, $expertCategoryId);
            } else {
                $subServices = $this->services->subServicesFor($professional, $serviceId);
            }

            return response()->json([
                'success' => true,
                'subServices' => $subServices,
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $this->services->store($request, Auth::guard('professional')->user());

            return response()->json([
                'success' => true,
                'message' => 'Service has been added successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    public function show(string $id) {}

    public function edit(string $id)
    {
        $service = ProfessionalService::with(['service', 'subServices'])->where('id', $id)
            ->where('professional_id', Auth::guard('professional')->id())
            ->firstOrFail();

        $professional = Auth::guard('professional')->user();
        $context = $this->services->createContext($professional);
        $services = $context['services'];
        $current = $service->service;
        if ($current && ! $services->contains(fn (Service $item) => (int) $item->id === (int) $current->id)) {
            $services = $services->prepend($current)->values();
        }

        $specialization = $context['specialization'];
        $matchingServiceId = $service->service_id ? null : $context['matchingServiceId'];
        $mappedHub = $context['mappedHub'];
        $catalogueMappingLocked = $context['catalogueMappingLocked'];
        $requiresCatalogueMapping = $context['requiresCatalogueMapping'];

        return view('professional.service.edit', compact(
            'service',
            'services',
            'specialization',
            'matchingServiceId',
            'mappedHub',
            'catalogueMappingLocked',
            'requiresCatalogueMapping',
        ));
    }

    public function update(Request $request, string $id)
    {
        try {
            $this->services->update($request, Auth::guard('professional')->user(), (int) $id);

            return response()->json([
                'success' => true,
                'message' => 'Service has been updated successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            $this->services->destroy(Auth::guard('professional')->user(), (int) $id);

            return response()->json([
                'success' => true,
                'message' => 'Service has been deleted successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }
}
