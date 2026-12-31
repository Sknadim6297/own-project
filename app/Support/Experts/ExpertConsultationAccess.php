<?php

namespace App\Support\Experts;

use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Models\SubService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Runtime lookup for consultation booking, rates, availability and sub-services.
 *
 * Legacy production rows often store professional-level rates/availability with
 * professional_service_id NULL. Duplicate professional_services rows are kept,
 * but presentation and booking must not surface duplicate cards or plans.
 */
class ExpertConsultationAccess
{
    private ?bool $catalogueExists = null;

    /** @var Collection<int, Service>|null */
    private ?Collection $orderedServices = null;

    public function __construct(
        private readonly ExpertConsultationCatalogue $catalogue,
    ) {
    }

    public function consultationCatalogueExists(): bool
    {
        return $this->catalogueExists ??= Service::query()->where('slug', 'like', 'consult-%')->exists();
    }

    public function canonicalProfessionalService(Professional $professional): ?ProfessionalService
    {
        $professional->loadMissing('professionalServices.service');

        $consultation = $professional->professionalServices
            ->sortBy('id')
            ->first(function (ProfessionalService $link) {
                $service = $link->service;

                return $service
                    && $this->catalogue->classifyService($service)['role'] === 'consultation_offering';
            });

        return $consultation ?: $professional->professionalServices->sortBy('id')->first();
    }

    /**
     * One link per distinct consultation offering. Duplicate rows stay in the database.
     *
     * @return Collection<int, ProfessionalService>
     */
    public function uniqueConsultationLinks(Professional $professional): Collection
    {
        $professional->loadMissing('professionalServices.service');

        return $professional->professionalServices
            ->sortBy('id')
            ->unique(function (ProfessionalService $link) {
                $service = $link->service;
                if ($service) {
                    $class = $this->catalogue->classifyService($service);
                    if ($class['role'] === 'consultation_offering' && $class['key']) {
                        return 'offering:'.$class['key'];
                    }
                }

                $stored = $this->catalogue->offeringKeyForStoredName($link->service_name);
                if ($stored) {
                    return 'offering:'.$stored;
                }

                return 'service:'.(int) $link->service_id;
            });
    }

    /**
     * Sibling professional_services IDs that represent the same offering.
     *
     * @return list<int>
     */
    public function siblingProfessionalServiceIds(int $professionalId, ?int $professionalServiceId): array
    {
        if (! $professionalServiceId) {
            return [];
        }

        $rows = ProfessionalService::query()
            ->with('service')
            ->where('professional_id', $professionalId)
            ->orderBy('id')
            ->get();

        $requested = $rows->firstWhere('id', $professionalServiceId);
        if (! $requested) {
            return [$professionalServiceId];
        }

        $requestedKey = $this->linkOfferingKey($requested);

        return $rows
            ->filter(function (ProfessionalService $row) use ($requested, $requestedKey) {
                if ((int) $row->id === (int) $requested->id) {
                    return true;
                }
                if ($requestedKey && $this->linkOfferingKey($row) === $requestedKey) {
                    return true;
                }

                return (int) $row->service_id === (int) $requested->service_id;
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function constrainRates(Builder $query, int $professionalId, mixed $professionalServiceId = null, mixed $subServiceId = null): Builder
    {
        $query->where('professional_id', $professionalId);

        if ($subServiceId) {
            $query->where('sub_service_id', (int) $subServiceId);
        } else {
            $query->whereNull('sub_service_id');
        }

        $this->constrainProfessionalServiceOrLegacyNull($query, $professionalId, $professionalServiceId);
        \App\Support\Catalogue\YuktiOneSessionPlans::constrainCustomerVisible($query);

        return $query;
    }

    public function constrainAvailability(Builder $query, int $professionalId, mixed $professionalServiceId = null, mixed $subServiceId = null): Builder
    {
        $query->where('professional_id', $professionalId);

        if ($subServiceId) {
            $query->where('sub_service_id', (int) $subServiceId);
        } else {
            $query->whereNull('sub_service_id');
        }

        $this->constrainProfessionalServiceOrLegacyNull($query, $professionalId, $professionalServiceId);

        return $query;
    }

    /**
     * Consultation child offerings for a service, including hub-parented rows
     * that still belong to the same consultation family during transition.
     *
     * @return Collection<int, SubService>
     */
    public function consultationSubServices(Service $service): Collection
    {
        $class = $this->catalogue->classifyService($service);
        $query = SubService::query()->orderBy('display_order')->orderBy('name');

        if ($class['role'] !== 'consultation_offering') {
            return $query->where('service_id', $service->id)->get();
        }

        $categoryCatalog = app(\App\Services\CategoryCatalog::class);
        $hubSlug = $categoryCatalog->canonicalHubSlugForOfferingKey((string) ($class['key'] ?? ''));
        if ($hubSlug && $categoryCatalog->isCatalogueHubSlug($hubSlug)) {
            $hubService = $categoryCatalog->findBySlug($hubSlug);
            if ($hubService) {
                return $query->active()->where('service_id', $hubService->id)->ordered()->get();
            }
        }

        $hubIds = $this->relatedHubServiceIds($class['category']);

        return $query
            ->where(function ($inner) use ($service, $hubIds) {
                $inner->where('service_id', $service->id);
                if ($hubIds !== []) {
                    $inner->orWhereIn('service_id', $hubIds);
                }
            })
            ->get()
            ->filter(function (SubService $sub) use ($service, $class) {
                if ((int) $sub->service_id === (int) $service->id) {
                    return true;
                }
                $subClass = $this->catalogue->classifySubService($sub);

                return $subClass['offering'] !== null && $subClass['offering'] === $class['key'];
            })
            ->values();
    }

    public function subServiceBelongsToConsultation(int $subServiceId, Service $service): bool
    {
        return $this->consultationSubServices($service)->contains(fn (SubService $sub) => (int) $sub->id === $subServiceId);
    }

    public function resolvedConsultationService(Professional $professional): ?Service
    {
        $link = $this->canonicalProfessionalService($professional);
        $linked = $link?->service;
        if ($linked && $this->catalogue->classifyService($linked)['role'] === 'consultation_offering') {
            return $linked;
        }

        $professional->loadMissing(['profile', 'professionalServices']);
        $key = $this->catalogue->offeringKeyForStoredName($link?->service_name)
            ?: $this->catalogue->offeringKeyForSpecialization($professional->profile?->specialization);
        if (! $key) {
            return null;
        }

        $this->orderedServices ??= Service::query()->orderBy('id')->get();

        return $this->catalogue->findConsultationService($this->orderedServices, $key);
    }

    /**
     * Offering keys implied by a professional's stored names, specialization and current links.
     *
     * @return list<string>
     */
    public function professionalOfferingKeys(Professional $professional): array
    {
        $professional->loadMissing(['profile', 'professionalServices.service']);
        $keys = [];

        foreach ($professional->professionalServices as $link) {
            $stored = $this->catalogue->offeringKeyForStoredName($link->service_name);
            if ($stored) {
                $keys[] = $stored;
            }
            if ($link->service) {
                $class = $this->catalogue->classifyService($link->service);
                if ($class['role'] === 'consultation_offering' && $class['key']) {
                    $keys[] = $class['key'];
                }
            }
        }

        $spec = $this->catalogue->offeringKeyForSpecialization($professional->profile?->specialization);
        if ($spec) {
            $keys[] = $spec;
        }

        return array_values(array_unique($keys));
    }

    private function constrainProfessionalServiceOrLegacyNull(Builder $query, int $professionalId, mixed $professionalServiceId): void
    {
        if (! $professionalServiceId || (int) $professionalServiceId <= 0) {
            return;
        }

        if (! Schema::hasColumn($query->getModel()->getTable(), 'professional_service_id')) {
            return;
        }

        $siblingIds = $this->siblingProfessionalServiceIds($professionalId, (int) $professionalServiceId);
        $query->where(function (Builder $inner) use ($siblingIds) {
            $inner->whereIn('professional_service_id', $siblingIds)
                ->orWhereNull('professional_service_id');
        });
    }

    private function linkOfferingKey(ProfessionalService $link): ?string
    {
        if ($link->service) {
            $class = $this->catalogue->classifyService($link->service);
            if ($class['role'] === 'consultation_offering') {
                return $class['key'];
            }
        }

        return $this->catalogue->offeringKeyForStoredName($link->service_name);
    }

    /**
     * @return list<int>
     */
    private function relatedHubServiceIds(?string $categorySlug): array
    {
        $slugs = $this->catalogue->relatedHubSlugsForCategory($categorySlug);
        if ($slugs === []) {
            return [];
        }

        return Service::query()
            ->whereIn('slug', $slugs)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
