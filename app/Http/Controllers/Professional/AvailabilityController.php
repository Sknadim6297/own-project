<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\Availability;
use App\Models\Professional;
use App\Services\Professional\ProfessionalAvailabilityManager;
use App\Services\Professional\ProfessionalModuleException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AvailabilityController extends Controller
{
    public function __construct(
        private readonly ProfessionalAvailabilityManager $availability,
    ) {
    }

    public function index(Request $request)
    {
        $query = Availability::with('slots')
            ->where('professional_id', Auth::guard('professional')->id());

        if ($request->filled('search_month')) {
            $searchMonth = strtolower($request->search_month);
            $query->where('month', $searchMonth);
        }

        $availability = $query->get();
        $availableMonths = Availability::where('professional_id', Auth::guard('professional')->id())
            ->pluck('month')
            ->unique()
            ->sort()
            ->values();

        return view('professional.availability.index', compact('availability', 'availableMonths'));
    }

    public function create()
    {
        return view('professional.availability.create');
    }

    public function store(Request $request)
    {
        try {
            $result = $this->availability->store($request, $this->professional());
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'redirect' => route('professional.availability.index'),
        ]);
    }

    public function show(Availability $availability)
    {
        if ($availability->professional_id != Auth::guard('professional')->id()) {
            abort(403);
        }

        return view('professional.availability.show', compact('availability'));
    }

    public function edit($id)
    {
        $availability = Availability::with('availabilitySlots')
            ->where('professional_id', Auth::guard('professional')->id())
            ->findOrFail($id);

        $weeklySlots = [];
        foreach ($availability->availabilitySlots as $slot) {
            $weeklySlots[] = [
                'weekday' => $slot->weekday,
                'start_time' => Carbon::parse($slot->start_time)->format('H:i'),
                'end_time' => Carbon::parse($slot->end_time)->format('H:i'),
            ];
        }

        return view('professional.availability.edit', compact('availability', 'weeklySlots'));
    }

    public function update(Request $request, $id)
    {
        try {
            $result = $this->availability->update($request, $this->professional(), (int) $id);
        } catch (ProfessionalModuleException $exception) {
            if ($exception->status === 404) {
                abort(404);
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->status);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'redirect' => route('professional.availability.index'),
        ]);
    }

    public function destroy($id)
    {
        try {
            $this->availability->destroy($this->professional(), (int) $id);

            return response()->json([
                'success' => true,
                'message' => 'Availability deleted successfully',
            ]);
        } catch (ProfessionalModuleException $exception) {
            if ($exception->status === 404) {
                abort(404);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete availability',
            ], 500);
        }
    }

    private function professional(): Professional
    {
        return Professional::findOrFail(Auth::guard('professional')->id());
    }
}
