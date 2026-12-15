<?php

namespace App\Services\Nutrition;

use App\Models\NutritionFood;
use App\Support\Nutrition\NutritionPublicationRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NutritionFoodBulkActionService
{
    public function __construct(
        private NutritionFoodReviewService $reviews,
        private NutritionPublicationRules $publicationRules,
    ) {
    }

    /**
     * Empty strings from admin hidden fields must not become SQL filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $filters): array
    {
        $keys = ['q', 'status', 'completeness', 'catalogue_type', 'published', 'flagged', 'batch_id', 'license'];
        $out = [];
        foreach ($keys as $key) {
            if (! array_key_exists($key, $filters)) {
                continue;
            }
            $value = $filters[$key];
            if ($value === null) {
                continue;
            }
            if (is_string($value)) {
                $value = trim($value);
                if ($value === '') {
                    continue;
                }
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filteredQuery(array $filters): Builder
    {
        $filters = $this->normalizeFilters($filters);

        return NutritionFood::query()
            ->when($filters['q'] ?? null, function ($query, $q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $q).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('brand', 'like', $like)
                        ->orWhere('variant', 'like', $like)
                        ->orWhere('alternative_names', 'like', $like)
                        ->orWhere('client_food_id', 'like', $like)
                        ->orWhere('food_group', 'like', $like);
                });
            })
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('verification_status', $s))
            ->when($filters['completeness'] ?? null, fn ($q, $c) => $q->where('nutrient_completeness', $c))
            ->when($filters['catalogue_type'] ?? null, fn ($q, $t) => $q->where('catalogue_type', $t))
            ->when($filters['published'] ?? null, function ($q, $p) {
                if ($p === '1' || $p === 1 || $p === true) {
                    $q->where('is_published', true);
                } elseif ($p === '0' || $p === 0 || $p === false) {
                    $q->where('is_published', false);
                }
            })
            ->when($filters['flagged'] ?? null, function ($q, $f) {
                if ($f === '1' || $f === 1) {
                    $q->where(function ($inner) {
                        $inner->where('is_flagged', true)
                            ->orWhere('requires_deep_fry_review', true);
                    });
                } elseif ($f === '0' || $f === 0) {
                    $q->where(function ($inner) {
                        $inner->where(function ($n) {
                            $n->where('is_flagged', false)->orWhereNull('is_flagged');
                        })->where(function ($n) {
                            $n->where('requires_deep_fry_review', false)->orWhereNull('requires_deep_fry_review');
                        });
                    });
                }
            })
            ->when($filters['batch_id'] ?? null, fn ($q, $id) => $q->where('nutrition_import_batch_id', $id))
            ->when($filters['license'] ?? null, function ($q, $license) {
                if ($license === 'odbl') {
                    $q->where(function ($inner) {
                        $inner->where('source_license', 'like', '%ODbL%')
                            ->orWhere('catalogue_type', 'packaged_off');
                    });
                } elseif ($license === 'ifct') {
                    $q->where(function ($inner) {
                        $inner->where('source_license', 'like', '%IFCT%')
                            ->orWhere('catalogue_type', 'raw_ifct_full');
                    });
                } elseif ($license === 'indb') {
                    $q->where(function ($inner) {
                        $inner->where('source_license', 'like', '%INDB%')
                            ->orWhere('catalogue_type', 'home_dish');
                    });
                } elseif ($license === 'permission_required') {
                    $q->where(function ($inner) {
                        $inner->where('source_license', 'like', '%IFCT%')
                            ->orWhere('source_license', 'like', '%INDB%')
                            ->orWhereIn('catalogue_type', ['raw_ifct_full', 'home_dish']);
                    });
                }
            });
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, NutritionFood>
     */
    public function foodsForIds(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return collect();
        }

        return NutritionFood::query()
            ->with([
                'servings',
                'plateComponents',
                'reviewEvents' => fn ($q) => $q->where('action', 'clear_licensing'),
            ])
            ->whereIn('id', $ids)
            ->get();
    }

    /**
     * Resolve target IDs for bulk actions. Filtered mode always re-queries the full match set.
     *
     * @param  list<int>|null  $ids
     * @param  array<string, mixed>  $filters
     * @return list<int>
     */
    public function resolveTargetIds(?array $ids, string $selectionMode, array $filters, bool $confirmFiltered): array
    {
        if ($selectionMode === 'filtered') {
            if (! $confirmFiltered) {
                throw new InvalidArgumentException('Confirm select-all matching filtered records before continuing.');
            }

            return $this->filteredQuery($filters)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids ?? []))));
    }

    /**
     * @param  Collection<int, NutritionFood>  $foods
     * @return array<string, mixed>
     */
    public function classifyForPublish(Collection $foods, int $sampleLimit = 40): array
    {
        $eligible = 0;
        $blocked = 0;
        $already = 0;
        $needsReview = 0;
        $needsLicensing = 0;
        $flagged = 0;
        $dataIssues = 0;
        $items = [];
        foreach ($foods as $food) {
            $eligibility = $this->publicationRules->publishEligibility($food);
            if ($food->is_published) {
                $already++;
                $bucket = 'already_published';
            } elseif ($eligibility['eligible']) {
                $eligible++;
                $bucket = 'eligible';
            } else {
                $blocked++;
                $bucket = 'blocked';
                if (! $eligibility['review_ok']) {
                    $needsReview++;
                }
                if (! $eligibility['licensing_ok']) {
                    $needsLicensing++;
                }
                if (! $eligibility['nutrition_review_ok']) {
                    $flagged++;
                }
                if (! $eligibility['data_quality_ok']) {
                    $dataIssues++;
                }
            }
            if (count($items) < $sampleLimit && $bucket !== 'already_published') {
                $items[] = [
                    'id' => (int) $food->id,
                    'name' => $food->name,
                    'bucket' => $bucket,
                    'reasons' => $eligibility['reasons'],
                    'licensing' => $this->publicationRules->licensingState($food),
                ];
            }
        }

        return [
            'total' => $foods->count(),
            'eligible' => $eligible,
            'blocked' => $blocked,
            'already_published' => $already,
            'needs_verification' => $needsReview,
            'needs_licensing' => $needsLicensing,
            'flagged' => $flagged,
            'data_issues' => $dataIssues,
            'items' => $items,
            'sample_limit' => $sampleLimit,
        ];
    }

    /**
     * @param  Collection<int, NutritionFood>  $foods
     * @return array<string, mixed>
     */
    public function classifyForSourceApproval(Collection $foods, int $sampleLimit = 40): array
    {
        $eligible = 0;
        $blocked = 0;
        $already = 0;
        $items = [];
        foreach ($foods as $food) {
            $eligibility = $this->publicationRules->sourceApprovalEligibility($food);
            if ($food->verification_status === 'source_approved' || $food->verification_status === 'verified') {
                $already++;
                $bucket = 'already_approved';
            } elseif ($eligibility['eligible']) {
                $eligible++;
                $bucket = 'eligible';
            } else {
                $blocked++;
                $bucket = 'blocked';
            }
            if (count($items) < $sampleLimit && $bucket !== 'already_approved') {
                $items[] = [
                    'id' => (int) $food->id,
                    'name' => $food->name,
                    'bucket' => $bucket,
                    'reasons' => $eligibility['reasons'],
                ];
            }
        }

        return [
            'total' => $foods->count(),
            'eligible' => $eligible,
            'blocked' => $blocked,
            'already_approved' => $already,
            'items' => $items,
            'sample_limit' => $sampleLimit,
        ];
    }

    /**
     * @param  list<int>|null  $ids
     * @param  array<string, mixed>  $filters
     * @return array{processed: int, succeeded: int, skipped: int, failed: int, messages: list<string>, classification?: array<string, mixed>, selection_count: int}
     */
    public function run(
        string $action,
        ?array $ids,
        string $selectionMode,
        array $filters,
        ?int $adminId,
        ?string $sourceBasis,
        ?string $notes,
        bool $confirmFiltered
    ): array {
        $allowed = [
            'preview_publish',
            'preview_source_approve',
            'source_approve',
            'publish',
            'unpublish',
            'needs_verification',
            'clear_licensing',
        ];
        if (! in_array($action, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported bulk action.');
        }

        // Preview may run without confirm_filtered when using explicit IDs,
        // but filtered previews still require the explicit all-matching confirmation.
        $requireConfirm = $selectionMode === 'filtered' && ! in_array($action, ['preview_publish', 'preview_source_approve'], true)
            ? $confirmFiltered
            : ($selectionMode !== 'filtered' || $confirmFiltered || in_array($action, ['preview_publish', 'preview_source_approve'], true));

        if ($selectionMode === 'filtered' && ! $confirmFiltered && ! in_array($action, ['preview_publish', 'preview_source_approve'], true)) {
            throw new InvalidArgumentException('Confirm select-all matching filtered records before continuing.');
        }

        if ($selectionMode === 'filtered' && in_array($action, ['preview_publish', 'preview_source_approve'], true) && ! $confirmFiltered) {
            throw new InvalidArgumentException('Confirm “all matching filtered records” before previewing the full filtered set.');
        }

        unset($requireConfirm);

        $filters = $this->normalizeFilters($filters);
        $ids = $this->resolveTargetIds($ids, $selectionMode, $filters, $confirmFiltered);
        $selectionCount = count($ids);

        if ($ids === []) {
            throw new InvalidArgumentException('Select at least one food record (filtered mode uses the full matching filter set, not only the current page).');
        }

        // Large filtered runs exceed typical PHP-FPM timeouts; CLI activation is preferred for 1k+.
        if ($selectionCount >= 200) {
            @set_time_limit(0);
        }

        if ($action === 'preview_publish' || $action === 'preview_source_approve') {
            $eligible = 0;
            $blocked = 0;
            $already = 0;
            $needsVerification = 0;
            $needsLicensing = 0;
            $flagged = 0;
            $dataIssues = 0;
            $items = [];
            $total = 0;
            foreach (array_chunk($ids, 200) as $chunk) {
                $foods = $this->foodsForIds($chunk);
                $classification = $action === 'preview_source_approve'
                    ? $this->classifyForSourceApproval($foods, 20)
                    : $this->classifyForPublish($foods, 20);
                $total += $classification['total'];
                $eligible += $classification['eligible'];
                $blocked += $classification['blocked'];
                $already += (int) ($classification['already_published'] ?? $classification['already_approved'] ?? 0);
                $needsVerification += (int) ($classification['needs_verification'] ?? 0);
                $needsLicensing += (int) ($classification['needs_licensing'] ?? 0);
                $flagged += (int) ($classification['flagged'] ?? 0);
                $dataIssues += (int) ($classification['data_issues'] ?? 0);
                foreach ($classification['items'] as $item) {
                    if (count($items) >= 40) {
                        break;
                    }
                    $items[] = $item;
                }
            }

            $classification = [
                'kind' => $action === 'preview_source_approve' ? 'source_approve' : 'publish',
                'selection_mode' => $selectionMode,
                'selection_count' => $selectionCount,
                'total' => $total,
                'eligible' => $eligible,
                'blocked' => $blocked,
                'already_published' => $action === 'preview_publish' ? $already : 0,
                'already_approved' => $action === 'preview_source_approve' ? $already : 0,
                'needs_verification' => $needsVerification,
                'needs_licensing' => $needsLicensing,
                'flagged' => $flagged,
                'data_issues' => $dataIssues,
                'items' => $items,
                'sample_limit' => 40,
            ];

            $messages = $action === 'preview_source_approve'
                ? [
                    "Selection: {$selectionCount} record(s) ({$selectionMode}).",
                    $eligible.' eligible for source approval (not professional verification).',
                    $blocked.' blocked by flags, data quality or review status.',
                    $already.' already source-approved or professionally verified.',
                ]
                : [
                    "Selection: {$selectionCount} record(s) ({$selectionMode}).",
                    $eligible.' eligible to publish.',
                    $blocked.' blocked (review level / licensing / flags / data).',
                    $needsVerification.' still need source approval or professional verification.',
                    $needsLicensing.' need licensing clearance.',
                    $already.' already published.',
                ];

            return [
                'processed' => $total,
                'succeeded' => $eligible,
                'skipped' => $blocked + $already,
                'failed' => 0,
                'messages' => $messages,
                'classification' => $classification,
                'selection_count' => $selectionCount,
            ];
        }

        if (in_array($action, ['needs_verification', 'clear_licensing', 'source_approve'], true) && ! filled($notes)) {
            throw new InvalidArgumentException('Bulk review notes are required.');
        }
        if (in_array($action, ['clear_licensing', 'source_approve'], true) && ! filled($sourceBasis)) {
            throw new InvalidArgumentException('Source / permission evidence is required for this action.');
        }

        $processed = 0;
        $succeeded = 0;
        $skipped = 0;
        $failed = 0;
        $messages = ["Selection: {$selectionCount} record(s) ({$selectionMode})."];

        foreach (array_chunk($ids, 100) as $chunk) {
            $foods = $this->foodsForIds($chunk);
            foreach ($foods as $food) {
                $processed++;
                try {
                    if ($action === 'source_approve') {
                        $eligibility = $this->publicationRules->sourceApprovalEligibility($food);
                        if ($food->verification_status === 'source_approved' || $food->verification_status === 'verified') {
                            $skipped++;
                            continue;
                        }
                        if (! $eligibility['eligible']) {
                            $skipped++;
                            if (count($messages) < 16) {
                                $messages[] = '#'.$food->id.' '.$food->name.': '.implode(' ', $eligibility['reasons']);
                            }
                            continue;
                        }
                        $this->reviews->transition($food, 'source_approve', $adminId, $sourceBasis, $notes);
                        $succeeded++;
                        continue;
                    }

                    if ($action === 'publish') {
                        $eligibility = $this->publicationRules->publishEligibility($food);
                        if ($food->is_published) {
                            $skipped++;
                            continue;
                        }
                        if (! $eligibility['eligible']) {
                            $skipped++;
                            continue;
                        }
                        $this->reviews->transition($food, 'publish', $adminId, $sourceBasis, $notes);
                        $succeeded++;
                        continue;
                    }

                    if ($action === 'unpublish') {
                        if (! $food->is_published) {
                            $skipped++;
                            continue;
                        }
                        $this->reviews->transition($food, 'unpublish', $adminId, $sourceBasis, $notes);
                        $succeeded++;
                        continue;
                    }

                    if ($action === 'needs_verification') {
                        $this->reviews->transition($food, 'needs_verification', $adminId, $sourceBasis, $notes);
                        $succeeded++;
                        continue;
                    }

                    if ($action === 'clear_licensing') {
                        $this->reviews->transition($food, 'clear_licensing', $adminId, $sourceBasis, $notes);
                        $succeeded++;
                    }
                } catch (InvalidArgumentException $e) {
                    $failed++;
                    if (count($messages) < 16) {
                        $messages[] = '#'.$food->id.' '.$food->name.': '.$e->getMessage();
                    }
                }
            }
        }

        return compact('processed', 'succeeded', 'skipped', 'failed', 'messages') + [
            'selection_count' => $selectionCount,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function catalogueStats(): array
    {
        $base = NutritionFood::query();

        return [
            'total' => (clone $base)->count(),
            'published' => (clone $base)->where('is_published', true)->count(),
            'unpublished' => (clone $base)->where('is_published', false)->count(),
            'unreviewed' => (clone $base)->where('verification_status', 'unverified')->count(),
            'needs_verification' => (clone $base)->where('verification_status', 'needs_verification')->count(),
            'source_approved' => (clone $base)->where('verification_status', 'source_approved')->count(),
            'verified' => (clone $base)->where('verification_status', 'verified')->count(),
            'rejected' => (clone $base)->where('verification_status', 'rejected')->count(),
            'flagged' => (clone $base)->where(function ($q) {
                $q->where('is_flagged', true)->orWhere('requires_deep_fry_review', true);
            })->count(),
            'license_odbl' => (clone $base)->where(function ($q) {
                $q->where('source_license', 'like', '%ODbL%')->orWhere('catalogue_type', 'packaged_off');
            })->count(),
            'license_permission' => (clone $base)->where(function ($q) {
                $q->where('source_license', 'like', '%IFCT%')
                    ->orWhere('source_license', 'like', '%INDB%')
                    ->orWhereIn('catalogue_type', ['raw_ifct_full', 'home_dish']);
            })->count(),
            'license_cleared_events' => DB::table('nutrition_food_review_events')
                ->where('action', 'clear_licensing')
                ->distinct('nutrition_food_id')
                ->count('nutrition_food_id'),
        ];
    }
}
