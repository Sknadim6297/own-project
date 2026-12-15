<?php

namespace App\Services;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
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
     * Professionals that must stay on manual admin review — never auto-guess.
     * Conflicts: 18, 104. Unresolved free-text / no service: 1, 57, 68, 87.
     *
     * @var list<int>
     */
    public const MANUAL_REVIEW_PROFESSIONAL_IDS = [1, 18, 57, 68, 87, 104];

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
        return array_filter(
            $this->definitions(),
            fn (array $meta) => ($meta['show_on_customer'] ?? true) && ($meta['is_active'] ?? true)
        );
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

        return $query->get();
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

        $query->where(function (Builder $outer) use ($serviceIds, $categoryId) {
            if ($serviceIds !== []) {
                $outer->whereHas(
                    'professionalServices',
                    fn (Builder $ps) => $ps->whereIn('service_id', $serviceIds)
                );
            }

            if ($categoryId !== null && Schema::hasColumn('profiles', 'expert_category_id')) {
                $method = $serviceIds !== [] ? 'orWhere' : 'where';
                $outer->{$method}(function (Builder $fallback) use ($categoryId) {
                    $fallback->whereDoesntHave('professionalServices')
                        ->whereHas(
                            'profile',
                            fn (Builder $profile) => $profile->where('expert_category_id', $categoryId)
                        );
                });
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

        $professional->loadMissing('professionalServices.service');
        $link = $professional->professionalServices->first();
        $service = $link?->service;
        if (! $service && $link?->service_id) {
            $service = Service::query()->find($link->service_id);
        }

        if (! $service) {
            return false;
        }

        return (bool) $service->is_bookable && $service->status === 'active';
    }

    public function professionalHasOpenMappingReview(int $professionalId): bool
    {
        if (! Schema::hasTable('expert_mapping_reviews')) {
            return false;
        }

        return ExpertMappingReview::query()
            ->where('professional_id', $professionalId)
            ->whereIn('status', ['pending', 'skipped'])
            ->exists();
    }

    public function bookingBlockReason(Professional $professional): ?string
    {
        if ($professional->status !== 'accepted' || ! $professional->active) {
            return 'This expert is no longer available for booking.';
        }

        if ($this->professionalHasOpenMappingReview((int) $professional->id)) {
            return 'This expert profile is under review and cannot accept bookings yet.';
        }

        $professional->loadMissing('professionalServices.service');
        $service = $professional->professionalServices->first()?->service;
        if (! $service) {
            return 'This expert does not have an active consultation service.';
        }

        if (! $service->is_bookable || $service->status !== 'active') {
            return 'This consultation service is not currently available for booking.';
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
     * Exact match bookable service by specialization display name (deterministic).
     */
    public function resolveBookableServiceByExactName(string $specialization): ?Service
    {
        $name = trim($specialization);
        if ($name === '') {
            return null;
        }

        // Use first comma segment as title when multi-topic free text exists.
        $primary = trim(explode(',', $name)[0]);
        if ($primary === '') {
            return null;
        }

        return Service::query()
            ->bookable()
            ->whereRaw('LOWER(name) = ?', [strtolower($primary)])
            ->orderBy('id')
            ->first();
    }

    /**
     * Known exact aliases that are deterministic (not fuzzy).
     *
     * @var array<string, string> specialization lower → service name
     */
    public const DETERMINISTIC_SPECIALIZATION_ALIASES = [
        'psychologist' => 'Psychologists',
        'dietitian' => 'Nutritionists',
        'dietician' => 'Nutritionists',
    ];

    public function resolveBookableServiceDeterministic(string $specialization): ?Service
    {
        $exact = $this->resolveBookableServiceByExactName($specialization);
        if ($exact) {
            return $exact;
        }

        $primary = strtolower(trim(explode(',', trim($specialization))[0]));
        $alias = self::DETERMINISTIC_SPECIALIZATION_ALIASES[$primary] ?? null;
        if ($alias === null) {
            return null;
        }

        return Service::query()
            ->bookable()
            ->whereRaw('LOWER(name) = ?', [strtolower($alias)])
            ->orderBy('id')
            ->first();
    }

    public function professionalHasConflict(Professional $professional): ?array
    {
        $profile = $professional->profile;
        $ps = $professional->professionalServices->first();
        if (! $profile || ! $ps || ! $ps->service_id) {
            return null;
        }

        $service = Service::query()->find($ps->service_id);
        if (! $service || ! $service->is_bookable) {
            return [
                'reason' => 'Linked service is missing or not bookable',
                'specialization' => $profile->specialization,
                'service_id' => $ps->service_id,
            ];
        }

        $resolved = $this->resolveBookableServiceDeterministic((string) $profile->specialization);
        if ($resolved && (int) $resolved->id !== (int) $service->id) {
            return [
                'reason' => 'Profile specialization resolves to a different bookable service than the linked service',
                'specialization' => $profile->specialization,
                'service_id' => $service->id,
                'resolved_service_id' => $resolved->id,
            ];
        }

        return null;
    }
}
