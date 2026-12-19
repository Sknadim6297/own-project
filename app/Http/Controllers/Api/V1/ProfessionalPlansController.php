<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalPlanManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalPlansController extends Controller
{
    public function index(Request $request, ProfessionalPlanManager $plans): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$plans->cataloguePayload($this->professional($request)),
        ]);
    }

    public function current(Request $request, ProfessionalPlanManager $plans): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$plans->currentPayload($this->professional($request)),
        ]);
    }

    public function show(Request $request, int $plan, ProfessionalPlanManager $plans): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                ...$plans->presentPlanDetails($this->professional($request), $plan),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function createOrder(Request $request, int $plan, ProfessionalPlanManager $plans): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                ...$plans->createRazorpayOrder($this->professional($request), $plan),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        } catch (\Throwable $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payment initialization failed. Please try again.',
            ], 500);
        }
    }

    public function manual(Request $request, int $plan, ProfessionalPlanManager $plans): JsonResponse
    {
        $request->validate([
            'payment_screenshot' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
        ]);

        try {
            return response()->json([
                'status' => 'success',
                ...$plans->createManualPurchase(
                    $this->professional($request),
                    $plan,
                    $request->file('payment_screenshot'),
                ),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function verify(Request $request, ProfessionalPlanManager $plans): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_payment_id' => 'required|string',
            'razorpay_order_id' => 'required|string',
            'razorpay_signature' => 'required|string',
            'purchase_id' => 'required|integer',
        ]);

        try {
            return response()->json([
                'status' => 'success',
                ...$plans->verifyPayment($this->professional($request), $validated),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        } catch (\Throwable $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred during payment processing. Please contact support.',
            ], 500);
        }
    }

    public function purchase(Request $request, int $purchase, ProfessionalPlanManager $plans): JsonResponse
    {
        try {
            $row = $plans->findOwnedPurchase($this->professional($request), $purchase);

            return response()->json([
                'status' => 'success',
                'purchase' => $plans->presentPurchase($row),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function fail(Request $request, int $purchase, ProfessionalPlanManager $plans): JsonResponse
    {
        try {
            $row = $plans->markFailed($this->professional($request), $purchase);

            return response()->json([
                'status' => 'success',
                'purchase' => $plans->presentPurchase($row),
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
