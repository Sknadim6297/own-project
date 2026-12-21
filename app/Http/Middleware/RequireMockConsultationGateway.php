<?php

namespace App\Http\Middleware;

use App\Services\Payments\MockConsultationGateway;
use Closure;
use Illuminate\Http\Request;

final class RequireMockConsultationGateway
{
    public function handle(Request $request, Closure $next)
    {
        app(MockConsultationGateway::class)->requireAvailable();

        return $next($request);
    }
}
