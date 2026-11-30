<?php

namespace App\Http\Middleware;

use App\Models\Professional;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTokenableIsProfessional
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Professional) {
            return response()->json([
                'status' => 'error',
                'message' => 'This endpoint requires a professional account token.',
            ], 403);
        }

        return $next($request);
    }
}