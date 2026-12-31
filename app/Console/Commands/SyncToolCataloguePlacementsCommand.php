<?php

namespace App\Console\Commands;

use App\Services\Catalogue\ToolCataloguePlacementSync;
use Illuminate\Console\Command;

class SyncToolCataloguePlacementsCommand extends Command
{
    protected $signature = 'yuktione:sync-tool-placements {--audit : Report only, do not write pivot rows}';

    protected $description = 'Align category_tool mappings with the approved 9-hub tools catalogue';

    public function handle(ToolCataloguePlacementSync $sync): int
    {
        if ($this->option('audit')) {
            $this->printAudit($sync->audit());

            return self::SUCCESS;
        }

        $before = $sync->audit();
        $result = $sync->apply();
        $after = $sync->audit();

        $this->info('Pivot rows upserted: '.$result['attached']);
        $this->info('Duplicate pivot rows removed: '.$result['removed_duplicates']);
        if ($result['skipped'] !== []) {
            $this->warn('Skipped: '.implode(', ', $result['skipped']));
        }

        if ($after['missing_pivot'] !== []) {
            $this->warn('Still missing pivot: '.implode(', ', $after['missing_pivot']));
        }
        if ($after['wrong_pivot'] !== []) {
            $this->warn('Still wrong pivot: '.json_encode($after['wrong_pivot']));
        }
        if ($after['review'] !== []) {
            $this->line('Admin review (no auto-map): '.implode(', ', $after['review']));
        }
        if ($before['duplicate_pivot'] !== [] && $after['duplicate_pivot'] === []) {
            $this->info('Duplicate placements cleared.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $audit
     */
    private function printAudit(array $audit): void
    {
        $this->line('Expected mappings: '.count($audit['expected']));
        if ($audit['missing_pivot'] !== []) {
            $this->warn('Missing pivot: '.implode(', ', $audit['missing_pivot']));
        } else {
            $this->info('No missing pivot rows for registered tools.');
        }
        if ($audit['wrong_pivot'] !== []) {
            $this->error('Wrong pivot: '.json_encode($audit['wrong_pivot'], JSON_PRETTY_PRINT));
        }
        if ($audit['duplicate_pivot'] !== []) {
            $this->error('Duplicate pivot: '.json_encode($audit['duplicate_pivot'], JSON_PRETTY_PRINT));
        }
        if ($audit['review'] !== []) {
            $this->line('Admin review: '.implode(', ', $audit['review']));
        }
        if ($audit['unmapped_tools'] !== []) {
            $this->line('Tools outside placement map: '.implode(', ', $audit['unmapped_tools']));
        }
    }
}