<?php

namespace App\Support\Experts;

use App\Models\Professional;
use App\Models\SubService;
use App\Services\CategoryCatalog;

/**
 * Customer-facing listing chips: explicit catalogue subcategories only.
 */
class ExpertListingSubcategories
{
    public function __construct(
        private readonly CategoryCatalog $catalog,
        private readonly ExpertConsultationAccess $consultationAccess,
    ) {
    }

    /**
     * Active subcategory display names selected on the professional's canonical consultation link,
     * scoped to the assigned catalogue hub (no tags or free-text fallbacks).
     *
     * @return list<string>
     */
    public function labels(Professional $professional): array
    {
        $professional->loadMissing(['profile', 'professionalServices.subServices', 'professionalServices.service']);

        $hub = $this->catalog->resolveCatalogueHubForProfessional($professional);
        if (! $hub) {
            return [];
        }

        $hubService = $this->catalog->findBySlug((string) $hub->slug);
        if (! $hubService) {
            return [];
        }

        $hubServiceId = (int) $hubService->id;
        $link = $this->consultationAccess->canonicalProfessionalService($professional);
        if (! $link) {
            $registered = $this->catalog->catalogueSubcategoryForProfile($professional->profile);
            if ($registered && (int) $registered->service_id === $hubServiceId) {
                return [trim((string) $registered->name)];
            }

            return [];
        }

        $link->loadMissing('subServices');

        $fromLink = $link->subServices
            ->filter(fn (SubService $sub) => $sub->isActive() && (int) $sub->service_id === $hubServiceId)
            ->sortBy([
                ['display_order', 'asc'],
                ['name', 'asc'],
            ])
            ->unique('id')
            ->pluck('name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique(fn ($name) => mb_strtolower($name))
            ->values()
            ->all();

        if ($fromLink !== []) {
            return $fromLink;
        }

        $registered = $this->catalog->catalogueSubcategoryForProfile($professional->profile);
        if ($registered && (int) $registered->service_id === $hubServiceId) {
            return [trim((string) $registered->name)];
        }

        return [];
    }

    /**
     * @return array{chips: list<string>, extra: int}
     */
    public function chipSet(Professional $professional, ?string $excludeLabel = null, int $maxVisible = 8): array
    {
        $labels = $this->labels($professional);

        if ($excludeLabel !== null && $excludeLabel !== '') {
            $exclude = mb_strtolower(trim($excludeLabel));
            $labels = array_values(array_filter(
                $labels,
                fn (string $label) => mb_strtolower($label) !== $exclude
            ));
        }

        $collection = collect($labels);

        return [
            'chips' => $collection->take($maxVisible)->values()->all(),
            'extra' => max(0, $collection->count() - $maxVisible),
        ];
    }
}