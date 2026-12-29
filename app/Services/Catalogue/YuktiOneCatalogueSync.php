<?php

namespace App\Services\Catalogue;

use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Models\SubService;
use App\Support\Catalogue\YuktiOneCatalogueProfessionalMapping;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class YuktiOneCatalogueSync
{
    public function __construct(
        private ExpertConsultationCatalogue $consultationCatalogue = new ExpertConsultationCatalogue,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preCheck(): array
    {
        $issues = [];
        if (! Schema::hasTable('services')) {
            $issues[] = 'Missing services table.';
        }
        if (! Schema::hasTable('sub_services')) {
            $issues[] = 'Missing sub_services table.';
        }
        if (! Schema::hasColumn('services', 'slug')) {
            $issues[] = 'services.slug column required.';
        }
        if (! Schema::hasColumn('services', 'booking_mode')) {
            $issues[] = 'Run migration 2026_12_29_120000_add_yuktione_catalogue_fields before apply.';
        }

        $expectedSubs = collect(YuktiOneServiceCatalogue::categories())->sum(fn ($c) => count($c['subcategories']));

        return [
            'catalogue_version' => YuktiOneServiceCatalogue::VERSION,
            'categories_expected' => count(YuktiOneServiceCatalogue::categories()),
            'subcategories_expected' => $expectedSubs,
            'services_count' => Schema::hasTable('services') ? (int) DB::table('services')->count() : 0,
            'sub_services_count' => Schema::hasTable('sub_services') ? (int) DB::table('sub_services')->count() : 0,
            'professionals_count' => Schema::hasTable('professionals') ? (int) DB::table('professionals')->count() : 0,
            'issues' => $issues,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function plan(): array
    {
        $hubActions = [];
        $subActions = [];
        foreach (YuktiOneServiceCatalogue::categories() as $category) {
            $existing = Service::query()->where('slug', $category['slug'])->first();
            $hubActions[] = [
                'slug' => $category['slug'],
                'name' => $category['name'],
                'booking_mode' => $category['booking_mode'],
                'action' => $existing ? 'update' : 'insert',
                'service_id' => $existing?->id,
            ];
            foreach ($category['subcategories'] as $sub) {
                $parentId = $existing?->id;
                $subRow = SubService::query()->where('slug', $sub['slug'])->first();
                $subActions[] = [
                    'slug' => $sub['slug'],
                    'name' => $sub['name'],
                    'whatsapp_code' => $sub['whatsapp_code'],
                    'parent_slug' => $category['slug'],
                    'parent_id' => $parentId,
                    'sub_id' => $subRow?->id,
                    'action' => $subRow ? 'update' : 'insert',
                    'reparent' => $subRow && $parentId && (int) $subRow->service_id !== (int) $parentId,
                ];
            }
        }

        $retire = [];
        foreach (YuktiOneServiceCatalogue::LEGACY_HUB_SLUGS_TO_RETIRE as $legacySlug) {
            $row = Service::query()->where('slug', $legacySlug)->first();
            if ($row) {
                $retire[] = ['slug' => $legacySlug, 'id' => $row->id, 'action' => 'deactivate_homepage'];
            }
        }

        $mapping = $this->planProfessionalMapping();

        return [
            'hubs' => $hubActions,
            'subcategories' => $subActions,
            'legacy_hubs' => $retire,
            'professionals' => $mapping,
        ];
    }

    /**
     * @return array{mapped: list<array<string, mixed>>, unmapped: list<array<string, mixed>>}
     */
    public function planProfessionalMapping(): array
    {
        if (! Schema::hasTable('professionals')) {
            return ['mapped' => [], 'unmapped' => []];
        }

        $mapped = [];
        $unmapped = [];
        Professional::query()
            ->with(['profile', 'professionalServices.service', 'professionalServices.subServices'])
            ->orderBy('id')
            ->chunk(100, function ($chunk) use (&$mapped, &$unmapped) {
                foreach ($chunk as $professional) {
                    $audit = app(ProfessionalCatalogueMappingService::class)->auditProfessional($professional);
                    if (($audit['status'] ?? '') === 'mapped' && ($audit['mapping_locked'] ?? false)) {
                        $mapped[] = [
                            'professional_id' => $professional->id,
                            'rule' => 'locked_manual',
                            'target_category_slug' => $audit['before']['category_slug'],
                            'target_sub_slugs' => $audit['before']['subcategory_slugs'] ?? [],
                            'manual_review' => false,
                            'skipped' => true,
                        ];

                        continue;
                    }
                    if (($audit['after']['category_slug'] ?? null) === null || ($audit['manual_review'] ?? false)) {
                        $unmapped[] = [
                            'professional_id' => $professional->id,
                            'name' => $professional->name,
                            'specialization' => $professional->profile?->specialization,
                            'service' => $professional->professionalServices->first()?->service_name,
                            'reason' => $audit['reason'] ?? null,
                            'manual_review' => (bool) ($audit['manual_review'] ?? true),
                        ];

                        continue;
                    }
                    $mapped[] = [
                        'professional_id' => $professional->id,
                        'rule' => $audit['reason'],
                        'target_category_slug' => $audit['after']['category_slug'],
                        'target_sub_slugs' => $audit['after']['subcategory_slugs'] ?? [],
                        'manual_review' => false,
                        'before' => $audit['before'],
                        'after' => $audit['after'],
                    ];
                }
            });

        return ['mapped' => $mapped, 'unmapped' => $unmapped];
    }

    public function apply(bool $mapProfessionals = true): array
    {
        $report = ['applied_at' => now()->toIso8601String(), 'hubs' => [], 'subs' => [], 'legacy' => [], 'experts' => []];

        DB::transaction(function () use ($mapProfessionals, &$report) {
            foreach (YuktiOneServiceCatalogue::categories() as $category) {
                $hub = $this->upsertHub($category);
                $report['hubs'][] = ['id' => $hub->id, 'slug' => $hub->slug, 'name' => $hub->name];
                $expert = $this->upsertExpertCategory($category);
                $report['experts'][] = ['id' => $expert?->id, 'slug' => $expert?->slug];

                foreach ($category['subcategories'] as $sub) {
                    $row = $this->upsertSubcategory($hub, $sub);
                    $report['subs'][] = ['id' => $row->id, 'slug' => $row->slug, 'service_id' => $row->service_id];
                }
            }

            foreach (YuktiOneServiceCatalogue::LEGACY_HUB_SLUGS_TO_RETIRE as $legacySlug) {
                $updated = Service::query()->where('slug', $legacySlug)->update([
                    'show_on_homepage' => false,
                    'updated_at' => now(),
                ]);
                if ($updated) {
                    $report['legacy'][] = ['slug' => $legacySlug, 'action' => 'homepage_off'];
                }
            }

            $this->deactivateLegacyExpertCategories();
            $report['consultation_offerings_activated'] = $this->ensureHubConsultationOfferingsActive();
            if ($mapProfessionals) {
                $report['professional_mapping'] = $this->applyProfessionalMapping();
            }
        });

        Service::clearCatalogCaches();
        ExpertCategory::clearCaches();

        return $report;
    }

    /**
     * @param  array<string, mixed>  $category
     */
    private function upsertHub(array $category): Service
    {
        $aliases = array_keys(array_filter(
            YuktiOneServiceCatalogue::legacyHubSlugAliases(),
            fn ($target) => $target === $category['slug']
        ));
        $existing = Service::query()->where('slug', $category['slug'])->first();
        if (! $existing && $aliases !== []) {
            $existing = Service::query()->whereIn('slug', $aliases)->orderBy('id')->first();
        }

        $payload = [
            'name' => $category['name'],
            'slug' => $category['slug'],
            'booking_mode' => $category['booking_mode'],
            'show_on_homepage' => true,
            'show_in_explore_tools' => false,
            'is_bookable' => false,
            'status' => 'active',
            'display_order' => $category['order'],
            'updated_at' => now(),
        ];

        if ($existing) {
            if ($existing->slug !== $category['slug']) {
                $payload['slug'] = $category['slug'];
            }
            $existing->fill($payload);
            $existing->save();

            return $existing;
        }

        return Service::query()->create($payload + ['created_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $category
     */
    private function upsertExpertCategory(array $category): ?ExpertCategory
    {
        if (! Schema::hasTable('expert_categories')) {
            return null;
        }

        $row = ExpertCategory::query()->where('slug', $category['slug'])->first();
        $payload = [
            'name' => $category['name'],
            'slug' => $category['slug'],
            'display_order' => $category['order'],
            'is_active' => true,
            'show_on_customer' => true,
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('expert_categories', 'booking_mode')) {
            $payload['booking_mode'] = $category['booking_mode'];
        }

        if ($row) {
            $row->fill($payload);
            $row->save();

            return $row;
        }

        return ExpertCategory::query()->create($payload + ['hide_when_empty' => true, 'created_at' => now()]);
    }

    /**
     * @return array<string, int>
     */
    private function ensureHubConsultationOfferingsActive(): array
    {
        $counts = [];
        $catalog = app(\App\Services\CategoryCatalog::class);
        foreach (\App\Services\CategoryCatalog::catalogueHubSlugs() as $hubSlug) {
            $counts[$hubSlug] = $catalog->ensureActiveConsultationOfferingsForHub($hubSlug);
        }

        return $counts;
    }

    private function deactivateLegacyExpertCategories(): void
    {
        if (! Schema::hasTable('expert_categories')) {
            return;
        }
        $keep = collect(YuktiOneServiceCatalogue::categories())->pluck('slug');
        ExpertCategory::query()
            ->whereNotIn('slug', $keep)
            ->update(['is_active' => false, 'show_on_customer' => false, 'updated_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $sub
     */
    private function upsertSubcategory(Service $hub, array $sub): SubService
    {
        $row = SubService::query()->where('slug', $sub['slug'])->first();
        $payload = [
            'service_id' => $hub->id,
            'name' => $sub['name'],
            'slug' => $sub['slug'],
            'whatsapp_code' => $sub['whatsapp_code'],
            'display_order' => $sub['order'],
            'status' => 1,
            'updated_at' => now(),
        ];

        if ($row) {
            $row->fill($payload);
            $row->save();

            return $row;
        }

        return SubService::query()->create($payload + ['created_at' => now()]);
    }

    /**
     * @return array{mapped: int, unmapped: int, details: list<array<string, mixed>>}
     */
    private function applyProfessionalMapping(): array
    {
        $plan = $this->planProfessionalMapping();
        $details = [];
        $expertIdsBySlug = Schema::hasTable('expert_categories')
            ? ExpertCategory::query()->whereIn('slug', collect(YuktiOneServiceCatalogue::categories())->pluck('slug'))->pluck('id', 'slug')
            : collect();
        $subsBySlug = SubService::query()->pluck('id', 'slug');

        foreach ($plan['mapped'] as $item) {
            $professional = Professional::query()->with('profile', 'professionalServices')->find($item['professional_id']);
            if (! $professional) {
                continue;
            }
            if (Schema::hasColumn('profiles', 'catalogue_mapping_locked') && $professional->profile?->catalogue_mapping_locked) {
                continue;
            }
            if (! empty($item['manual_review'])) {
                continue;
            }
            $categorySlug = $item['target_category_slug'];
            if ($professional->profile && $expertIdsBySlug->has($categorySlug)) {
                $professional->profile->expert_category_id = $expertIdsBySlug[$categorySlug];
                $professional->profile->save();
            }
            $ps = $professional->professionalServices->first();
            if ($ps && $item['target_sub_slugs'] !== []) {
                $ids = collect($item['target_sub_slugs'])->map(fn ($s) => $subsBySlug[$s] ?? null)->filter()->values()->all();
                if ($ids !== []) {
                    $ps->subServices()->syncWithoutDetaching($ids);
                }
            }
            $details[] = $item;
        }

        return [
            'mapped' => count($plan['mapped']),
            'unmapped' => count($plan['unmapped']),
            'unmapped_rows' => $plan['unmapped'],
            'details' => $details,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return array<string, mixed>|null
     */
    private function matchProfessionalRule(Professional $professional, array $rules): ?array
    {
        $ps = $professional->professionalServices->first();
        $service = $ps?->service;
        $class = $service ? $this->consultationCatalogue->classifyService($service) : ['key' => null];
        $offeringKey = $class['key'] ?? null;
        $serviceSlug = Str::lower((string) ($service?->slug ?? ''));
        $serviceName = Str::lower((string) ($ps?->service_name ?? ''));
        $spec = Str::lower((string) ($professional->profile?->specialization ?? ''));
        $subSlugs = $ps?->subServices->pluck('slug')->map(fn ($s) => Str::lower((string) $s))->all() ?? [];

        foreach ($rules as $rule) {
            if ($this->ruleMatches($rule, $offeringKey, $serviceSlug, $serviceName, $spec, $subSlugs)) {
                return $rule;
            }
        }

        return null;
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
        foreach ($rule['service_names'] ?? [] as $needle) {
            if ($serviceName !== '' && str_contains($serviceName, Str::lower($needle))) {
                return true;
            }
        }
        foreach ($rule['specialization_needles'] ?? [] as $needle) {
            if ($spec !== '' && str_contains($spec, Str::lower($needle))) {
                return true;
            }
        }
        foreach ($rule['old_sub_slugs'] ?? [] as $needle) {
            if (in_array(Str::lower($needle), $subSlugs, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function postCheck(): array
    {
        $canonicalSlugs = collect(YuktiOneServiceCatalogue::categories())->pluck('slug');
        $hubs = Service::query()->whereIn('slug', $canonicalSlugs)->get(['id', 'slug', 'name', 'booking_mode', 'show_on_homepage']);
        $subs = SubService::query()->whereIn('slug', collect(YuktiOneServiceCatalogue::categories())->flatMap(fn ($c) => collect($c['subcategories'])->pluck('slug')))->count();

        return [
            'hubs_present' => $hubs->count(),
            'hubs_expected' => $canonicalSlugs->count(),
            'subcategories_present' => $subs,
            'subcategories_expected' => collect(YuktiOneServiceCatalogue::categories())->sum(fn ($c) => count($c['subcategories'])),
            'hubs' => $hubs,
            'missing_hub_slugs' => $canonicalSlugs->diff($hubs->pluck('slug'))->values()->all(),
        ];
    }
}