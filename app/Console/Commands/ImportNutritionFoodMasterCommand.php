<?php

namespace App\Console\Commands;

use App\Services\Nutrition\NutritionFoodMasterImportService;
use App\Support\Nutrition\NutritionCatalog;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

class ImportNutritionFoodMasterCommand extends Command
{
    protected $signature = 'nutrition:import-food-master
                            {--dry-run : Validate source counts without writing catalogue rows}
                            {--actor=system : Actor label recorded on the import batch}';

    protected $description = 'Import the YuktiOne Food Master List workbook into unpublished Nutrition catalogue tables';

    public function handle(NutritionFoodMasterImportService $importer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $actor = (string) $this->option('actor');

        $this->info('YuktiOne Food Master import');
        $this->line('Mode: '.($dryRun ? 'DRY RUN' : 'IMPORT'));
        $this->line('Workbook: '.$importer->workbookPath());
        $this->line('HTML metadata: '.NutritionCatalog::trackerHtmlPath());

        if (! is_file($importer->workbookPath())) {
            $this->error('Workbook missing. Place the client file at html/'.NutritionCatalog::MASTER_WORKBOOK['filename']);

            return self::FAILURE;
        }

        try {
            $report = $importer->run($dryRun, $actor);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Import failed: '.$e->getMessage());
            $this->line($e->getFile().':'.$e->getLine());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Source workbook counts');
        $this->table(['Sheet', 'Rows'], collect($report['source_counts'])->map(fn ($v, $k) => [$k, $v])->values()->all());

        if ($dryRun) {
            $this->warn('Dry run only — no catalogue writes.');
            $this->line('Would process foods: '.($report['foods']['would_process'] ?? 0));
            $this->line('Would process measures: '.($report['servings']['would_process'] ?? 0));
            $this->line('Would process plates: '.($report['plates']['would_process'] ?? 0));
            $this->line('Would process meal ideas: '.($report['meal_ideas']['would_process'] ?? 0));

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Import results');
        $this->table(['Area', 'Metric', 'Count'], [
            ['Foods', 'imported', $report['foods']['imported']],
            ['Foods', 'updated', $report['foods']['updated']],
            ['Foods', 'skipped_verified', $report['foods']['skipped_verified']],
            ['Foods', 'rejected', $report['foods']['rejected']],
            ['Servings', 'imported', $report['servings']['imported']],
            ['Servings', 'orphaned', $report['servings']['orphaned']],
            ['Servings', 'rejected', $report['servings']['rejected']],
            ['Plates', 'imported', $report['plates']['imported']],
            ['Plates', 'updated', $report['plates']['updated']],
            ['Plate components', 'imported', $report['plate_components']['imported']],
            ['Plate components', 'unresolved_food_links', $report['plate_components']['unresolved_food_links']],
            ['Meal ideas', 'imported', $report['meal_ideas']['imported']],
            ['Meal ideas', 'unresolved_food', $report['meal_ideas']['unresolved_food']],
            ['Sides', 'imported', $report['sides']['imported']],
            ['Sides', 'unresolved', $report['sides']['unresolved']],
            ['Flagged', 'applied', $report['flagged']['applied']],
            ['Flagged', 'missing_food', $report['flagged']['missing_food']],
            ['Deep-fried', 'source_count', $report['deep_fried']['source_count']],
            ['Deep-fried', 'applied', $report['deep_fried']['applied']],
            ['Deep-fried', 'missing_food', $report['deep_fried']['missing_food']],
        ]);

        $this->newLine();
        $this->info('Publication / review snapshot (catalogue is unpublished by design)');
        $this->table(
            ['Metric', 'Count'],
            collect($report['publication'])->map(fn ($v, $k) => [$k, $v])->values()->all()
        );

        if (! empty($report['samples']['unresolved_plate_components'])) {
            $this->warn('Unresolved plate component samples: '.count($report['samples']['unresolved_plate_components']));
        }
        if (! empty($report['samples']['orphaned_measures'])) {
            $this->warn('Orphaned measure samples: '.implode(', ', $report['samples']['orphaned_measures']));
        }

        $this->newLine();
        $this->line('Batch ID: '.($report['batch_id'] ?? 'n/a'));
        $this->line('Checksum: '.$report['checksum']);
        $this->info('Imported foods remain unpublished until admin review. OFF/IFCT/INDB licensing metadata preserved.');

        return self::SUCCESS;
    }
}
