<?php

namespace App\Services\Catalogue;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Models\SubService;
use App\Services\CategoryCatalog;
use App\Services\ExploreCatalog;
use App\Services\ExpertCategoryRegistry;
use App\Support\Catalogue\YuktiOneCatalogueProfessionalMapping;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProfessionalCatalogueMappingService
{
    public function __construct(
        private readonly ExpertConsultationCatalogue $consultationCatalogue,
        private readonly ExpertCategoryRegistry $registry,
        private readonly CategoryCatalog $categoryCatalog,
        private readonly ExpertConsultationAccess $access,
    ) {}

    /**
     * @return array{mapped: int, proposed: int, manual_review: int, unmapped: int, locked: int}
     */
    public function summaryCounts(): array
    {
        $mapped = 0;
        $proposed = 0;
        $unmapped = 0;
        $manual_review = 0;
        $locked = 0;

        Professional::query()
            ->with(['profile', 'professionalServices.service', 'professionalServices.subServices', 'expertMappingReview'])
            ->where('status', 'accepted')
            ->chunk(100, function ($chunk) use (&$mapped, &$proposed, &$unmapped, &$manual_review, &$locked) {
                foreach ($chunk as $professional) {
                    if ($this->isMappingLocked($professional)) {
                        $locked++;
                    }
                    $row = $this->auditProfessional($professional);
                    match ($row['status']) {
                        'mapped' => $mapped++,
                        'proposed' => $proposed++,
                        'manual_review' => $manual_review++,
                        default => $unmapped++,
                    };
                }
            });

        return compact('mapped', 'proposed', 'unmapped', 'manual_review', 'locked');
    }

    /**
     * @return list<array{slug: string, name: string, mapped: int, subs_in_catalogue: int}>
     */
    public function categoryWiseMappedCounts(): array
    {
        $rows = [];
        foreach ($this->hubOptions() as $hub) {
            $category = ExpertCategory::query()->where('slug', $hub['slug'])->first();
            $mapped = 0;
            if ($category) {
                $mapped = Professional::query()
                    ->where('status', 'accepted')
                    ->whereHas('profile', fn (Builder $p) => $p->where('expert_category_id', $category->id))
                    ->count();
            }
            $rows[] = [
                'slug' => $hub['slug'],
                'name' => $hub['name'],
                'mapped' => $mapped,
                'subs_in_catalogue' => $this->catalogueSubcategoriesForHub($hub['slug'])->count(),
            ];
        }

        return $rows;
    }

    /**
     * @return array{catalogue_categories: int, catalogue_subcategories: int, subs_in_db: int, ok: bool}
     */
    public function catalogueShapeCheck(): array
    {
        $categories = YuktiOneServiceCatalogue::categories();
        $expectedSubs = collect($categories)->sum(fn (array $c) => count($c['subcategories'] ?? []));
        $subsInDb = SubService::query()->where('status', 1)->count();

        return [
            'catalogue_categories' => count($categories),
            'catalogue_subcategories' => $expectedSubs,
            'subs_in_db' => $subsInDb,
            'ok' => count($categories) === 9 && $expectedSubs === 45 && $subsInDb === 45,
        ];
    }

    /**
     * Ensure open review rows exist for every non-mapped accepted professional.
     */
    public function syncReviewQueue(): int
    {
        if (! Schema::hasTable('expert_mapping_reviews')) {
            return 0;
        }

        $queued = 0;
        Professional::query()
            ->with(['profile', 'professionalServices.service', 'professionalServices.subServices', 'expertMappingReview'])
            ->where('status', 'accepted')
            ->orderBy('id')
            ->chunk(100, function ($chunk) use (&$queued) {
                foreach ($chunk as $professional) {
                    $audit = $this->auditProfessional($professional);
                    if ($audit['status'] === 'mapped') {
                        ExpertMappingReview::query()
                            ->where('professional_id', $professional->id)
                            ->whereIn('status', ['pending', 'skipped'])
                            ->update([
                                'status' => 'resolved',
                                'admin_notes' => 'Auto-resolved: catalogue mapping is consistent',
                            ]);

                        continue;
                    }

                    $this->queueManualReview($professional, $audit);
                    $queued++;
                }
            });

        return $queued;
    }

    /**
     * @return list<int>
     */
    public function professionalIdsForAuditStatus(string $status): array
    {
        $status = strtolower(trim($status));
        if ($status === '' || $status === 'locked') {
            return [];
        }

        $ids = [];
        Professional::query()
            ->with(['profile.expertCategory', 'professionalServices.service', 'professionalServices.subServices', 'expertMappingReview'])
            ->where('status', 'accepted')
            ->orderBy('id')
            ->chunk(100, function ($chunk) use (&$ids, $status) {
                foreach ($chunk as $professional) {
                    if ($this->auditProfessional($professional)['status'] === $status) {
                        $ids[] = (int) $professional->id;
                    }
                }
            });

        return $ids;
    }

  /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateForAdmin(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $query = Professional::query()
            ->with(['profile.expertCategory', 'professionalServices.service.expertCategory', 'professionalServices.subServices', 'expertMappingReview'])
            ->where('status', 'accepted')
            ->orderBy('name');

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $query->where(function (Builder $q) use ($search) {
                $like = '%'.$search.'%';
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhereHas('profile', fn (Builder $p) => $p->where('specialization', 'like', $like));
            });
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status === 'locked' && Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            $query->whereHas('profile', fn (Builder $p) => $p->where('catalogue_mapping_locked', true));
        } elseif (in_array($status, ['mapped', 'proposed', 'manual_review', 'unmapped'], true)) {
            $ids = $this->professionalIdsForAuditStatus($status);
            $query->whereIn('id', $ids === [] ? [-1] : $ids);
        }

        if ($categorySlug = trim((string) ($filters['category'] ?? ''))) {
            $category = ExpertCategory::query()->where('slug', $categorySlug)->first();
            if ($category) {
                $query->whereHas('profile', fn (Builder $p) => $p->where('expert_category_id', $category->id));
            }
        }

        $paginator = $query->paginate($perPage)->withQueryString();

        return $paginator->through(fn (Professional $p) => $this->auditProfessional($p));
    }

    /**
     * @return array<string, mixed>
     */
    public function auditProfessional(Professional $professional): array
    {
        $professional->loadMissing(['profile.expertCategory', 'professionalServices.service', 'professionalServices.subServices']);
        $profile = $professional->profile;
        $ps = $this->access->canonicalProfessionalService($professional);
        $linkedService = $ps?->service;
        $beforeCategory = $this->canonicalHubSlug($profile?->expertCategory?->slug);
        $beforeSubSlugs = $ps?->subServices->pluck('slug')->filter()->values()->all() ?? [];
        $proposed = $this->proposeRuleMatch($professional);

        $status = 'unmapped';
        if ($this->isMappingLocked($professional) && $beforeCategory) {
            $status = 'mapped';
        } elseif ($professional->expertMappingReview && in_array($professional->expertMappingReview->status, ['pending', 'skipped'], true)) {
            $status = 'manual_review';
        } elseif ($beforeCategory && $this->registry->professionalLinkIsSemanticallyConsistent($professional)) {
            $status = 'mapped';
        } elseif (($proposed['manual_review'] ?? false) || ($proposed['confidence'] ?? '') === 'low') {
            $status = 'manual_review';
        } elseif ($proposed['category_slug'] ?? null) {
            $status = 'proposed';
        }

        return [
            'professional_id' => $professional->id,
            'name' => $professional->name,
            'email' => $professional->email,
            'specialization' => $profile?->specialization,
            'qualifications' => $profile?->education,
            'linked_service' => $linkedService?->name ?? $ps?->service_name,
            'before' => [
                'category_slug' => $beforeCategory,
                'category_label' => $profile?->expertCategory?->name,
                'subcategory_slugs' => $beforeSubSlugs,
                'consultation_service_id' => $profile?->consultation_service_id,
            ],
            'after' => [
                'category_slug' => $proposed['category_slug'] ?? null,
                'category_label' => $this->categoryLabelForSlug($proposed['category_slug'] ?? null),
                'subcategory_slugs' => $proposed['sub_slugs'] ?? [],
            ],
            'reason' => $proposed['reason'] ?? ($status === 'mapped' ? 'Current mapping is consistent' : 'No deterministic catalogue rule'),
            'confidence' => $proposed['confidence'] ?? ($status === 'mapped' ? 'locked' : 'none'),
            'manual_review' => (bool) ($proposed['manual_review'] ?? false),
            'mapping_locked' => $this->isMappingLocked($professional),
            'review_status' => $professional->expertMappingReview?->status,
            'status' => $status,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildDryRunReport(): array
    {
        $rows = [];
        Professional::query()
            ->with(['profile', 'professionalServices.service', 'professionalServices.subServices', 'expertMappingReview'])
            ->orderBy('id')
            ->chunk(100, function ($chunk) use (&$rows) {
                foreach ($chunk as $professional) {
                    $rows[] = $this->auditProfessional($professional);
                }
            });

        return $rows;
    }

    /**
     * @param  list<int>  $professionalIds
     * @return array{applied: int, skipped: int, details: list<array<string, mixed>>}
     */
    public function bulkApplyHighConfidence(array $professionalIds, bool $respectLock = true): array
    {
        $applied = 0;
        $skipped = 0;
        $details = [];

        foreach ($professionalIds as $id) {
            $professional = Professional::with(['profile', 'professionalServices'])->find($id);
            if (! $professional) {
                continue;
            }
            if ($respectLock && $this->isMappingLocked($professional)) {
                $skipped++;
                continue;
            }
            $audit = $this->auditProfessional($professional);
            if (($audit['confidence'] ?? '') !== 'high' || ($audit['manual_review'] ?? false)) {
                $this->queueManualReview($professional, $audit);
                $skipped++;
                continue;
            }
            if ($this->applyMapping(
                $professional,
                (string) $audit['after']['category_slug'],
                $audit['after']['subcategory_slugs'] ?? [],
                null,
                true
            )) {
                $applied++;
                $details[] = ['professional_id' => $id, 'action' => 'applied'];
            } else {
                $skipped++;
            }
        }

        return compact('applied', 'skipped', 'details');
    }

    public function applyMapping(
        Professional $professional,
        string $categorySlug,
        array $subSlugs = [],
        ?int $consultationServiceId = null,
        bool $lock = true
    ): bool {
        $hubSlug = $this->canonicalHubSlug($categorySlug) ?? $categorySlug;
        $category = $this->resolveExpertCategoryForHubSlug($hubSlug);
        if (! $category) {
            return false;
        }

        $allowedOfferingIds = $this->allowedConsultationServiceIdsForHub($hubSlug);
        if ($allowedOfferingIds === []) {
            return false;
        }

        $service = null;
        if ($consultationServiceId) {
            $service = Service::query()->bookable()->find($consultationServiceId);
        } else {
            $existingLinkId = (int) ($this->access->canonicalProfessionalService($professional)?->service_id ?? 0);
            if ($existingLinkId > 0 && in_array($existingLinkId, $allowedOfferingIds, true)) {
                $service = Service::query()->bookable()->find($existingLinkId);
            }
        }
        if (! $service) {
            $service = $this->categoryCatalog->primaryBookableOfferingForHub($hubSlug)
                ?? $this->resolveConsultationServiceForCategory($hubSlug);
        }
        if (! $service || ! $this->consultationServiceAllowedForHub($service, $hubSlug)) {
            return false;
        }

        $hub = $this->categoryCatalog->findBySlug($hubSlug);
        $subIds = $this->subIdsForSlugs($subSlugs, (int) ($hub?->id ?? $service->id));

        DB::transaction(function () use ($professional, $category, $service, $subIds, $lock) {
            $profile = $professional->profile;
            if ($profile) {
                $profile->expert_category_id = $category->id;
                $profile->consultation_service_id = $service->id;
                if (Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
                    $profile->catalogue_mapping_locked = $lock;
                }
                if (trim((string) $profile->specialization) === '') {
                    $profile->specialization = $service->name;
                }
                $profile->save();
            }

            $ps = $this->access->canonicalProfessionalService($professional);
            if ($ps) {
                $ps->update([
                    'service_id' => $service->id,
                    'service_name' => $service->name,
                ]);
                $ps->subServices()->sync($subIds);
            } else {
                $ps = ProfessionalService::create([
                    'professional_id' => $professional->id,
                    'service_id' => $service->id,
                    'service_name' => $service->name,
                    'category' => $service->name,
                    'duration' => 60,
                    'description' => 'Online session service',
                    'features' => ['online'],
                ]);
                $ps->subServices()->sync($subIds);
            }

            ExpertMappingReview::query()->where('professional_id', $professional->id)->update([
                'status' => 'resolved',
                'admin_notes' => 'Catalogue mapping applied via admin',
            ]);
        });

        ExpertCategory::clearCaches();

        return true;
    }

    public function removeMapping(Professional $professional, bool $unlock = true): void
    {
        DB::transaction(function () use ($professional, $unlock) {
            if ($professional->profile) {
                $professional->profile->expert_category_id = null;
                $professional->profile->consultation_service_id = null;
                if ($unlock && Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
                    $professional->profile->catalogue_mapping_locked = false;
                }
                $professional->profile->save();
            }
            foreach ($professional->professionalServices as $ps) {
                $ps->subServices()->detach();
            }
        });

        $professional->refresh();
        $professional->load(['profile', 'professionalServices.service', 'professionalServices.subServices', 'expertMappingReview']);
        $audit = $this->auditProfessional($professional);
        $audit['reason'] = 'Catalogue mapping removed in admin (historical service link preserved)';
        $audit['manual_review'] = true;
        $this->queueManualReview($professional, $audit);

        ExpertCategory::clearCaches();
    }

    /**
     * Subcategories for a canonical hub slug (45 catalogue subs).
     *
     * @return Collection<int, SubService>
     */
    public function catalogueSubcategoriesForHub(string $hubSlug): Collection
    {
        $hub = Service::query()->where('slug', $hubSlug)->first();
        if (! $hub) {
            return collect();
        }

        return SubService::query()
            ->where('service_id', $hub->id)
            ->where('status', 1)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    public function hubOptions(): array
    {
        return collect(YuktiOneServiceCatalogue::categories())
            ->map(fn (array $c) => ['slug' => $c['slug'], 'name' => $c['name']])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function proposeRuleMatch(Professional $professional): array
    {
        $rules = YuktiOneCatalogueProfessionalMapping::rules();
        $ps = $professional->professionalServices->first();
        $service = $ps?->service;
        $class = $service ? $this->consultationCatalogue->classifyService($service) : ['key' => null];
        $offeringKey = $class['key'] ?? null;
        $serviceSlug = Str::lower((string) ($service?->slug ?? ''));
        $serviceName = Str::lower((string) ($ps?->service_name ?? ''));
        $spec = Str::lower((string) ($professional->profile?->specialization ?? ''));
        $subSlugs = $ps?->subServices->pluck('slug')->map(fn ($s) => Str::lower((string) $s))->all() ?? [];

        foreach ($rules as $rule) {
            if (! $this->ruleMatches($rule, $offeringKey, $serviceSlug, $serviceName, $spec, $subSlugs)) {
                continue;
            }

            $manual = (bool) ($rule['manual_review'] ?? false);
            $confidence = $manual ? 'low' : $this->confidenceForRule($rule, $offeringKey, $serviceSlug);

            return [
                'category_slug' => $this->canonicalHubSlug($rule['category_slug'] ?? null),
                'sub_slugs' => $rule['sub_slugs'] ?? [],
                'reason' => $rule['label'] ?? 'Catalogue rule match',
                'confidence' => $confidence,
                'manual_review' => $manual || empty($rule['category_slug']),
            ];
        }

        $resolved = $this->registry->resolveConsultationServiceDeterministic((string) ($professional->profile?->specialization ?? ''));
        if ($resolved?->expertCategory) {
            return [
                'category_slug' => $this->canonicalHubSlug($resolved->expertCategory->slug),
                'sub_slugs' => [],
                'reason' => 'Deterministic specialization → consultation offering',
                'confidence' => 'medium',
                'manual_review' => false,
            ];
        }

        return [
            'category_slug' => null,
            'sub_slugs' => [],
            'reason' => 'No catalogue rule matched',
            'confidence' => 'none',
            'manual_review' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  list<string>  $subSlugs
     */
    private function ruleMatches(array $rule, ?string $offeringKey, string $serviceSlug, string $serviceName, string $spec, array $subSlugs): bool
    {
        if (! empty($rule['offering_keys']) && $offeringKey && in_array($offeringKey, $rule['offering_keys'], true)) {
            return true;
        }
        foreach ($rule['service_slugs'] ?? [] as $needle) {
            if ($serviceSlug === Str::lower($needle)) {
                return true;
            }
        }
        foreach ($rule['old_sub_slugs'] ?? [] as $needle) {
            if (in_array(Str::lower($needle), $subSlugs, true)) {
                return true;
            }
        }
        if (! empty($rule['offering_keys']) || ! empty($rule['service_slugs']) || ! empty($rule['old_sub_slugs'])) {
            return false;
        }
        foreach ($rule['specialization_needles'] ?? [] as $needle) {
            if ($spec !== '' && str_contains($spec, Str::lower($needle))) {
                return true;
            }
        }
        foreach ($rule['service_names'] ?? [] as $needle) {
            if ($serviceName !== '' && str_contains($serviceName, Str::lower($needle))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function confidenceForRule(array $rule, ?string $offeringKey, string $serviceSlug): string
    {
        if ($offeringKey && in_array($offeringKey, $rule['offering_keys'] ?? [], true)) {
            return 'high';
        }
        if ($serviceSlug !== '' && in_array($serviceSlug, array_map(fn ($s) => Str::lower($s), $rule['service_slugs'] ?? []), true)) {
            return 'high';
        }
        if (! empty($rule['old_sub_slugs'])) {
            return 'high';
        }

        return 'medium';
    }

    /**
     * @return list<int>
     */
    private function allowedConsultationServiceIdsForHub(string $hubSlug): array
    {
        $hubSlug = $this->canonicalHubSlug($hubSlug) ?? $hubSlug;
        $ids = $this->registry->bookableServiceIdsForSlug($hubSlug);
        if ($ids !== []) {
            return $ids;
        }

        return $this->categoryCatalog->bookableServiceIdsForHub($hubSlug);
    }

    private function consultationServiceAllowedForHub(Service $service, string $hubSlug): bool
    {
        if ($this->consultationCatalogue->classifyService($service)['role'] !== 'consultation_offering') {
            return false;
        }

        return in_array((int) $service->id, $this->allowedConsultationServiceIdsForHub($hubSlug), true);
    }

    private function resolveConsultationServiceForCategory(string $categorySlug): ?Service
    {
        $ids = $this->allowedConsultationServiceIdsForHub($categorySlug);
        if ($ids === []) {
            return null;
        }

        return Service::query()->bookable()->whereIn('id', $ids)->orderBy('id')->first();
    }

    /**
     * @param  list<string>  $subSlugs
     * @return list<int>
     */
    private function subIdsForSlugs(array $subSlugs, int $hubServiceId): array
    {
        if ($subSlugs === []) {
            return [];
        }

        return SubService::query()
            ->where('service_id', $hubServiceId)
            ->whereIn('slug', $subSlugs)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function canonicalHubSlug(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }
        $normalized = $this->registry->normalizeSlug($slug);
        if ($normalized !== '') {
            $slug = $normalized;
        }
        $canonical = $this->categoryCatalog->canonicalizeSlug($slug)
            ?? $this->categoryCatalog->publicHubSlug($slug);

        return $canonical ?: $slug;
    }

    /**
     * Resolve legacy expert_categories row for a catalogue hub slug (pre–full catalogue sync).
     */
    private function resolveExpertCategoryForHubSlug(string $hubSlug): ?ExpertCategory
    {
        $direct = $this->registry->findBySlug($hubSlug);
        if ($direct) {
            return $direct;
        }

        $legacy = ExploreCatalog::normalizeToolsSlugToHub($hubSlug);
        if ($legacy !== '') {
            return $this->registry->findBySlug($legacy);
        }

        return null;
    }

    private function categoryLabelForSlug(?string $slug): ?string
    {
        if (! $slug) {
            return null;
        }
        foreach (YuktiOneServiceCatalogue::categories() as $cat) {
            if ($cat['slug'] === $slug) {
                return $cat['name'];
            }
        }

        return ExpertCategory::query()->where('slug', $slug)->value('name');
    }

    private function isMappingLocked(Professional $professional): bool
    {
        if (! Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            return false;
        }

        return (bool) $professional->profile?->catalogue_mapping_locked;
    }

    /**
     * @param  array<string, mixed>  $audit
     */
    private function queueManualReview(Professional $professional, array $audit): void
    {
        if (! Schema::hasTable('expert_mapping_reviews')) {
            return;
        }
        $category = ExpertCategory::query()->where('slug', $audit['after']['category_slug'] ?? '')->first();
        $conflict = match ($audit['status'] ?? '') {
            'proposed' => 'Rule-based mapping proposed — confirm or edit',
            'unmapped' => 'No catalogue mapping — assign category and subs',
            default => $audit['manual_review'] ? 'Requires manual catalogue mapping' : 'Low confidence auto-map',
        };

        ExpertMappingReview::query()->updateOrCreate(
            ['professional_id' => $professional->id],
            [
                'status' => 'pending',
                'existing_specialization' => $professional->profile?->specialization,
                'existing_service_id' => $this->access->canonicalProfessionalService($professional)?->service_id,
                'proposed_category_id' => $category?->id,
                'proposed_service_id' => null,
                'evidence' => $audit['reason'] ?? 'catalogue_mapping',
                'conflict_reason' => $conflict,
            ]
        );
    }
}