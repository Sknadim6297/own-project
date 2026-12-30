<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\ExpertCategory;
use App\Models\Service;
use App\Models\SubService;
use App\Support\Catalogue\YuktiOneTaxonomy;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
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

        $options = app(\App\Services\CategoryCatalog::class)->registrationConsultationOptions($categoryId);

        return response()->json([
            'services' => $options,
            'consultation_offerings' => $options,
            'labels' => [
                'category' => YuktiOneTaxonomy::categoryLabel(),
                'categories' => YuktiOneTaxonomy::categoriesLabel(),
                'subcategory' => YuktiOneTaxonomy::subcategoryLabel(),
                'subcategories' => YuktiOneTaxonomy::subcategoriesLabel(),
            ],
        ]);
    }

    public function subServices(Request $request): JsonResponse
    {
        $serviceId = (int) $request->query('service_id', 0);
        if ($serviceId <= 0) {
            return response()->json(['sub_services' => []]);
        }

        $service = Service::query()->bookable()->find($serviceId);
        $catalogue = app(ExpertConsultationCatalogue::class);
        if (! $service || $catalogue->classifyService($service)['role'] !== 'consultation_offering') {
            return response()->json(['sub_services' => []], 404);
        }

        $subs = app(ExpertConsultationAccess::class)
            ->consultationSubServices($service)
            ->where('status', 1)
            ->values();

        $items = $subs->map(fn (SubService $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'slug' => $s->slug,
        ])->values();

        return response()->json([
            'sub_services' => $items,
            'subcategories' => $items,
            'labels' => [
                'subcategory' => YuktiOneTaxonomy::subcategoryLabel(),
                'subcategories' => YuktiOneTaxonomy::subcategoriesLabel(),
            ],
        ]);
    }
}
