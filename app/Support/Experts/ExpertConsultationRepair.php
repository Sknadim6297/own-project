<?php

namespace App\Support\Experts;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phased Experts consultation repair planner.
 *
 * Matching uses professional ownership, historical names, live service semantics
 * and sub-service relationships. Numeric production IDs are never business rules.
 */
class ExpertConsultationRepair
{
    public const PHASES = ['A', 'B', 'C', 'D', 'E'];

    public const CONFIRMATIONS = [
        'A' => 'RESTORE-EXPERT-PHASE-A',
        'B' => 'RESTORE-EXPERT-PHASE-B',
        'C' => 'RESTORE-EXPERT-PHASE-C',
        'D' => 'RESTORE-EXPERT-PHASE-D',
        'E' => 'RESTORE-EXPERT-PHASE-E',
    ];

    public function __construct(
        private readonly ExpertConsultationCatalogue $catalogue,
        private readonly ExpertConsultationAccess $access,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function plan(?string $phase = null): array
    {
        $services = Service::query()->orderBy('id')->get();
        $categories = Schema::hasTable('expert_categories')
            ? ExpertCategory::query()->get()->keyBy('slug')
            : collect();

        $all = [
            'A' => $this->planPhaseA($services, $categories),
            'B' => $this->planPhaseB($services),
            'C' => $this->planPhaseC($services),
            'D' => $this->planPhaseD($services),
            'E' => $this->planPhaseE($services),
        ];

        if ($phase === null) {
            return $all;
        }

        return $all[$phase] ?? [];
    }

    /**
     * @return list<string>
     */
    public function preconditionFailures(string $phase): array
    {
        $failures = [];
        if (! Schema::hasTable('services') || ! Schema::hasTable('professional_services')) {
            $failures[] = 'Required Experts tables are missing.';
        }
        if (! Schema::hasTable('expert_categories') || ! Schema::hasColumn('services', 'is_bookable')) {
            $failures[] = 'Experts schema (expert_categories / services.is_bookable) is not present.';
        }

        $services = Service::query()->orderBy('id')->get();

        if (in_array($phase, ['B', 'C', 'D', 'E'], true)) {
            $missing = [];
            foreach (ExpertConsultationCatalogue::CONSULTATION_OFFERINGS as $offering) {
                if (! $this->catalogue->findConsultationService($services, $offering['key'])) {
                    $missing[] = $offering['key'];
                }
            }
            if ($missing !== []) {
                $failures[] = 'Phase A consultation offerings are missing: '.implode(', ', $missing);
            }
        }

        if ($phase === 'D') {
            $remaining = $this->deterministicHubLinks($services);
            if ($remaining !== []) {
                $failures[] = 'Phase B must relink deterministic professional_services rows before hubs are unbooked. Remaining PS IDs: '.implode(', ', $remaining);
            }
        }

        if ($phase === 'C') {
            $astrologers = $this->catalogue->findConsultationService($services, 'astrologers');
            if (! $astrologers) {
                $failures[] = 'consult-astrologers consultation offering is required before restoring Astrology sub-services.';
            }
        }

        return $failures;
    }

    public function apply(string $phase): void
    {
        $failures = $this->preconditionFailures($phase);
        if ($failures !== []) {
            throw new \RuntimeException(implode(' ', $failures));
        }

        DB::transaction(function () use ($phase) {
            match ($phase) {
                'A' => $this->applyPhaseA(),
                'B' => $this->applyPhaseB(),
                'C' => $this->applyPhaseC(),
                'D' => $this->applyPhaseD(),
                'E' => $this->applyPhaseE(),
                default => throw new \InvalidArgumentException('Unknown repair phase '.$phase),
            };
        });

        ExpertCategory::clearCaches();
        Service::clearCatalogCaches();
    }

    /**
     * @param  Collection<int, Service>  $services
     * @param  Collection<string, ExpertCategory>  $categories
     * @return array<string, mixed>
     */
    private function planPhaseA(Collection $services, Collection $categories): array
    {
        $plans = [];
        foreach (ExpertConsultationCatalogue::CONSULTATION_OFFERINGS as $offering) {
            $existing = $this->catalogue->findConsultationService($services, $offering['key']);
            $category = $categories->get($offering['category']);
            $slug = $this->catalogue->canonicalConsultationSlug($offering['key']);
            $slugOwner = $services->first(fn (Service $service) => $service->slug === $slug);

            if ($existing) {
                $plans[] = [
                    'action' => 'reuse',
                    'key' => $offering['key'],
                    'name' => $existing->name,
                    'slug' => $existing->slug,
                    'service_id' => $existing->id,
                    'category' => $offering['category'],
                    'category_id' => $category?->id,
                    'reason' => 'Verified consultation offering already exists',
                ];
                continue;
            }

            if (! $category) {
                $plans[] = [
                    'action' => 'manual_review',
                    'key' => $offering['key'],
                    'name' => $this->catalogue->canonicalConsultationName($offering['key']),
                    'slug' => $slug,
                    'service_id' => null,
                    'category' => $offering['category'],
                    'category_id' => null,
                    'reason' => 'Expert category slug missing',
                ];
                continue;
            }

            if ($slugOwner) {
                $plans[] = [
                    'action' => 'manual_review',
                    'key' => $offering['key'],
                    'name' => $this->catalogue->canonicalConsultationName($offering['key']),
                    'slug' => $slug,
                    'service_id' => null,
                    'category' => $offering['category'],
                    'category_id' => $category->id,
                    'reason' => 'Canonical consultation slug already used by '.$slugOwner->name,
                ];
                continue;
            }

            $plans[] = [
                'action' => 'create',
                'key' => $offering['key'],
                'name' => $this->catalogue->canonicalConsultationName($offering['key']),
                'slug' => $slug,
                'service_id' => null,
                'category' => $offering['category'],
                'category_id' => $category->id,
                'reason' => 'Create consultation row beside preserved Explore hub IDs',
            ];
        }

        return [
            'phase' => 'A',
            'title' => 'Create or reuse verified consultation catalogue records',
            'plans' => $plans,
            'writes' => 'services consultation rows only; Explore hub IDs/names/slugs/URLs unchanged',
        ];
    }

    /**
     * @param  Collection<int, Service>  $services
     * @return array<string, mixed>
     */
    private function planPhaseB(Collection $services): array
    {
        $psRows = ProfessionalService::query()->with('service')->orderBy('id')->get();
        $dupCounts = $psRows->groupBy('professional_id')->map->count();
        $profiles = Schema::hasTable('profiles')
            ? DB::table('profiles')->get()->keyBy('professional_id')
            : collect();

        $relinkPlans = [];
        foreach ($psRows as $ps) {
            $profile = $profiles->get($ps->professional_id);
            $storedKey = $this->catalogue->offeringKeyForStoredName($ps->service_name);
            $specKey = $this->catalogue->offeringKeyForSpecialization($profile->specialization ?? null);
            $linked = $services->firstWhere('id', $ps->service_id);
            $linkedClass = $linked ? $this->catalogue->classifyService($linked) : ['role' => 'unknown', 'key' => null];
            $action = 'relink';
            $reason = 'Relink by historical service_name; keep professional_services.id';

            if (! $storedKey && ! $specKey) {
                $action = 'manual_review';
                $reason = 'Neither service_name nor specialization maps to a consultation offering';
            } elseif ($storedKey && $specKey && $storedKey !== $specKey) {
                $action = 'manual_review';
                $reason = 'service_name maps to '.$storedKey.' but specialization maps to '.$specKey;
            } elseif (($dupCounts[$ps->professional_id] ?? 0) > 1) {
                $action = 'relink_keep_duplicate';
                $reason = 'Duplicate professional_services rows preserved; relink this row only';
            }

            $targetKey = $storedKey ?: $specKey;
            if ($action !== 'manual_review' && $linkedClass['role'] === 'consultation_offering' && $linkedClass['key'] === $targetKey) {
                $action = 'already_linked';
                $reason = 'Already linked to the verified consultation offering';
            }

            $target = $targetKey ? $this->catalogue->findConsultationService($services, $targetKey) : null;
            $relinkPlans[] = [
                'ps_id' => $ps->id,
                'professional_id' => $ps->professional_id,
                'service_name' => $ps->service_name,
                'specialization' => $profile->specialization ?? null,
                'current_service_id' => $ps->service_id,
                'current_live_name' => $linked?->name,
                'target_key' => $targetKey,
                'target_service_id' => $target?->id,
                'action' => $action,
                'reason' => $reason,
                'duplicate_count' => (int) ($dupCounts[$ps->professional_id] ?? 1),
            ];
        }

        return [
            'phase' => 'B',
            'title' => 'Repair professional consultation relationships and deterministic rate associations',
            'relink' => $relinkPlans,
            'rates' => $this->planRates($services, $relinkPlans),
            'availability' => $this->inspectAvailability(),
            'duplicates' => $this->duplicateReport(),
            'writes' => 'professional_services.service_id, rates.service_id, profile consultation columns; availability untouched; NULL professional_service_id left NULL',
        ];
    }

    /**
     * @param  Collection<int, Service>  $services
     * @return array<string, mixed>
     */
    private function planPhaseC(Collection $services): array
    {
        if (! Schema::hasTable('sub_services')) {
            return [
                'phase' => 'C',
                'title' => 'Restore consultation sub-service associations',
                'plans' => [],
                'writes' => 'none — sub_services table missing',
            ];
        }

        $plans = [];
        $rows = DB::table('sub_services')->orderBy('id')->get();
        foreach ($rows as $row) {
            $class = $this->catalogue->classifySubService($row);
            $parent = $services->firstWhere('id', $row->service_id);
            $parentClass = $parent ? $this->catalogue->classifyService($parent) : ['role' => 'unknown', 'key' => null, 'category' => null];
            $refs = $this->subServiceReferences((int) $row->id, (int) $row->service_id);
            $target = $class['offering'] ? $this->catalogue->findConsultationService($services, $class['offering']) : null;

            $action = 'preserve';
            $reason = 'Not a known consultation child offering';

            if ($class['key']) {
                if ($parentClass['role'] === 'consultation_offering' && $parentClass['key'] === $class['offering']) {
                    $action = 'reuse';
                    $reason = 'Already associated with the consultation offering; ID preserved';
                } elseif ($parentClass['role'] === 'explore_hub' && $parentClass['category'] === $class['category']) {
                    $action = 'reparent';
                    $reason = 'Move existing sub-service ID from related Explore hub to '.$class['offering'].'; do not duplicate';
                } elseif ($parentClass['role'] === 'explore_hub') {
                    $action = 'manual_review';
                    $reason = 'Consultation child offering is attached to an unrelated Explore hub';
                } else {
                    $action = 'manual_review';
                    $reason = 'Consultation child offering parent is neither the consultation offering nor the related hub';
                }
            }

            $plans[] = [
                'sub_service_id' => $row->id,
                'name' => $row->name,
                'slug' => $row->slug ?? null,
                'current_service_id' => $row->service_id,
                'current_parent' => $parent?->name,
                'parent_role' => $parentClass['role'],
                'offering_key' => $class['offering'],
                'target_service_id' => $target?->id,
                'action' => $action,
                'reason' => $reason,
                'references' => $refs,
            ];
        }

        return [
            'phase' => 'C',
            'title' => 'Restore consultation sub-service associations',
            'plans' => $plans,
            'writes' => 'sub_services.service_id for verified consultation children only; IDs, bookings, professional pivots unchanged',
        ];
    }

    /**
     * @param  Collection<int, Service>  $services
     * @return array<string, mixed>
     */
    private function planPhaseD(Collection $services): array
    {
        $plans = [];
        foreach ($services as $service) {
            $class = $this->catalogue->classifyService($service);
            if ($class['role'] !== 'explore_hub') {
                continue;
            }
            $needs = (bool) $service->is_bookable || $service->expert_category_id;
            $plans[] = [
                'id' => $service->id,
                'name' => $service->name,
                'slug' => $service->slug,
                'bookable_now' => (int) $service->is_bookable,
                'category_now' => $service->expert_category_id,
                'action' => $needs ? 'unbook_hub' : 'already_hub',
                'reason' => $needs
                    ? 'Explore Tools hub must not remain a consultation booking/category row'
                    : 'Hub already unbooked and uncategorized',
            ];
        }

        return [
            'phase' => 'D',
            'title' => 'Remove incorrect bookable flags and category assignments from Explore Tools hubs',
            'plans' => $plans,
            'writes' => 'services.is_bookable and expert_category_id on Explore hubs only; IDs, slugs, Tools URLs preserved',
        ];
    }

    /**
     * @param  Collection<int, Service>  $services
     * @return array<string, mixed>
     */
    private function planPhaseE(Collection $services): array
    {
        $phaseB = $this->planPhaseB($services);
        $ambiguousRates = collect($phaseB['rates'])->where('action', 'manual_review')->values()->all();
        $ambiguousLinks = collect($phaseB['relink'])->where('action', 'manual_review')->values()->all();

        $professionals = Professional::query()
            ->with(['profile', 'professionalServices.service'])
            ->orderBy('id')
            ->get();

        $remaining = [];
        foreach ($professionals as $professional) {
            $keys = $this->access->professionalOfferingKeys($professional);
            $canonical = $this->access->canonicalProfessionalService($professional);
            $linked = $canonical?->service;
            $linkedClass = $linked ? $this->catalogue->classifyService($linked) : ['role' => 'unknown', 'key' => null];
            $status = 'ok';
            $reason = 'Linked to a consultation offering';

            if ($professional->professionalServices->isEmpty()) {
                $status = 'manual_review';
                $reason = 'No professional_services row';
            } elseif (count($keys) > 1) {
                $status = 'manual_review';
                $reason = 'Conflicting offering evidence: '.implode(', ', $keys);
            } elseif ($linkedClass['role'] !== 'consultation_offering') {
                $status = 'manual_review';
                $reason = 'Still linked to '.($linked?->name ?? 'missing service').' after consultation restore';
            } elseif ($keys !== [] && $linkedClass['key'] && ! in_array($linkedClass['key'], $keys, true)) {
                $status = 'manual_review';
                $reason = 'Linked consultation offering does not match historical evidence';
            }

            if ($status === 'manual_review') {
                $proposedKey = count($keys) === 1 ? $keys[0] : null;
                $proposed = $proposedKey ? $this->catalogue->findConsultationService($services, $proposedKey) : null;
                $remaining[] = [
                    'professional_id' => $professional->id,
                    'specialization' => $professional->profile?->specialization,
                    'linked' => $linked?->name,
                    'proposed_service_id' => $proposed?->id,
                    'proposed_category_id' => $proposed?->expert_category_id,
                    'status' => $status,
                    'reason' => $reason,
                ];
            }
        }

        return [
            'phase' => 'E',
            'title' => 'Reconcile remaining professional mappings and queue ambiguous cases for admin review',
            'remaining' => $remaining,
            'ambiguous_links' => $ambiguousLinks,
            'ambiguous_rates' => $ambiguousRates,
            'writes' => 'expert_mapping_reviews only; no automatic rewrite of ambiguous rows',
        ];
    }

    private function applyPhaseA(): void
    {
        $plan = $this->planPhaseA(
            Service::query()->orderBy('id')->get(),
            ExpertCategory::query()->get()->keyBy('slug')
        );

        foreach ($plan['plans'] as $item) {
            if ($item['action'] === 'reuse' && $item['service_id']) {
                Service::query()->whereKey($item['service_id'])->update([
                    'is_bookable' => true,
                    'expert_category_id' => $item['category_id'],
                    'show_in_explore_tools' => false,
                    'show_on_homepage' => false,
                    'updated_at' => now(),
                ]);
                continue;
            }
            if ($item['action'] !== 'create') {
                continue;
            }
            DB::table('services')->insert([
                'name' => $item['name'],
                'slug' => $item['slug'],
                'status' => 'active',
                'display_order' => 100,
                'show_on_homepage' => false,
                'show_in_explore_tools' => false,
                'is_bookable' => true,
                'expert_category_id' => $item['category_id'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function applyPhaseB(): void
    {
        $services = Service::query()->orderBy('id')->get();
        $plan = $this->planPhaseB($services);

        foreach ($plan['relink'] as $item) {
            if (! in_array($item['action'], ['relink', 'relink_keep_duplicate'], true) || ! $item['target_key']) {
                continue;
            }
            $target = $this->catalogue->findConsultationService($services, $item['target_key']);
            if (! $target) {
                continue;
            }
            DB::table('professional_services')->where('id', $item['ps_id'])->update([
                'service_id' => $target->id,
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('rates') && Schema::hasColumn('rates', 'service_id')) {
            foreach ($plan['rates'] as $rate) {
                if ($rate['action'] !== 'update_service_id' || ! $rate['target_service_id']) {
                    continue;
                }
                DB::table('rates')->where('id', $rate['rate_id'])->update([
                    'service_id' => $rate['target_service_id'],
                ]);
            }
        }

        $byProfessional = collect($plan['relink'])->groupBy('professional_id');
        foreach ($byProfessional as $professionalId => $rows) {
            $actions = $rows->pluck('action')->unique();
            if ($actions->contains('manual_review')) {
                continue;
            }
            $keys = $rows->pluck('target_key')->filter()->unique();
            if ($keys->count() !== 1) {
                continue;
            }
            $target = $this->catalogue->findConsultationService(Service::query()->orderBy('id')->get(), (string) $keys->first());
            if (! $target) {
                continue;
            }
            DB::table('profiles')->where('professional_id', $professionalId)->update([
                'expert_category_id' => $target->expert_category_id,
                'consultation_service_id' => $target->id,
                'updated_at' => now(),
            ]);
        }
    }

    private function applyPhaseC(): void
    {
        $plan = $this->planPhaseC(Service::query()->orderBy('id')->get());
        foreach ($plan['plans'] as $item) {
            if ($item['action'] !== 'reparent' || ! $item['target_service_id']) {
                continue;
            }
            DB::table('sub_services')->where('id', $item['sub_service_id'])->update([
                'service_id' => $item['target_service_id'],
                'updated_at' => now(),
            ]);
        }
    }

    private function applyPhaseD(): void
    {
        $plan = $this->planPhaseD(Service::query()->orderBy('id')->get());
        foreach ($plan['plans'] as $item) {
            if ($item['action'] !== 'unbook_hub') {
                continue;
            }
            DB::table('services')->where('id', $item['id'])->update([
                'is_bookable' => false,
                'expert_category_id' => null,
                'updated_at' => now(),
            ]);
        }
    }

    private function applyPhaseE(): void
    {
        if (! Schema::hasTable('expert_mapping_reviews')) {
            return;
        }

        $plan = $this->planPhaseE(Service::query()->orderBy('id')->get());
        foreach ($plan['remaining'] as $item) {
            ExpertMappingReview::query()->updateOrCreate(
                ['professional_id' => $item['professional_id']],
                [
                    'status' => 'pending',
                    'existing_specialization' => $item['specialization'],
                    'existing_service_id' => ProfessionalService::query()->where('professional_id', $item['professional_id'])->value('service_id'),
                    'proposed_category_id' => $item['proposed_category_id'],
                    'proposed_service_id' => $item['proposed_service_id'],
                    'evidence' => 'phase_e_remaining_mapping',
                    'conflict_reason' => mb_substr((string) $item['reason'], 0, 500),
                ]
            );
        }
    }

    /**
     * @param  Collection<int, Service>  $services
     * @param  list<array<string, mixed>>  $relinkPlans
     * @return list<array<string, mixed>>
     */
    private function planRates(Collection $services, array $relinkPlans): array
    {
        if (! Schema::hasTable('rates')) {
            return [];
        }

        $relinkByPs = collect($relinkPlans)->keyBy('ps_id');
        $relinkByPro = collect($relinkPlans)->groupBy('professional_id');
        $profiles = Schema::hasTable('profiles')
            ? DB::table('profiles')->get()->keyBy('professional_id')
            : collect();
        $psRows = ProfessionalService::query()->with('service')->get()->keyBy('id');
        $subs = Schema::hasTable('sub_services')
            ? DB::table('sub_services')->get()->keyBy('id')
            : collect();

        $plans = [];
        foreach (DB::table('rates')->orderBy('id')->get() as $rate) {
            $professionalId = (int) $rate->professional_id;
            $profile = $profiles->get($professionalId);
            $ownedLinks = $relinkByPro->get($professionalId, collect());
            $linkedPs = $rate->professional_service_id ? $psRows->get($rate->professional_service_id) : null;
            $currentService = isset($rate->service_id) ? $services->firstWhere('id', $rate->service_id) : null;
            $sub = ($rate->sub_service_id ?? null) ? $subs->get($rate->sub_service_id) : null;
            $subClass = $sub ? $this->catalogue->classifySubService($sub) : ['offering' => null];

            $evidence = [];
            if ($linkedPs) {
                if ((int) $linkedPs->professional_id !== $professionalId) {
                    $plans[] = $this->ratePlan($rate, 'manual_review', null, 'Rate professional_service_id belongs to another professional');
                    continue;
                }
                $stored = $this->catalogue->offeringKeyForStoredName($linkedPs->service_name);
                if ($stored) {
                    $evidence[] = $stored;
                }
                $relink = $relinkByPs->get($linkedPs->id);
                if ($relink && $relink['target_key']) {
                    $evidence[] = $relink['target_key'];
                }
            }

            $ownedKeys = $ownedLinks
                ->pluck('target_key')
                ->filter()
                ->unique()
                ->values();
            if ($ownedKeys->count() === 1) {
                $evidence[] = $ownedKeys->first();
            }

            $specKey = $this->catalogue->offeringKeyForSpecialization($profile->specialization ?? null);
            if ($specKey) {
                $evidence[] = $specKey;
            }

            if ($currentService) {
                $currentClass = $this->catalogue->classifyService($currentService);
                if ($currentClass['role'] === 'consultation_offering' && $currentClass['key']) {
                    $evidence[] = $currentClass['key'];
                }
            }

            if ($subClass['offering']) {
                $evidence[] = $subClass['offering'];
            }

            $unique = array_values(array_unique(array_filter($evidence)));
            if ($unique === []) {
                $plans[] = $this->ratePlan($rate, 'manual_review', null, 'No deterministic consultation evidence for this rate');
                continue;
            }
            if (count($unique) > 1) {
                $plans[] = $this->ratePlan($rate, 'manual_review', null, 'Conflicting rate evidence: '.implode(', ', $unique));
                continue;
            }

            $targetKey = $unique[0];
            if ($ownedKeys->count() > 1 && ! in_array($targetKey, $ownedKeys->all(), true)) {
                $plans[] = $this->ratePlan($rate, 'manual_review', null, 'Professional has multiple consultation offerings');
                continue;
            }
            if ($ownedKeys->count() > 1 && ! $linkedPs) {
                $plans[] = $this->ratePlan($rate, 'manual_review', null, 'NULL professional_service_id rate cannot be assigned while the professional has multiple offerings');
                continue;
            }

            $target = $this->catalogue->findConsultationService($services, $targetKey);
            $already = $target && isset($rate->service_id) && (int) $rate->service_id === (int) $target->id;
            $plans[] = $this->ratePlan(
                $rate,
                $already ? 'already_associated' : 'update_service_id',
                $target?->id,
                $already
                    ? 'Rate already points at the consultation offering'
                    : 'Set rates.service_id from professional ownership and historical consultation evidence; keep rate ID, price, duration and NULL professional_service_id',
                $targetKey
            );
        }

        return $plans;
    }

    /**
     * @return array<string, mixed>
     */
    private function ratePlan(object $rate, string $action, ?int $targetServiceId, string $reason, ?string $targetKey = null): array
    {
        return [
            'rate_id' => $rate->id,
            'professional_id' => $rate->professional_id,
            'professional_service_id' => $rate->professional_service_id ?? null,
            'current_service_id' => $rate->service_id ?? null,
            'sub_service_id' => $rate->sub_service_id ?? null,
            'session_type' => $rate->session_type ?? null,
            'final_rate' => $rate->final_rate ?? null,
            'target_key' => $targetKey,
            'target_service_id' => $targetServiceId,
            'action' => $action,
            'reason' => $reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectAvailability(): array
    {
        if (! Schema::hasTable('availabilities')) {
            return ['total' => 0, 'null_professional_service_id' => 0, 'null_sub_service_id' => 0, 'note' => 'availabilities table missing'];
        }

        $query = DB::table('availabilities');
        $nullPs = Schema::hasColumn('availabilities', 'professional_service_id')
            ? (clone $query)->whereNull('professional_service_id')->count()
            : 0;
        $nullSub = Schema::hasColumn('availabilities', 'sub_service_id')
            ? (clone $query)->whereNull('sub_service_id')->count()
            : 0;

        return [
            'total' => DB::table('availabilities')->count(),
            'null_professional_service_id' => $nullPs,
            'null_sub_service_id' => $nullSub,
            'note' => 'Availability rows are preserved. Professional-level NULL relationships remain professional-level.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function duplicateReport(): array
    {
        $dups = DB::table('professional_services')
            ->select('professional_id', DB::raw('COUNT(*) as c'))
            ->groupBy('professional_id')
            ->having('c', '>', 1)
            ->orderBy('professional_id')
            ->get();

        $report = [];
        foreach ($dups as $dup) {
            $rows = DB::table('professional_services')->where('professional_id', $dup->professional_id)->orderBy('id')->get();
            foreach ($rows as $row) {
                $report[] = [
                    'professional_id' => $dup->professional_id,
                    'ps_id' => $row->id,
                    'service_id' => $row->service_id,
                    'service_name' => $row->service_name,
                    'linked_rates' => Schema::hasTable('rates')
                        ? DB::table('rates')->where('professional_service_id', $row->id)->count()
                        : 0,
                    'null_rates' => Schema::hasTable('rates')
                        ? DB::table('rates')->where('professional_id', $dup->professional_id)->whereNull('professional_service_id')->count()
                        : 0,
                ];
            }
        }

        return $report;
    }

    /**
     * @return array<string, int>
     */
    private function subServiceReferences(int $subServiceId, int $parentServiceId): array
    {
        $count = function (string $table, string $column) use ($subServiceId): int {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                return 0;
            }

            return (int) DB::table($table)->where($column, $subServiceId)->count();
        };

        return [
            'professional_links' => $count('prof_service_sub_services', 'sub_service_id'),
            'rates' => $count('rates', 'sub_service_id'),
            'availabilities' => $count('availabilities', 'sub_service_id'),
            'bookings' => $count('bookings', 'sub_service_id'),
            'payments' => $this->paymentReferencesForSubService($subServiceId),
            'category_boxes' => $this->categoryBoxReferences($parentServiceId, $subServiceId),
        ];
    }

    private function categoryBoxReferences(int $parentServiceId, int $subServiceId): int
    {
        $total = 0;
        if (Schema::hasTable('sub_categories') && Schema::hasColumn('sub_categories', 'service_id')) {
            $total += (int) DB::table('sub_categories')->where('service_id', $parentServiceId)->count();
        }
        if (Schema::hasTable('sub_categories') && Schema::hasColumn('sub_categories', 'sub_service_id')) {
            $total += (int) DB::table('sub_categories')->where('sub_service_id', $subServiceId)->count();
        }
        if (Schema::hasTable('category_boxes') && Schema::hasColumn('category_boxes', 'service_id')) {
            $total += (int) DB::table('category_boxes')->where('service_id', $parentServiceId)->count();
        }

        return $total;
    }

    private function paymentReferencesForSubService(int $subServiceId): int
    {
        if (! Schema::hasTable('bookings') || ! Schema::hasColumn('bookings', 'sub_service_id')) {
            return 0;
        }

        $bookingIds = DB::table('bookings')->where('sub_service_id', $subServiceId)->pluck('id');
        if ($bookingIds->isEmpty()) {
            return 0;
        }

        foreach (['payments', 'payment_failure_logs'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'booking_id')) {
                return (int) DB::table($table)->whereIn('booking_id', $bookingIds)->count();
            }
        }

        if (Schema::hasColumn('bookings', 'payment_id')) {
            return (int) DB::table('bookings')
                ->where('sub_service_id', $subServiceId)
                ->whereNotNull('payment_id')
                ->count();
        }

        return 0;
    }

    /**
     * @param  Collection<int, Service>  $services
     * @return list<int>
     */
    private function deterministicHubLinks(Collection $services): array
    {
        $ids = [];
        $profiles = Schema::hasTable('profiles')
            ? DB::table('profiles')->get()->keyBy('professional_id')
            : collect();

        foreach (ProfessionalService::query()->orderBy('id')->get() as $ps) {
            $linked = $services->firstWhere('id', $ps->service_id);
            if (! $linked || $this->catalogue->classifyService($linked)['role'] !== 'explore_hub') {
                continue;
            }
            $profile = $profiles->get($ps->professional_id);
            $stored = $this->catalogue->offeringKeyForStoredName($ps->service_name);
            $spec = $this->catalogue->offeringKeyForSpecialization($profile->specialization ?? null);
            if ($stored && (! $spec || $spec === $stored)) {
                $ids[] = (int) $ps->id;
            }
        }

        return $ids;
    }
}
