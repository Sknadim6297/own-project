<?php

namespace App\Services\Professional;

use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Models\SubService;
use App\Services\CategoryCatalog;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Support\Facades\Schema;

class ProfessionalCatalogueAssignment
{
    public function __construct(
        private readonly CategoryCatalog $catalog,
        private readonly ExpertConsultationCatalogue $consultationCatalogue,
    ) {
    }

    /**
     * @param  list<int>  $catalogueSubIds  Sub-services under the catalogue hub (not legacy offering children).
     */
    public function apply(
        Professional $professional,
        int $expertCategoryId,
        int $consultationServiceId,
        array $catalogueSubIds = [],
        bool $lock = true,
    ): void {
        $professional->loadMissing('profile');
        $profile = $professional->profile;
        if (! $profile) {
            throw new \InvalidArgumentException('Professional has no profile.');
        }

        $hub = ExpertCategory::query()->active()->whereKey($expertCategoryId)->first();
        if (! $hub || ! $this->catalog->isCatalogueHubSlug($hub->slug)) {
            throw new \InvalidArgumentException('Invalid catalogue hub.');
        }

        if ((int) $profile->expert_category_id !== (int) $hub->id) {
            $profile->expert_category_id = (int) $hub->id;
        }

        $service = Service::query()->bookableActive()->findOrFail($consultationServiceId);
        $class = $this->consultationCatalogue->classifyService($service);
        if ($class['role'] !== 'consultation_offering') {
            throw new \InvalidArgumentException('Select a bookable consultation offering for this hub.');
        }

        $hubSlug = $this->consultationCatalogue->catalogueHubSlugForOfferingKey($class['key'] ?? '');
        if ($hubSlug !== null && $hubSlug !== $hub->slug) {
            throw new \InvalidArgumentException('Consultation offering does not belong to the selected hub.');
        }

        $profile->consultation_service_id = $service->id;
        if ($lock && Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            $profile->catalogue_mapping_locked = true;
        }
        $profile->save();

        $link = ProfessionalService::query()->firstOrNew([
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);
        $link->service_name = $service->name;
        $link->category = $service->category ?? $service->name;
        $link->duration = $link->duration ?? ($service->duration ?? 60);
        $link->description = $link->description ?? (string) ($service->description ?? '');
        $link->save();

        $subIds = collect($catalogueSubIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($subIds->isNotEmpty()) {
            $hubService = $this->catalog->findBySlug($hub->slug);
            $valid = SubService::query()
                ->active()
                ->where('service_id', $hubService?->id ?? 0)
                ->whereIn('id', $subIds)
                ->pluck('id');
            $link->subServices()->sync($valid->all());
        } else {
            $link->subServices()->sync([]);
        }

        Service::clearCatalogCaches();
    }
}