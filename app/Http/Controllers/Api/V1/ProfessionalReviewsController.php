<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalReviewManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalReviewsController extends Controller
{
    public function index(Request $request, ProfessionalReviewManager $reviews): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$reviews->listPayload($request, $this->professional($request)),
        ]);
    }

    public function show(Request $request, int $review, ProfessionalReviewManager $reviews): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'review' => $reviews->present($reviews->findOwned($this->professional($request), $review)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->status);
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
}
