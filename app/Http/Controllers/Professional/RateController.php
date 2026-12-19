<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\Rate;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalRateManager;
use App\Support\Experts\ExpertConsultationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RateController extends Controller
{
    public function __construct(
        private readonly ProfessionalRateManager $rates,
    ) {
    }

    public function index()
    {
        $professionalId = Auth::guard('professional')->id();

        $rates = Rate::where('professional_id', $professionalId)
            ->where(function ($query) use ($professionalId) {
                $query->whereNull('professional_service_id')
                    ->orWhereHas('professionalService', fn ($inner) => $inner->where('professional_id', $professionalId));
            })
            ->with(['professionalService.service', 'subService'])
            ->get();

        $professional = Professional::with('professionalServices.service')->find($professionalId);
        $professionalServices = $professional
            ? app(ExpertConsultationAccess::class)->uniqueConsultationLinks($professional)->load('service')->keyBy('service_id')
            : collect();

        $rateCount = Rate::where('professional_id', $professionalId)->count();

        return view('professional.rate.index', compact('rates', 'rateCount', 'professionalServices'));
    }

    public function create()
    {
        $professionalId = Auth::guard('professional')->id();
        $professional = Professional::with(['professionalServices.service', 'professionalServices.subServices'])->find($professionalId);
        $professionalServices = $professional
            ? app(ExpertConsultationAccess::class)->uniqueConsultationLinks($professional)
            : collect();
        $professionalServices->load(['service', 'subServices']);

        return view('professional.rate.create', compact('professionalServices'));
    }

    public function store(Request $request)
    {
        try {
            $this->rates->store($request, $this->professional());

            return response()->json([
                'status' => 'success',
                'message' => 'Rates added successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    public function getSessionTypes(Request $request)
    {
        $validated = $request->validate([
            'professional_service_id' => 'required|integer',
        ]);

        try {
            return response()->json([
                'status' => 'success',
                'rates' => $this->rates->usedCombinations($this->professional(), (int) $validated['professional_service_id']),
            ]);
        } catch (ProfessionalModuleException $exception) {
            abort($exception->status, $exception->getMessage());
        }
    }

    public function show(string $id)
    {
        //
    }

    public function edit(string $id)
    {
        $professionalId = Auth::guard('professional')->id();
        $rates = Rate::with('professionalService.service', 'subService')
            ->where('professional_id', $professionalId)
            ->where(function ($query) use ($professionalId) {
                $query->whereNull('professional_service_id')
                    ->orWhereHas('professionalService', fn ($inner) => $inner->where('professional_id', $professionalId));
            })
            ->findOrFail($id);
        $professionalService = $rates->professionalService
            ?: app(ExpertConsultationAccess::class)->canonicalProfessionalService(
                Professional::with('professionalServices.service')->findOrFail($professionalId)
            );

        return view('professional.rate.edit', compact('rates', 'professionalService'));
    }

    public function update(Request $request, $id)
    {
        try {
            $this->rates->update($request, $this->professional(), (int) $id);

            return response()->json(['success' => true, 'message' => 'Rate updated successfully.']);
        } catch (ProfessionalModuleException $exception) {
            if ($exception->status === 404) {
                abort(404);
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    public function destroy(string $id)
    {
        try {
            $this->rates->destroy($this->professional(), (int) $id);

            return response()->json([
                'status' => 'success',
                'message' => 'Rate has been deleted successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            abort($exception->status === 404 ? 404 : $exception->status, $exception->getMessage());
        }
    }

    private function professional(): Professional
    {
        return Professional::findOrFail(Auth::guard('professional')->id());
    }
}
