<?php

namespace App\Http\Middleware;

use App\Support\Tools\ToolsCatalogReturn;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreserveToolsCatalogReturn
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof RedirectResponse) {
            return $response;
        }

        if (! $request->routeIs('tools.*')) {
            return $response;
        }

        $response->setTargetUrl(
            ToolsCatalogReturn::preserveOnRedirectTarget($response->getTargetUrl(), $request)
        );

        return $response;
    }
}