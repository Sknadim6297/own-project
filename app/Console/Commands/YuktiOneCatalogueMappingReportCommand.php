<?php

namespace App\Console\Commands;

use App\Services\Catalogue\ProfessionalCatalogueMappingService;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class YuktiOneCatalogueMappingReportCommand extends Command
{
    protected $signature = 'yuktione:catalogue-mapping-report
        {--apply-high-confidence : Apply only high-confidence, non-manual mappings locally}
        {--ids= : Comma-separated professional IDs for bulk apply}';

    protected $description = 'Dry-run professional → 9×45 catalogue mapping report (before/after, reasons). Optional local apply for high-confidence rows.';

    public function handle(ProfessionalCatalogueMappingService $mapping): int
    {
        $this->info('YuktiOne catalogue mapping report · '.YuktiOneServiceCatalogue::VERSION);
        $counts = $mapping->summaryCounts();
        $this->table(['Metric', 'Count'], collect($counts)->map(fn ($n, $k) => [$k, $n])->all());

        $rows = $mapping->buildDryRunReport();
        $preview = collect($rows)->take(15)->map(fn (array $r) => [
            $r['professional_id'],
            mb_strimwidth((string) $r['name'], 0, 28, '…'),
            $r['before']['category_slug'] ?? '—',
            $r['after']['category_slug'] ?? '—',
            mb_strimwidth((string) ($r['reason'] ?? ''), 0, 36, '…'),
            $r['confidence'] ?? '—',
            $r['status'],
        ])->all();
        $this->info('Sample rows (first 15 of '.count($rows).')');
        $this->table(['ID', 'Name', 'Before', 'After', 'Reason', 'Conf.', 'Status'], $preview);

        $dir = storage_path('app/catalogue-sync/reports');
        File::ensureDirectoryExists($dir);
        $path = $dir.'/mapping-'.now()->format('Y-m-d-His').'.json';
        File::put($path, json_encode([
            'catalogue_version' => YuktiOneServiceCatalogue::VERSION,
            'generated_at' => now()->toIso8601String(),
            'summary' => $counts,
            'rows' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line('Report: '.$path);

        if ($this->option('apply-high-confidence')) {
            $ids = [];
            if ($raw = (string) $this->option('ids')) {
                $ids = array_map('intval', array_filter(explode(',', $raw)));
            } else {
                $ids = collect($rows)
                    ->filter(fn (array $r) => ($r['confidence'] ?? '') === 'high' && ! ($r['manual_review'] ?? true) && ! ($r['mapping_locked'] ?? false))
                    ->pluck('professional_id')
                    ->all();
            }
            $result = $mapping->bulkApplyHighConfidence($ids, true);
            $this->info("Applied {$result['applied']} mappings, skipped {$result['skipped']}.");
        } else {
            $this->comment('Dry run only. To apply high-confidence mappings locally: --apply-high-confidence');
        }

        return self::SUCCESS;
    }
}