<?php

namespace App\Services\Catalogue;

use App\Models\ExpertCategory;
use App\Models\Service;
use App\Models\SubService;
use App\Services\CategoryCatalog;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Support\Facades\Schema;

/**
 * Canonical catalogue counts for the admin dashboard (9 categories · 45 subcategories · offerings).
 */
class CatalogueAdminDashboardMetrics
{
    public function __construct(
        private readonly ExpertConsultationCatalogue $consultationCatalogue,
        private readonly CategoryCatalog $categoryCatalog,
    ) {}

    /**
     * @return array{
     *     categories: int,
     *     subcategories: int,
     *     consultation_offerings: int,
     *     all_service_rows: int,
     *     expected_categories: int,
     *     expected_subcategories: int
     * }
     */
    public function counts(): array
    {
        $hubSlugs = CategoryCatalog::catalogueHubSlugs();
        $expectedSubSlugs = $this->expectedSubcategorySlugs();

        $categories = Schema::hasTable('expert_categories')
            ? (int) ExpertCategory::query()->active()->whereIn('slug', $hubSlugs)->count()
            : 0;

        $subcategories = Schema::hasTable('sub_services')
            ? (int) SubService::query()
                ->where('status', 1)
                ->whereIn('slug', $expectedSubSlugs)
                ->count()
            : 0;

        $consultationOfferings = 0;
        if (Schema::hasColumn('services', 'is_bookable')) {
            $consultationOfferings = Service::query()
                ->bookableActive()
                ->get()
                ->filter(function (Service $service) use ($hubSlugs) {
                    if (in_array((string) $service->slug, $hubSlugs, true)) {
                        return false;
                    }
                    if (in_array((string) $service->slug, YuktiOneServiceCatalogue::LEGACY_HUB_SLUGS_TO_RETIRE, true)) {
                        return false;
                    }

                    return $this->consultationCatalogue->classifyService($service)['role'] === 'consultation_offering';
                })
                ->count();
        }

        $allServiceRows = (int) Service::query()->count();
        $expectedCategories = count(YuktiOneServiceCatalogue::categories());
        $expectedSubcategories = count($expectedSubSlugs);

        return [
            'categories' => $categories,
            'subcategories' => $subcategories,
            'consultation_offerings' => $consultationOfferings,
            'all_service_rows' => $allServiceRows,
            'expected_categories' => $expectedCategories,
            'expected_subcategories' => $expectedSubcategories,
        ];
    }

    /**
     * @return list<string>
     */
    private function expectedSubcategorySlugs(): array
    {
        return collect(YuktiOneServiceCatalogue::categories())
            ->flatMap(fn (array $category) => collect($category['subcategories'] ?? [])->pluck('slug'))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}