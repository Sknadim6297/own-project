<?php

namespace App\Console\Commands;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Services\ExpertCategoryRegistry;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Preview and optionally apply deterministic expert category reconciliations.
 *
 * Deterministic means specialization, stored service_name, and live services.name
 * all identify the same consultation offering. Explore hubs and ID coincidences
 * are conflicts, never backfill_profile candidates.
 */
class ReconcileExpertMappingsCommand extends Command
{
    protected $signature = 'experts:reconcile-mappings
        {--apply : Apply only deterministic unambiguous backfills}
        {--queue-reviews : Upsert unresolved rows into expert_mapping_reviews}';

    protected $description = 'Preview/apply safe expert category ↔ service reconciliations';

    public function handle(ExpertCategoryRegistry $registry, ExpertConsultationCatalogue $catalogue): int
    {
        $professionals = Professional::query()
            ->with(['profile', 'professionalServices.service'])
            ->where('status', 'accepted')
            ->where('active', true)
            ->orderBy('id')
            ->get();

        $rows = [];
        $applyable = [];

        foreach ($professionals as $professional) {
            $profile = $professional->profile;
            $ps = app(\App\Support\Experts\ExpertConsultationAccess::class)->canonicalProfessionalService($professional);
            $linked = $ps?->service;
            $specialization = trim((string) ($profile?->specialization ?? ''));
            $resolved = $specialization !== ''
                ? $registry->resolveConsultationServiceDeterministic($specialization)
                : null;
            $linkedClass = $linked ? $catalogue->classifyService($linked) : ['role' => 'none', 'key' => null];
            $semanticConflict = $catalogue->familiesConflict($specialization, $linked, $ps?->service_name);

            $conflict = null;
            $proposedCategory = null;
            $proposedService = null;
            $evidence = null;
            $status = 'ok';

            if ($semanticConflict) {
                $status = 'conflict';
                $conflict = $semanticConflict;
                $proposedService = $resolved;
                $proposedCategory = $resolved?->expertCategory;
                $evidence = 'semantic_specialization_vs_linked_service';
            } elseif ($linked && $linkedClass['role'] === 'consultation_offering' && $resolved && (int) $linked->id === (int) $resolved->id) {
                $status = 'linked';
                $proposedService = $linked;
                $proposedCategory = $linked->expertCategory;
                $evidence = 'semantic_consultation_link';
                if (
                    $profile
                    && $linked->is_bookable
                    && $linked->expert_category_id
                    && (! $profile->expert_category_id || ! $profile->consultation_service_id)
                ) {
                    $status = 'backfill_profile';
                    $applyable[] = [
                        'type' => 'profile_columns',
                        'professional_id' => $professional->id,
                        'service_id' => $linked->id,
                        'category_id' => $linked->expert_category_id,
                    ];
                } elseif ($profile && (! $linked->is_bookable || ! $linked->expert_category_id)) {
                    $status = 'unresolved';
                    $conflict = 'Linked consultation offering is not yet bookable/categorized — run experts:repair-service-semantics first';
                    $evidence = 'service_semantics_unrepaired';
                }
            } elseif (! $linked && $resolved) {
                $status = 'backfill_service';
                $proposedService = $resolved;
                $proposedCategory = $resolved->expertCategory;
                $evidence = 'exact_or_alias_specialization_match';
                if ($resolved->status === 'active') {
                    $applyable[] = [
                        'type' => 'create_service_link',
                        'professional_id' => $professional->id,
                        'service_id' => $resolved->id,
                        'category_id' => $resolved->expert_category_id,
                        'specialization' => $specialization,
                    ];
                } else {
                    $status = 'unresolved';
                    $conflict = 'Matched consultation offering is inactive — will not auto-link';
                    $evidence = 'inactive_consultation_offering';
                }
            } elseif (! $linked && $specialization !== '') {
                $status = 'unresolved';
                $conflict = 'No unique consultation offering for specialization';
                $evidence = 'free_text_or_ambiguous';
            } elseif (! $linked) {
                $status = 'unresolved';
                $conflict = 'No specialization and no service link';
            } else {
                $status = 'unresolved';
                $conflict = 'Linked service is not a verified consultation offering for this specialization';
                $evidence = 'non_deterministic_link';
                $proposedService = $resolved;
                $proposedCategory = $resolved?->expertCategory;
            }

            $rows[] = [
                'id' => $professional->id,
                'specialization' => $specialization !== '' ? $specialization : '—',
                'linked' => $linked?->name ?? '—',
                'proposed_category' => $proposedCategory?->name ?? '—',
                'proposed_service' => $proposedService?->name ?? '—',
                'status' => $status,
                'conflict' => $conflict ?? '',
                'evidence' => $evidence ?? '',
            ];

            if ($this->option('queue-reviews') && in_array($status, ['conflict', 'unresolved'], true)) {
                ExpertMappingReview::query()->updateOrCreate(
                    ['professional_id' => $professional->id],
                    [
                        'status' => 'pending',
                        'existing_specialization' => $specialization !== '' ? $specialization : null,
                        'existing_service_id' => $linked?->id,
                        'proposed_category_id' => $proposedCategory?->id,
                        'proposed_service_id' => $proposedService?->id,
                        'evidence' => $evidence,
                        'conflict_reason' => $conflict,
                    ]
                );
            }
        }

        $this->table(
            ['ID', 'Specialization', 'Linked', 'Proposed category', 'Proposed service', 'Status', 'Conflict', 'Evidence'],
            collect($rows)->map(fn ($r) => [
                $r['id'],
                mb_strimwidth($r['specialization'], 0, 40, '…'),
                $r['linked'],
                $r['proposed_category'],
                $r['proposed_service'],
                $r['status'],
                mb_strimwidth($r['conflict'], 0, 48, '…'),
                $r['evidence'],
            ])->all()
        );

        $counts = collect($rows)->countBy('status');
        $this->newLine();
        $this->info('Summary: '.$counts->map(fn ($n, $k) => "{$k}={$n}")->implode(', '));
        $this->info('Deterministic apply candidates: '.count($applyable));

        if (! $this->option('apply')) {
            $this->comment('Dry run only. Re-run with --apply to backfill deterministic rows. Conflicts are never auto-applied.');

            return self::SUCCESS;
        }

        $applied = 0;
        foreach ($applyable as $item) {
            DB::transaction(function () use ($item, &$applied, $catalogue) {
                $professional = Professional::with(['profile', 'professionalServices.service'])->find($item['professional_id']);
                if (! $professional?->profile) {
                    return;
                }

                if ($item['type'] === 'profile_columns') {
                    $linked = $professional->professionalServices->first()?->service;
                    if (! $linked || (int) $linked->id !== (int) $item['service_id']) {
                        return;
                    }
                    if ($catalogue->familiesConflict((string) $professional->profile->specialization, $linked, $professional->professionalServices->first()?->service_name)) {
                        return;
                    }
                    $professional->profile->expert_category_id = $item['category_id'];
                    $professional->profile->consultation_service_id = $item['service_id'];
                    $professional->profile->save();
                    $applied++;

                    return;
                }

                if ($item['type'] === 'create_service_link') {
                    if (ProfessionalService::query()->where('professional_id', $professional->id)->exists()) {
                        return;
                    }
                    $service = Service::query()->whereKey($item['service_id'])->first();
                    if (! $service || $catalogue->classifyService($service)['role'] !== 'consultation_offering') {
                        return;
                    }
                    ProfessionalService::create([
                        'professional_id' => $professional->id,
                        'service_id' => $service->id,
                        'service_name' => $service->name,
                        'category' => $service->name,
                        'duration' => 60,
                        'description' => 'Online session service',
                        'features' => ['online'],
                    ]);
                    $professional->profile->expert_category_id = $service->expert_category_id;
                    $professional->profile->consultation_service_id = $service->id;
                    if (trim((string) $professional->profile->specialization) === '') {
                        $professional->profile->specialization = $service->name;
                    }
                    $professional->profile->save();
                    $applied++;
                }
            });
        }

        ExpertCategory::clearCaches();
        $this->info("Applied {$applied} deterministic backfill(s). Conflicts left for admin review.");

        return self::SUCCESS;
    }
}
