<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\PrepaidPlanSettlementReview;
use App\Services\Booking\PrepaidPlanSessionLifecycleActions;
use App\Services\Professional\ProfessionalBookingManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PrepaidPlanLifecycleController extends Controller
{
    public function settlementReviews(): View
    {
        $reviews = PrepaidPlanSettlementReview::query()
            ->with(['purchase', 'booking'])
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.prepaid-settlement.index', compact('reviews'));
    }

    public function cancelPrepaidSession(Request $request, int $booking): JsonResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $row = Booking::with('timedates')->findOrFail($booking);
        $result = app(PrepaidPlanSessionLifecycleActions::class)->cancelByProfessionalOrAdmin(
            $row,
            $request->input('reason'),
            'admin',
            (int) auth('admin')->id()
        );

        return response()->json([
            'success' => true,
            'message' => 'Session cancelled. Entitlement returned unless the plan has expired.',
            'result' => $result,
        ]);
    }

    public function recordPrepaidNoShow(int $booking): JsonResponse
    {
        $row = Booking::with('timedates')->findOrFail($booking);
        $result = app(PrepaidPlanSessionLifecycleActions::class)->recordCustomerNoShow(
            $row,
            'admin',
            (int) auth('admin')->id()
        );

        return response()->json([
            'success' => true,
            'message' => 'Customer no-show recorded.',
            'result' => $result,
        ]);
    }

    public function bookingLifecycle(int $booking): JsonResponse
    {
        $row = Booking::with('timedates')->findOrFail($booking);

        return response()->json([
            'prepaid' => app(ProfessionalBookingManager::class)->prepaidLifecyclePayload($row),
        ]);
    }
}