<?php

namespace App\Services;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Authoritative Experts category graph:
 * ExpertCategory → bookable Service → SubService → ProfessionalService.
 */
class ExpertCategoryRegistry
{
    /**
     * Fallback when expert_categories table is empty (tests / pre-migrate).
     *
     * @var array<string, array{label: string, tone: string, icon: string, needles: list<string>}>
     */
    public const FALLBACK_DEFINITIONS = ExploreCatalog::CATEGORIES;

    /**
     * Deprecated: local numeric professional IDs are not a production review rule.
     * Mapping reviews are decided from semantic specialization ↔ service conflicts.
     *
     * @var list<int>
     */
    public const MANUAL_REVIEW_PROFESSIONAL_IDS = [];

    private ?bool $mappingReviewsTable = null;

    /** @var array<int, true>|null */
    private ?array $openMappingReviewIds = null;

    public function __construct(
        private readonly ExpertConsultationCatalogue $catalogue,
        private readonly ExpertConsultationAccess $access,
    ) {
    }

    public function catalogue(): ExpertConsultationCatalogue
    {
        return $this->catalogue;
    }

    public function available(): bool
    {
        return Schema::hasTable('expert_categories');
    }

    /**
     * @return array<string, array{label: string, tone: string, icon: string, needles: list<string>}>
     */
    public function definitions(): array
    {
        if (! $this->available()) {
            return self::FALLBACK_DEFINITIONS;
        }

        return Cache::remember('yuktione.expert-categories.definitions', 300, function () {
            $rows = ExpertCategory::query()->ordered()->get();
            if ($rows->isEmpty()) {
                return self::FALLBACK_DEFINITIONS;
            }

            $map = [];
            foreach ($rows as $row) {
                $map[$row->slug] = [
                    'label' => $row->name,
                    'tone' => $row->tone ?: 'lilac',
                    'icon' => $row->icon ?: 'leaf',
                    'needles' => [],
                    'id' => $row->id,
                    'is_active' => (bool) $row->is_active,
                    'show_on_customer' => (bool) $row->show_on_customer,
                    'hide_when_empty' => (bool) ($row->hide_when_empty ?? true),
                    'tools_slugs' => $row->tools_slugs ?? [],
                ];
            }

            return $map;
        });
    }

    /**
     * Customer-visible category definitions (active + show_on_customer).
     *
     * @return array<string, array{label: string, tone: string, icon: string, needles: list<string>}>
     */
    public function customerDefinitions(): array
    {
        $visible = array_filter(
            $this->definitions(),
            fn (array $meta) => ($meta['show_on_customer'] ?? true) && ($meta['is_active'] ?? true)
        );

        $hubs = \App\Services\CategoryCatalog::catalogueHubSlugs();
        $filtered = array_intersect_key($visible, array_flip($hubs));

        return $filtered !== [] ? $filtered : $visible;
    }

    public function findBySlug(string $slug): ?ExpertCategory
    {
        if (! $this->available() || $slug === '') {
            return null;
        }

        return ExpertCategory::query()->where('slug', $slug)->first();
    }

    public function normalizeSlug(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $canonical = app(\App\Services\CategoryCatalog::class)->publicHubSlug($value);
        if ($canonical) {
            return $canonical;
        }

        $definitions = $this->definitions();
        if (array_key_exists($value, $definitions)) {
            return $value;
        }

        // Tools / homepage Category slugs → expert hub.
        foreach ($definitions as $slug => $meta) {
            foreach ($meta['tools_slugs'] ?? [] as $toolsSlug) {
                if ($toolsSlug === $value) {
                    return $slug;
                }
            }
        }

        return ExploreCatalog::normalizeToolsSlugToHub($value);
    }

    /**
     * Bookable consultation service IDs for an expert category slug.
     *
     * @return list<int>
     */
    public function bookableServiceIdsForSlug(string $slug): array
    {
        $normalized = $this->normalizeSlug($slug);
        if ($normalized === '' || ! Schema::hasColumn('services', 'expert_category_id')) {
            return [];
        }

        $category = $this->findBySlug($normalized);
        if (! $category) {
            return [];
        }

        // Customer hubs and booking eligibility require active consultation services.
        $consultationIds = Service::query()
            ->bookableActive()
            ->where('expert_category_id', $category->id)
            ->get()
            ->filter(fn (Service $service) => $this->catalogue->classifyService($service)['role'] === 'consultation_offering')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if ($consultationIds !== []) {
            return $consultationIds;
        }

        $mapped = app(\App\Services\CategoryCatalog::class)->bookableServiceIdsForHub($normalized);
        if ($mapped !== []) {
            return $mapped;
        }

        if ($this->access->consultationCatalogueExists()) {
            return [];
        }

        // Pre-restore fallback: production may still only have Explore hub rows.
        return Service::query()
            ->bookableActive()
            ->where('expert_category_id', $category->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Active bookable services for registration / admin assignment.
     */
    public function bookableServices(?int $categoryId = null, bool $activeOnly = true): Collection
    {
        $query = Service::query()->bookable()->ordered();
        if ($activeOnly) {
            $query->active();
        }
        if ($categoryId !== null) {
            $query->where('expert_category_id', $categoryId);
        }

        return $query->get()
            ->filter(fn (Service $service) => $this->catalogue->classifyService($service)['role'] === 'consultation_offering')
            ->values();
    }

    public function serviceBelongsToCategory(Service $service, ExpertCategory|int|string $category): bool
    {
        if (! $service->is_bookable) {
            return false;
        }

        $categoryId = $category instanceof ExpertCategory
            ? $category->id
            : (is_numeric($category)
                ? (int) $category
                : ($this->findBySlug((string) $category)?->id));

        return $categoryId !== null && (int) $service->expert_category_id === (int) $categoryId;
    }

    public function assertServiceInCategory(int $serviceId, int $categoryId): ?Service
    {
        $service = Service::query()
            ->bookable()
            ->whereKey($serviceId)
            ->where('expert_category_id', $categoryId)
            ->first();

        if (! $service || $this->catalogue->classifyService($service)['role'] !== 'consultation_offering') {
            return null;
        }

        return $service;
    }

    /**
     * Constrain professionals to an authoritative expert category via linked bookable service
     * or explicit profile.expert_category_id (when no service row yet).
     */
    public function constrainProfessionalsToCategory(Builder $query, string $categorySlug): void
    {
        $normalized = $this->normalizeSlug($categorySlug);
        if ($normalized === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        $serviceIds = $this->bookableServiceIdsForSlug($normalized);
        $category = $this->findBySlug($normalized);
        $categoryId = $category?->id;

        if ($serviceIds === [] && $categoryId === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $offeringKeys = [];
        foreach (\App\Support\Catalogue\YuktiOneCatalogueProfessionalMapping::rules() as $rule) {
            if (($rule['category_slug'] ?? '') !== $normalized) {
                continue;
            }
            foreach ($rule['offering_keys'] ?? [] as $key) {
                $offeringKeys[] = $key;
            }
        }
        foreach (ExpertConsultationCatalogue::CONSULTATION_OFFERINGS as $offering) {
            if ($offering['category'] === $normalized) {
                $offeringKeys[] = $offering['key'];
            }
        }
        $offeringKeys = array_values(array_unique($offeringKeys));

        $query->where(function (Builder $outer) use ($serviceIds, $categoryId, $offeringKeys) {
            if ($serviceIds !== []) {
                $outer->whereHas(
                    'professionalServices',
                    fn (Builder $ps) => $ps->whereIn('service_id', $serviceIds)
                );
            }

            // Transition + historical names: service_name/specialization identify the offering
            // even while professional_services still points at an Explore hub.
            if ($offeringKeys !== []) {
                $method = $serviceIds !== [] ? 'orWhere' : 'where';
                $outer->{$method}(function (Builder $historical) use ($offeringKeys) {
                    $historical->whereHas('professionalServices', function (Builder $ps) use ($offeringKeys) {
                        $ps->where(function (Builder $names) use ($offeringKeys) {
                            foreach ($offeringKeys as $index => $key) {
                                $needles = $this->historicalNeedlesForOffering($key);
                                foreach ($needles as $needleIndex => $needle) {
                                    $clause = ($index === 0 && $needleIndex === 0) ? 'whereRaw' : 'orWhereRaw';
                                    $names->{$clause}('LOWER(service_name) = ?', [mb_strtolower($needle)]);
                                }
                            }
                        });
                    })->orWhereHas('profile', function (Builder $profile) use ($offeringKeys) {
                        $profile->where(function (Builder $specs) use ($offeringKeys) {
                            foreach ($offeringKeys as $index => $key) {
                                $needles = $this->historicalNeedlesForOffering($key);
                                foreach ($needles as $needleIndex => $needle) {
                                    $clause = ($index === 0 && $needleIndex === 0) ? 'whereRaw' : 'orWhereRaw';
                                    $specs->{$clause}('LOWER(specialization) = ? OR LOWER(specialization) LIKE ?', [
                                        mb_strtolower($needle),
                                        mb_strtolower($needle).',%',
                                    ]);
                                }
                            }
                        });
                    });
                });
            }

            if ($categoryId !== null && Schema::hasColumn('profiles', 'expert_category_id')) {
                $outer->orWhereHas(
                    'profile',
                    fn (Builder $profile) => $profile->where('expert_category_id', $categoryId)
                );
            }
        });

        // Pending / skipped mapping reviews must not appear under a category hub.
        $this->excludeUnresolvedMappingReviews($query);
    }

    /**
     * Exclude professionals awaiting admin mapping review from customer hubs.
     */
    public function excludeUnresolvedMappingReviews(Builder $query): void
    {
        if (! Schema::hasTable('expert_mapping_reviews')) {
            return;
        }

        $query->whereDoesntHave(
            'expertMappingReview',
            fn (Builder $review) => $review->whereIn('status', ['pending', 'skipped'])
        );
    }

    /**
     * Whether this professional may accept customer consultation bookings.
     * Requires an active bookable consultation service and no open mapping review.
     */
    public function professionalConsultationIsBookable(Professional $professional): bool
    {
        if ($professional->status !== 'accepted' || ! $professional->active) {
            return false;
        }

        if ($this->professionalHasOpenMappingReview((int) $professional->id)) {
            return false;
        }

        $service = $this->access->resolvedConsultationService($professional);
        if (! $service) {
            $professional->loadMissing('professionalServices.service');
            $link = $this->access->canonicalProfessionalService($professional);
            $service = $link?->service;
            if (! $this->access->consultationCatalogueExists() && $service) {
                return (bool) $service->is_bookable && $service->status === 'active';
            }

            return false;
        }

        return (bool) $service->is_bookable
            && $service->status === 'active'
            && $this->catalogue->classifyService($service)['role'] === 'consultation_offering';
    }

    public function professionalHasOpenMappingReview(int $professionalId): bool
    {
        if ($this->mappingReviewsTable === null) {
            $this->mappingReviewsTable = Schema::hasTable('expert_mapping_reviews');
        }

        if (! $this->mappingReviewsTable) {
            return false;
        }

        if ($this->openMappingReviewIds === null) {
            $this->openMappingReviewIds = ExpertMappingReview::query()
                ->whereIn('status', ['pending', 'skipped'])
                ->pluck('professional_id')
                ->mapWithKeys(fn ($id) => [(int) $id => true])
                ->all();
        }

        return isset($this->openMappingReviewIds[$professionalId]);
    }

    public function bookingBlockReason(Professional $professional): ?string
    {
        if ($professional->status !== 'accepted' || ! $professional->active) {
            return 'This expert is no longer available for booking.';
        }

        if ($this->professionalHasOpenMappingReview((int) $professional->id)) {
            return 'This expert profile is under review and cannot accept bookings yet.';
        }

        $service = $this->access->resolvedConsultationService($professional);
        if (! $service) {
            $professional->loadMissing('professionalServices.service');
            $linked = $this->access->canonicalProfessionalService($professional)?->service;
            if (! $linked) {
                return 'This expert does not have an active consultation service.';
            }
            if ($this->access->consultationCatalogueExists()) {
                return 'This expert is linked to an Explore Tools category, not a consultation service.';
            }
            $service = $linked;
        }

        if (! $service->is_bookable || $service->status !== 'active') {
            return 'This consultation service is not currently available for booking.';
        }

        if ($this->access->consultationCatalogueExists()
            && $this->catalogue->classifyService($service)['role'] !== 'consultation_offering') {
            return 'This expert is linked to an Explore Tools category, not a consultation service.';
        }

        return null;
    }

    /**
     * Exact specialization title filter (profile.specialization variants).
     */
    public function constrainProfessionalsToSpecialization(Builder $query, string $slug, array $variants): void
    {
        if ($variants === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas(
            'profile',
            fn (Builder $profile) => $profile->whereIn('specialization', $variants)
        );
    }

    /**
     * Exact consultation offering by specialization name/slug. Never uses numeric IDs.
     * Does not require is_bookable — production bookable flags may be wrong until repaired.
     */
    public function resolveBookableServiceByExactName(string $specialization): ?Service
    {
        return $this->resolveConsultationServiceDeterministic($specialization);
    }

    /**
     * Known exact aliases that are deterministic (not fuzzy).
     *
     * @var array<string, string> specialization lower → offering key
     */
    public const DETERMINISTIC_SPECIALIZATION_ALIASES = ExpertConsultationCatalogue::SPECIALIZATION_ALIASES;

    public function resolveBookableServiceDeterministic(string $specialization): ?Service
    {
        return $this->resolveConsultationServiceDeterministic($specialization);
    }

    public function resolveConsultationServiceDeterministic(string $specialization): ?Service
    {
        $key = $this->catalogue->offeringKeyForSpecialization($specialization);
        if ($key === null) {
            return null;
        }

        $services = Service::query()->orderBy('id')->get();
        $found = $this->catalogue->findConsultationService($services, $key, false);
        if ($found) {
            return $found;
        }

        $slug = $this->catalogue->canonicalConsultationSlug($key);

        return Service::query()->where('slug', $slug)->first();
    }

    public function professionalHasConflict(Professional $professional): ?array
    {
        $profile = $professional->profile;
        $ps = $this->access->canonicalProfessionalService($professional);
        if (! $profile || ! $ps || ! $ps->service_id) {
            return null;
        }

        $service = $ps->relationLoaded('service') ? $ps->service : Service::query()->find($ps->service_id);
        if (! $service) {
            return [
                'reason' => 'Linked service row is missing',
                'specialization' => $profile->specialization,
                'service_id' => $ps->service_id,
            ];
        }

        $semantic = $this->catalogue->familiesConflict(
            (string) $profile->specialization,
            $service,
            $ps->service_name ?? null
        );
        if ($semantic) {
            return [
                'reason' => $semantic,
                'specialization' => $profile->specialization,
                'service_id' => $service->id,
                'linked_service_name' => $service->name,
            ];
        }

        $resolved = $this->resolveConsultationServiceDeterministic((string) $profile->specialization);
        if ($resolved && (int) $resolved->id !== (int) $service->id) {
            return [
                'reason' => 'Profile specialization resolves to a different consultation service than the linked service',
                'specialization' => $profile->specialization,
                'service_id' => $service->id,
                'resolved_service_id' => $resolved->id,
            ];
        }

        return null;
    }

    /**
     * True when specialization, denormalized service_name, and live services.name agree
     * on the same consultation offering. Explore hubs never qualify.
     */
    public function professionalLinkIsSemanticallyConsistent(Professional $professional): bool
    {
        return $this->professionalHasConflict($professional) === null
            && (bool) $this->access->canonicalProfessionalService($professional)?->service_id;
    }

    /**
     * @return list<string>
     */
    private function historicalNeedlesForOffering(string $key): array
    {
        $needles = [];
        foreach (ExpertConsultationCatalogue::CONSULTATION_OFFERINGS as $offering) {
            if ($offering['key'] === $key) {
                $needles = array_merge($needles, $offering['names']);
            }
        }
        foreach (ExpertConsultationCatalogue::SPECIALIZATION_ALIASES as $alias => $mapped) {
            if ($mapped === $key) {
                $needles[] = $alias;
            }
        }

        return array_values(array_unique(array_filter($needles)));
    }
}
