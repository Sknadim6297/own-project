<?php

namespace App\Http\Middleware;

use App\Models\Professional;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfessionalAcceptedApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $professional = $request->user();

        if (! $professional instanceof Professional) {
            return response()->json([
                'status' => 'error',
                'message' => 'This endpoint requires a professional account token.',
            ], 403);
        }

        if ($professional->status === 'accepted' && $professional->active) {
            return $next($request);
        }

        if (! $professional->active) {
            return response()->json([
                'status' => 'deactivated',
                'message' => 'Your account has been deactivated. Please contact support for assistance.',
            ], 403);
        }

        if ($professional->status === 'rejected') {
            return response()->json([
                'status' => 'rejected',
                'message' => 'Your profile has been rejected. Please review and resubmit your details.',
            ], 403);
        }

        if ($professional->status === 'incomplete') {
            return response()->json([
                'status' => 'incomplete',
                'message' => 'Please complete your professional registration before accessing the dashboard.',
            ], 403);
        }

        if ($professional->status === 'pending') {
            return response()->json([
                'status' => 'pending',
                'message' => 'Your profile is pending approval.',
            ], 403);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Your account is not active.',
        ], 403);
    }
}