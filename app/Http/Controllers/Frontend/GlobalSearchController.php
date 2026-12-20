<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\GlobalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GlobalSearchController extends Controller
{
    public function catalog(Request $request, GlobalSearchService $search): JsonResponse
    {
        $payload = $search->catalog();
        $etag = '"'.$payload['version'].'"';

        if (trim((string) $request->headers->get('If-None-Match')) === $etag) {
            return response()->json(null, 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
        }

        return response()->json($payload)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }

    public function suggest(Request $request, GlobalSearchService $search): JsonResponse
    {
        $query = $search->normalize($request->input('q', $request->input('query', '')));

        if ($query === '') {
            return response()->json([
                'query' => '',
                'groups' => [],
                'popular' => $search->popular(),
                'total' => 0,
            ])->header('Cache-Control', 'public, max-age=30');
        }

        return response()->json($search->suggest($query))
            ->header('Cache-Control', 'public, max-age=30');
    }

    public function index(Request $request, GlobalSearchService $search): View
    {
        $query = $search->normalize($request->input('q', $request->input('query', '')));
        $type = (string) $request->input('type', 'all');
        $page = max(1, (int) $request->input('page', 1));
        $results = $search->results($query, $type, $page);

        return view('frontend.sections.search', [
            'results' => $results,
            'popular' => $search->popular(),
        ]);
    }
}
