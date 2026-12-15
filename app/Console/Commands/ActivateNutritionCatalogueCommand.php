<?php

namespace App\Console\Commands;

use App\Models\NutritionFood;
use App\Services\Nutrition\NutritionFoodBulkActionService;
use App\Services\Nutrition\NutritionFoodReviewService;
use App\Support\Nutrition\NutritionPublicationRules;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

/**
 * Production-safe catalogue activation for source-reported foods.
 *
 * Defaults to dry-run classification. Never marks foods professionally verified.
 * Never enables catalogue preview. Never auto-publishes restricted IFCT/INDB rows
 * without prior licensing clearance events.
 */
class ActivateNutritionCatalogueCommand extends Command
{
    protected $signature = 'nutrition:catalogue-activate
                            {--dry-run : Classify eligibility only (default when neither --approve nor --publish is set)}
                            {--approve : Source-approve eligible unpublished records (not professional verify)}
                            {--publish : Publish eligible source-approved/verified records}
                            {--license=odbl : odbl|attribution|all — default odbl excludes IFCT/INDB permission pool}
                            {--type=* : Optional catalogue_type filters (repeatable)}
                            {--basis= : Source / permission evidence (required for --approve)}
                            {--notes= : Audit notes (required for --approve)}
                            {--chunk=100 : Processing chunk size}
                            {--force : Required to write (--approve / --publish)}
                            {--admin-id= : Optional admin id recorded on review events}';

    protected $description = 'Classify, source-approve and/or publish eligible Nutrition catalogue foods without professional verification';

    public function handle(
        NutritionFoodBulkActionService $bulk,
        NutritionFoodReviewService $reviews,
        NutritionPublicationRules $rules
    ): int {
        $approve = (bool) $this->option('approve');
        $publish = (bool) $this->option('publish');
        $dryRun = (bool) $this->option('dry-run') || (! $approve && ! $publish);
        $force = (bool) $this->option('force');
        $license = strtolower((string) $this->option('license'));
        $chunk = max(25, min(500, (int) $this->option('chunk')));
        $basis = filled($this->option('basis')) ? trim((string) $this->option('basis')) : null;
        $notes = filled($this->option('notes')) ? trim((string) $this->option('notes')) : null;
        $adminId = filled($this->option('admin-id')) ? (int) $this->option('admin-id') : null;
        $types = array_values(array_filter(array_map('strval', (array) $this->option('type'))));

        if (! in_array($license, ['odbl', 'attribution', 'all'], true)) {
            $this->error('--license must be odbl, attribution, or all.');

            return self::FAILURE;
        }

        if (($approve || $publish) && ! $force) {
            $this->error('Refusing to write without --force. Run with --dry-run first, then add --force.');

            return self::FAILURE;
        }

        if ($approve && (! filled($basis) || ! filled($notes))) {
            $this->error('--approve requires --basis and --notes for the audit trail.');

            return self::FAILURE;
        }

        if (app()->environment('production') && config('yuktione.nutrition.catalogue_preview.enabled')) {
            $this->error('YUKTIONE_NUTRITION_CATALOGUE_PREVIEW must stay disabled in production.');

            return self::FAILURE;
        }

        $defaultTypes = $types !== [] ? $types : [
            'packaged_off',
            'brand_checked',
            'common_food',
            'complete_plate',
            'raw_household',
        ];

        $this->info('Nutrition catalogue activation');
        $this->line('Mode: '.($dryRun ? 'DRY RUN (classify only)' : (($approve ? 'APPROVE' : '').($approve && $publish ? ' + ' : '').($publish ? 'PUBLISH' : ''))));
        $this->line('License scope: '.$license);
        $this->line('Catalogue types: '.implode(', ', $defaultTypes));
        $this->line('Chunk: '.$chunk);
        $this->warn('Flagged / deep-fry / needs_verification / rejected rows stay blocked.');
        $this->warn('Source approval is never professional verification (source_verified_at stays null).');

        $query = NutritionFood::query()
            ->whereIn('catalogue_type', $defaultTypes)
            ->where(function ($q) {
                $q->where(function ($n) {
                    $n->where('is_flagged', false)->orWhereNull('is_flagged');
                })->where(function ($n) {
                    $n->where('requires_deep_fry_review', false)->orWhereNull('requires_deep_fry_review');
                });
            })
            ->where('verification_status', '!=', 'rejected');

        if ($license === 'odbl') {
            $query->where(function ($q) {
                $q->where('catalogue_type', 'packaged_off')
                    ->orWhere('source_license', 'like', '%ODbL%');
            });
        } elseif ($license === 'attribution') {
            $query->where(function ($q) {
                $q->where('catalogue_type', 'packaged_off')
                    ->orWhere('source_license', 'like', '%ODbL%')
                    ->orWhereIn('catalogue_type', ['brand_checked', 'common_food', 'complete_plate', 'raw_household']);
            });
            // Still exclude IFCT/INDB permission markers from this safer pool.
            $query->where(function ($q) {
                $q->whereNull('source_license')
                    ->orWhere(function ($inner) {
                        $inner->where('source_license', 'not like', '%IFCT%')
                            ->where('source_license', 'not like', '%INDB%');
                    });
            })->whereNotIn('catalogue_type', ['raw_ifct_full', 'home_dish']);
        }

        $total = (clone $query)->count();
        $this->line('Candidate pool (pre-eligibility): '.number_format($total));

        if ($total === 0) {
            $this->warn('No candidates matched filters.');

            return self::SUCCESS;
        }

        $stats = [
            'scanned' => 0,
            'approve_eligible' => 0,
            'approve_done' => 0,
            'approve_skipped' => 0,
            'publish_eligible' => 0,
            'publish_done' => 0,
            'publish_skipped' => 0,
            'failed' => 0,
        ];
        $blockSamples = [];

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        try {
            $query->orderBy('id')->chunkById($chunk, function ($foods) use (
                $bulk,
                $reviews,
                $rules,
                $dryRun,
                $approve,
                $publish,
                $basis,
                $notes,
                $adminId,
                &$stats,
                &$blockSamples,
                $bar
            ) {
                $foods = $bulk->foodsForIds($foods->pluck('id')->all());
                foreach ($foods as $food) {
                    $stats['scanned']++;
                    $bar->advance();

                    if ($approve || $dryRun) {
                        $eligibility = $rules->sourceApprovalEligibility($food);
                        if ($food->verification_status === 'source_approved' || $food->verification_status === 'verified') {
                            $stats['approve_skipped']++;
                        } elseif ($eligibility['eligible']) {
                            $stats['approve_eligible']++;
                            if ($approve && ! $dryRun) {
                                try {
                                    $reviews->transition($food, 'source_approve', $adminId, $basis, $notes);
                                    $stats['approve_done']++;
                                    $food->refresh();
                                } catch (InvalidArgumentException $e) {
                                    $stats['failed']++;
                                    if (count($blockSamples) < 12) {
                                        $blockSamples[] = '#'.$food->id.' approve: '.$e->getMessage();
                                    }
                                }
                            }
                        } elseif (count($blockSamples) < 12) {
                            $blockSamples[] = '#'.$food->id.' '.$food->name.': '.implode(' ', $eligibility['reasons']);
                        }
                    }

                    if ($publish || ($dryRun && ! $approve)) {
                        // Reload relations after possible approve in same pass.
                        if ($approve && ! $dryRun) {
                            $food->load([
                                'servings',
                                'plateComponents',
                                'reviewEvents' => fn ($q) => $q->where('action', 'clear_licensing'),
                            ]);
                        }
                        $pub = $rules->publishEligibility($food);
                        if ($food->is_published) {
                            $stats['publish_skipped']++;
                        } elseif ($pub['eligible']) {
                            $stats['publish_eligible']++;
                            if ($publish && ! $dryRun) {
                                try {
                                    $reviews->transition($food, 'publish', $adminId, $basis, $notes);
                                    $stats['publish_done']++;
                                } catch (InvalidArgumentException $e) {
                                    $stats['failed']++;
                                    if (count($blockSamples) < 12) {
                                        $blockSamples[] = '#'.$food->id.' publish: '.$e->getMessage();
                                    }
                                }
                            }
                        }
                    }
                }
            });
        } catch (Throwable $e) {
            $bar->finish();
            $this->newLine(2);
            $this->error('Activation failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(['Metric', 'Count'], [
            ['Scanned', $stats['scanned']],
            ['Source-approve eligible', $stats['approve_eligible']],
            ['Source-approved now', $stats['approve_done']],
            ['Approve skipped (already approved/verified)', $stats['approve_skipped']],
            ['Publish eligible', $stats['publish_eligible']],
            ['Published now', $stats['publish_done']],
            ['Publish skipped (already published)', $stats['publish_skipped']],
            ['Failed', $stats['failed']],
            ['Published catalogue total', NutritionFood::query()->where('is_published', true)->count()],
        ]);

        if ($blockSamples !== []) {
            $this->newLine();
            $this->warn('Sample blocked / failed reasons:');
            foreach ($blockSamples as $line) {
                $this->line(' - '.$line);
            }
        }

        if ($dryRun) {
            $this->newLine();
            $this->info('Dry run only — no catalogue writes.');
            $this->line('Next (after documented source/licensing clearance):');
            $this->line('  php artisan nutrition:catalogue-activate --approve --license=odbl --basis="..." --notes="..." --force');
            $this->line('  php artisan nutrition:catalogue-activate --publish --license=odbl --force');
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
