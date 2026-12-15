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
     * @param  array<string, mixed>  $filters
     */
    public function filteredQuery(array $filters): Builder
    {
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
            ->with(['reviewEvents' => fn ($q) => $q->where('action', 'clear_licensing')])
            ->whereIn('id', $ids)
            ->get();
    }

    /**
     * @param  Collection<int, NutritionFood>  $foods
     * @return array{total: int, eligible: int, blocked: int, already_published: int, items: list<array<string, mixed>>}
     */
    public function classifyForPublish(Collection $foods, int $sampleLimit = 40): array
    {
        $eligible = 0;
        $blocked = 0;
        $already = 0;
        $needsVerification = 0;
        $needsLicensing = 0;
        $flagged = 0;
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
                if (! $eligibility['verification_ok']) {
                    $needsVerification++;
                }
                if (! $eligibility['licensing_ok']) {
                    $needsLicensing++;
                }
                if (! $eligibility['nutrition_review_ok']) {
                    $flagged++;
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
            'needs_verification' => $needsVerification,
            'needs_licensing' => $needsLicensing,
            'flagged' => $flagged,
            'items' => $items,
            'sample_limit' => $sampleLimit,
        ];
    }

    /**
     * @param  list<int>|null  $ids
     * @param  array<string, mixed>  $filters
     * @return array{processed: int, succeeded: int, skipped: int, failed: int, messages: list<string>}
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
            'publish',
            'unpublish',
            'needs_verification',
            'clear_licensing',
        ];
        if (! in_array($action, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported bulk action.');
        }

        if ($selectionMode === 'filtered') {
            if (! $confirmFiltered && $action !== 'preview_publish') {
                throw new InvalidArgumentException('Confirm select-all matching filtered records before continuing.');
            }
            $query = $this->filteredQuery($filters)->orderBy('id');
            $ids = $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids ?? []))));
        }

        if ($ids === []) {
            throw new InvalidArgumentException('Select at least one food record.');
        }

        if ($action === 'preview_publish') {
            $eligible = 0;
            $blocked = 0;
            $already = 0;
            $needsVerification = 0;
            $needsLicensing = 0;
            $flagged = 0;
            $items = [];
            $total = 0;
            foreach (array_chunk($ids, 200) as $chunk) {
                $classification = $this->classifyForPublish($this->foodsForIds($chunk), 20);
                $total += $classification['total'];
                $eligible += $classification['eligible'];
                $blocked += $classification['blocked'];
                $already += $classification['already_published'];
                $needsVerification += $classification['needs_verification'];
                $needsLicensing += $classification['needs_licensing'];
                $flagged += $classification['flagged'];
                foreach ($classification['items'] as $item) {
                    if (count($items) >= 40) {
                        break;
                    }
                    $items[] = $item;
                }
            }

            $classification = [
                'total' => $total,
                'eligible' => $eligible,
                'blocked' => $blocked,
                'already_published' => $already,
                'needs_verification' => $needsVerification,
                'needs_licensing' => $needsLicensing,
                'flagged' => $flagged,
                'items' => $items,
                'sample_limit' => 40,
            ];

            return [
                'processed' => $total,
                'succeeded' => $eligible,
                'skipped' => $blocked + $already,
                'failed' => 0,
                'messages' => [
                    $eligible.' eligible to publish.',
                    $blocked.' blocked (verification / licensing / flags).',
                    $needsVerification.' need nutrition verification.',
                    $needsLicensing.' need licensing clearance.',
                    $already.' already published.',
                ],
                'classification' => $classification,
            ];
        }

        if (in_array($action, ['needs_verification', 'clear_licensing'], true) && ! filled($notes)) {
            throw new InvalidArgumentException('Bulk review notes are required.');
        }
        if ($action === 'clear_licensing' && ! filled($sourceBasis)) {
            throw new InvalidArgumentException('Licensing clearance requires a source basis (permission / credit reference).');
        }

        $processed = 0;
        $succeeded = 0;
        $skipped = 0;
        $failed = 0;
        $messages = [];

        foreach (array_chunk($ids, 100) as $chunk) {
            $foods = $this->foodsForIds($chunk);
            foreach ($foods as $food) {
                $processed++;
                try {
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
                    if (count($messages) < 12) {
                        $messages[] = '#'.$food->id.' '.$food->name.': '.$e->getMessage();
                    }
                }
            }
        }

        return compact('processed', 'succeeded', 'skipped', 'failed', 'messages');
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
