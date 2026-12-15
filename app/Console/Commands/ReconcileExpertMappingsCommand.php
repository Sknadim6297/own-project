<?php

namespace App\Console\Commands;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Services\ExpertCategoryRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Preview and optionally apply deterministic expert category reconciliations.
 *
 * Never auto-changes conflicting specialization vs service pairs (e.g. 18, 104).
 * Never invents rates/availability for unmapped professionals.
 * Manual review IDs (never guess): {@see ExpertCategoryRegistry::MANUAL_REVIEW_PROFESSIONAL_IDS}.
 */
class ReconcileExpertMappingsCommand extends Command
{
    protected $signature = 'experts:reconcile-mappings
        {--apply : Apply only deterministic unambiguous backfills}
        {--queue-reviews : Upsert unresolved rows into expert_mapping_reviews}';

    protected $description = 'Preview/apply safe expert category ↔ service reconciliations';

    public function handle(ExpertCategoryRegistry $registry): int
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
            $ps = $professional->professionalServices->first();
            $linked = $ps?->service;
            $specialization = trim((string) ($profile?->specialization ?? ''));
            $resolved = $specialization !== ''
                ? $registry->resolveBookableServiceDeterministic($specialization)
                : null;

            $conflict = null;
            $proposedCategory = null;
            $proposedService = null;
            $evidence = null;
            $status = 'ok';

            $manualReview = in_array((int) $professional->id, ExpertCategoryRegistry::MANUAL_REVIEW_PROFESSIONAL_IDS, true);

            if ($linked && $linked->is_bookable && $resolved && (int) $linked->id !== (int) $resolved->id) {
                $status = 'conflict';
                $conflict = 'Specialization resolves to '.$resolved->name.' but linked service is '.$linked->name;
                $proposedService = $resolved;
                $proposedCategory = $resolved->expertCategory;
                $evidence = 'deterministic_name_alias_vs_linked_service';
            } elseif ($linked && $linked->is_bookable) {
                $status = 'linked';
                $proposedService = $linked;
                $proposedCategory = $linked->expertCategory;
                $evidence = 'existing_professional_service';
                // Deterministic profile column backfill only (no service rewrite).
                if (
                    ! $manualReview
                    && $profile
                    && (! $profile->expert_category_id || ! $profile->consultation_service_id)
                ) {
                    $status = 'backfill_profile';
                    $applyable[] = [
                        'type' => 'profile_columns',
                        'professional_id' => $professional->id,
                        'service_id' => $linked->id,
                        'category_id' => $linked->expert_category_id,
                    ];
                }
            } elseif (! $linked && $resolved) {
                $status = 'backfill_service';
                $proposedService = $resolved;
                $proposedCategory = $resolved->expertCategory;
                $evidence = 'exact_or_alias_specialization_match';
                if (! $manualReview) {
                    $applyable[] = [
                        'type' => 'create_service_link',
                        'professional_id' => $professional->id,
                        'service_id' => $resolved->id,
                        'category_id' => $resolved->expert_category_id,
                        'specialization' => $specialization,
                    ];
                } else {
                    $status = 'unresolved';
                    $conflict = 'Manual review required — no automatic service link';
                    $evidence = 'manual_review_list';
                }
            } elseif (! $linked && $specialization !== '') {
                $status = 'unresolved';
                $conflict = 'No deterministic bookable service for specialization';
                $evidence = 'free_text_or_ambiguous';
            } elseif (! $linked) {
                $status = 'unresolved';
                $conflict = 'No specialization and no service link';
            }

            if ($manualReview && in_array($status, ['linked', 'backfill_profile', 'backfill_service', 'ok'], true)) {
                // Keep listed conflicts/unresolved; never treat reserved IDs as silently OK for apply.
                if ($status === 'linked' || $status === 'ok') {
                    $status = $conflict ? 'conflict' : 'linked';
                }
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
            if (in_array((int) $item['professional_id'], ExpertCategoryRegistry::MANUAL_REVIEW_PROFESSIONAL_IDS, true)) {
                continue;
            }
            DB::transaction(function () use ($item, &$applied) {
                $professional = Professional::with('profile')->find($item['professional_id']);
                if (! $professional?->profile) {
                    return;
                }

                if ($item['type'] === 'profile_columns') {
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
                    $service = Service::query()->bookable()->find($item['service_id']);
                    if (! $service) {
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
