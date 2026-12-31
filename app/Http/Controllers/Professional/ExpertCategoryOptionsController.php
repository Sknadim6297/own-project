<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\ExpertCategory;
use App\Services\CategoryCatalog;
use App\Support\Catalogue\YuktiOneTaxonomy;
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

        $options = app(CategoryCatalog::class)->registrationConsultationOptions($categoryId);

        return response()->json([
            'services' => $options,
            'subcategories' => $options,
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
        $catalog = app(CategoryCatalog::class);
        $categoryId = (int) $request->query('category_id', 0)
            ?: (int) $request->query('expert_category_id', 0);
        $serviceOrSubId = (int) $request->query('service_id', 0);

        if ($categoryId <= 0 && $serviceOrSubId > 0) {
            $categoryId = (int) ($catalog->expertCategoryIdForSubcategoryOptions(0, $serviceOrSubId) ?? 0);
        }

        if ($categoryId <= 0) {
            return response()->json(['sub_services' => [], 'subcategories' => []]);
        }

        if (! $catalog->resolveCanonicalHubExpertCategoryById($categoryId)) {
            return response()->json(['sub_services' => [], 'subcategories' => []], 404);
        }

        $items = $catalog->registrationConsultationOptions($categoryId);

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