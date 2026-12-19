<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\ProfessionalOtherInformation;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalOtherInformationManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RequestedServiceController extends Controller
{
    public function __construct(
        private readonly ProfessionalOtherInformationManager $information,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $requestedServices = ProfessionalOtherInformation::where('professional_id', Auth::guard('professional')->id())->get();

        $serviceCount = ProfessionalOtherInformation::where('professional_id', Auth::guard('professional')->id())->count();

        return view('professional.requested_services.index', compact('requestedServices', 'serviceCount'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('professional.requested_services.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $this->information->store($request, Auth::guard('professional')->user());

            return response()->json([
                'status' => 'success',
                'message' => 'Other Information added successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    public function show(string $id) {}

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $info = ProfessionalOtherInformation::where('professional_id', Auth::guard('professional')->id())
            ->findOrFail($id);
        $presented = $this->information->present($info);
        $services = $presented['requested_service'];
        $prices = $presented['price'];
        $colleges = $presented['college_name'];
        $degrees = $presented['degree'];

        return view('professional.requested_services.edit', compact(
            'info',
            'services',
            'prices',
            'colleges',
            'degrees'
        ));
    }

    public function update(Request $request, $id)
    {
        try {
            $this->information->update($request, Auth::guard('professional')->user(), (int) $id);

            return response()->json([
                'status' => 'success',
                'message' => 'Other Information updated successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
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
            $this->information->destroy(Auth::guard('professional')->user(), (int) $id);

            return response()->json([
                'status' => 'success',
                'message' => 'Other Information deleted successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }
}
