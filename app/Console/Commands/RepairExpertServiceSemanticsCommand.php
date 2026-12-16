<?php

namespace App\Console\Commands;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\Service;
use App\Services\ExpertCategoryRegistry;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair Experts service → category links using names/slugs after the ID-based migration.
 *
 * Default is dry-run. Apply requires --apply --confirm=REPAIR-EXPERT-SERVICE-SEMANTICS
 * Does not rename/delete/create services, activate inactive rows, or rewrite professional_services.
 */
class RepairExpertServiceSemanticsCommand extends Command
{
    public const APPLY_CONFIRMATION = 'REPAIR-EXPERT-SERVICE-SEMANTICS';

    protected $signature = 'experts:repair-service-semantics
        {--apply : Apply the proposed service-row repairs}
        {--confirm= : Must equal REPAIR-EXPERT-SERVICE-SEMANTICS when applying}
        {--queue-reviews : Upsert semantic professional mismatches into expert_mapping_reviews}
        {--revert-hub-bookable : Also propose clearing is_bookable on Explore hub rows wrongly marked bookable}';

    protected $description = 'Dry-run/apply semantic repair of Experts consultation service mappings';

    public function handle(ExpertConsultationCatalogue $catalogue, ExpertCategoryRegistry $registry): int
    {
        if (! Schema::hasTable('expert_categories') || ! Schema::hasColumn('services', 'is_bookable')) {
            $this->error('Experts schema is not present. Run the additive Experts migrations first.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        if ($apply && (string) $this->option('confirm') !== self::APPLY_CONFIRMATION) {
            $this->error('Refusing to apply. Re-run with --apply --confirm='.self::APPLY_CONFIRMATION);

            return self::FAILURE;
        }

        $categories = ExpertCategory::query()->get()->keyBy('slug');
        $services = Service::query()->orderBy('id')->get();
        $linkedCounts = DB::table('professional_services')
            ->select('service_id', DB::raw('COUNT(*) as c'))
            ->groupBy('service_id')
            ->pluck('c', 'service_id');

        $servicePlans = [];
        foreach ($services as $service) {
            $class = $catalogue->classifyService($service);
            $linked = (int) ($linkedCounts[$service->id] ?? 0);
            $plan = [
                'service_id' => $service->id,
                'name' => $service->name,
                'slug' => $service->slug,
                'status' => $service->status,
                'role' => $class['role'],
                'linked_professionals' => $linked,
                'current_bookable' => (int) $service->is_bookable,
                'current_category_id' => $service->expert_category_id,
                'action' => 'none',
                'proposed_bookable' => (int) $service->is_bookable,
                'proposed_category_id' => $service->expert_category_id,
                'reason' => '',
            ];

            if ($class['role'] === 'consultation_offering') {
                $category = $categories->get($class['category']);
                if (! $category) {
                    $plan['action'] = 'manual_review';
                    $plan['reason'] = 'Expected expert category slug '.$class['category'].' is missing';
                } elseif ($service->status !== 'active') {
                    $plan['action'] = 'manual_review';
                    $plan['reason'] = 'Consultation offering is inactive — will not auto-activate';
                    $plan['proposed_category_id'] = $category->id;
                } else {
                    $needsBookable = ! $service->is_bookable;
                    $needsCategory = (int) $service->expert_category_id !== (int) $category->id;
                    if ($needsBookable || $needsCategory) {
                        $plan['action'] = 'repair_consultation_offering';
                        $plan['proposed_bookable'] = 1;
                        $plan['proposed_category_id'] = $category->id;
                        $plan['reason'] = 'Match consultation offering by name/slug to '.$class['category'];
                    } else {
                        $plan['reason'] = 'Consultation offering already semantically aligned';
                    }
                }
            } elseif ($class['role'] === 'explore_hub') {
                $wronglyBookable = (bool) $service->is_bookable || $service->expert_category_id;
                if ($wronglyBookable && $this->option('revert-hub-bookable')) {
                    $plan['action'] = 'revert_explore_hub_bookable';
                    $plan['proposed_bookable'] = 0;
                    $plan['proposed_category_id'] = null;
                    $plan['reason'] = 'Explore hub must not be a consultation booking service'
                        .($linked > 0 ? '; '.$linked.' professional link(s) stay on manual review' : '');
                } elseif ($wronglyBookable) {
                    $plan['action'] = 'manual_review';
                    $plan['reason'] = 'Explore hub is marked bookable/categorized. Re-run with --revert-hub-bookable after reviewing professional links.';
                } else {
                    $plan['reason'] = 'Explore hub correctly not bookable';
                }
            } elseif ($service->is_bookable || $service->expert_category_id) {
                $plan['action'] = 'manual_review';
                $plan['reason'] = 'Unknown service is bookable or categorized — ID-based migration may have tagged the wrong row';
            }

            $servicePlans[] = $plan;
        }

        $this->table(
            ['ID', 'Name', 'Role', 'Linked', 'Action', 'Bookable now→new', 'Category now→new', 'Reason'],
            collect($servicePlans)->map(fn ($p) => [
                $p['service_id'],
                $p['name'],
                $p['role'],
                $p['linked_professionals'],
                $p['action'],
                $p['current_bookable'].'→'.$p['proposed_bookable'],
                ($p['current_category_id'] ?? 'null').'→'.($p['proposed_category_id'] ?? 'null'),
                mb_strimwidth($p['reason'], 0, 56, '…'),
            ])->all()
        );

        $professionals = Professional::query()
            ->with(['profile', 'professionalServices.service'])
            ->where('status', 'accepted')
            ->where('active', true)
            ->orderBy('id')
            ->get();

        $reviewPlans = [];
        foreach ($professionals as $professional) {
            $ps = $professional->professionalServices->first();
            $service = $ps?->service;
            $reason = $catalogue->familiesConflict(
                (string) ($professional->profile?->specialization ?? ''),
                $service,
                $ps?->service_name
            );
            if (! $ps) {
                $reason = $reason ?: 'No professional_services row';
            }
            if ($reason) {
                $resolved = $registry->resolveConsultationServiceDeterministic((string) ($professional->profile?->specialization ?? ''));
                $reviewPlans[] = [
                    'professional_id' => $professional->id,
                    'specialization' => (string) ($professional->profile?->specialization ?? ''),
                    'linked_service_id' => $service?->id,
                    'linked_service_name' => $service?->name,
                    'proposed_service_id' => $resolved?->id,
                    'proposed_service_name' => $resolved?->name,
                    'reason' => $reason,
                ];
            }
        }

        $this->newLine();
        $this->info('Professional semantic mismatches (never auto-rewritten): '.count($reviewPlans));
        if ($reviewPlans !== []) {
            $this->table(
                ['Pro', 'Specialization', 'Linked', 'Proposed consultation', 'Reason'],
                collect($reviewPlans)->map(fn ($r) => [
                    $r['professional_id'],
                    mb_strimwidth($r['specialization'], 0, 28, '…'),
                    ($r['linked_service_id'] ?? '—').' '.($r['linked_service_name'] ?? ''),
                    ($r['proposed_service_id'] ?? '—').' '.($r['proposed_service_name'] ?? ''),
                    mb_strimwidth($r['reason'], 0, 52, '…'),
                ])->all()
            );
        }

        $applyable = collect($servicePlans)->whereIn('action', ['repair_consultation_offering', 'revert_explore_hub_bookable']);
        $this->newLine();
        $this->info('Service repair actions: '.$applyable->count().' applyable, '
            .collect($servicePlans)->where('action', 'manual_review')->count().' manual review.');

        if (! $apply) {
            $this->comment('Dry run only. No database writes. Apply with --apply --confirm='.self::APPLY_CONFIRMATION);

            return self::SUCCESS;
        }

        DB::transaction(function () use ($applyable, $reviewPlans) {
            foreach ($applyable as $plan) {
                Service::query()->whereKey($plan['service_id'])->update([
                    'is_bookable' => (bool) $plan['proposed_bookable'],
                    'expert_category_id' => $plan['proposed_category_id'],
                    'updated_at' => now(),
                ]);
            }

            if ($this->option('queue-reviews')) {
                foreach ($reviewPlans as $review) {
                    ExpertMappingReview::query()->updateOrCreate(
                        ['professional_id' => $review['professional_id']],
                        [
                            'status' => 'pending',
                            'existing_specialization' => $review['specialization'] !== '' ? $review['specialization'] : null,
                            'existing_service_id' => $review['linked_service_id'],
                            'proposed_service_id' => $review['proposed_service_id'],
                            'proposed_category_id' => null,
                            'evidence' => 'semantic_specialization_vs_linked_service',
                            'conflict_reason' => mb_substr($review['reason'], 0, 500),
                        ]
                    );
                }
            }
        });

        ExpertCategory::clearCaches();
        Service::clearCatalogCaches();
        $this->info('Applied '.$applyable->count().' service semantic repair(s). Professional links were not rewritten.');

        return self::SUCCESS;
    }
}
