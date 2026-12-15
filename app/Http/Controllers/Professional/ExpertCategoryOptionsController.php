<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\ExpertCategory;
use App\Models\Service;
use App\Models\SubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cascading options for professional registration / service setup.
 */
class ExpertCategoryOptionsController extends Controller
{
    public function services(Request $request): JsonResponse
    {
        $categoryId = (int) $request->query('category_id', 0);
        if ($categoryId <= 0) {
            return response()->json(['services' => []]);
        }

        $category = ExpertCategory::query()->active()->find($categoryId);
        if (! $category) {
            return response()->json(['services' => []], 404);
        }

        $services = Service::query()
            ->bookableActive()
            ->where('expert_category_id', $category->id)
            ->ordered()
            ->get(['id', 'name', 'slug']);

        return response()->json([
            'services' => $services->map(fn (Service $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
            ])->values(),
        ]);
    }

    public function subServices(Request $request): JsonResponse
    {
        $serviceId = (int) $request->query('service_id', 0);
        if ($serviceId <= 0) {
            return response()->json(['sub_services' => []]);
        }

        $service = Service::query()->bookable()->find($serviceId);
        if (! $service) {
            return response()->json(['sub_services' => []], 404);
        }

        $subs = SubService::query()
            ->where('service_id', $serviceId)
            ->where('status', 1)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return response()->json([
            'sub_services' => $subs->map(fn (SubService $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
            ])->values(),
        ]);
    }
}
