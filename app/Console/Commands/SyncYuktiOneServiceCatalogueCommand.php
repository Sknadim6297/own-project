<?php

namespace App\Console\Commands;

use App\Services\Catalogue\YuktiOneCatalogueSync;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SyncYuktiOneServiceCatalogueCommand extends Command
{
    protected $signature = 'yuktione:sync-service-catalogue
        {--dry-run : Plan only; default when --apply omitted}
        {--apply : Apply catalogue upsert and optional professional mapping}
        {--confirm= : Required with --apply; token '.YuktiOneServiceCatalogue::CONFIRM_APPLY.'}
        {--backup= : Path to a verified database backup taken immediately before apply}
        {--skip-professional-mapping : Upsert categories/subs only; leave professionals unchanged}';

    protected $description = 'Idempotent sync of the 9×45 HTML service catalogue (hubs, sub-services, expert categories, professional mapping report)';

    public function handle(YuktiOneCatalogueSync $sync): int
    {
        $apply = (bool) $this->option('apply');
        $this->info('YuktiOne service catalogue '.YuktiOneServiceCatalogue::VERSION);
        $this->line('Source: requirments/html/YuktiOne Service Catalogue.html');
        $this->newLine();

        $pre = $sync->preCheck();
        $this->table(['Check', 'Value'], [
            ['Categories expected', $pre['categories_expected']],
            ['Sub-categories expected', $pre['subcategories_expected']],
            ['services rows', $pre['services_count']],
            ['sub_services rows', $pre['sub_services_count']],
            ['professionals', $pre['professionals_count']],
        ]);
        if ($pre['issues'] !== []) {
            foreach ($pre['issues'] as $issue) {
                $this->error($issue);
            }

            return self::FAILURE;
        }

        $plan = $sync->plan();
        $this->info('Hub plan ('.count($plan['hubs']).' rows)');
        $this->table(['Action', 'ID', 'Slug', 'Name', 'booking_mode'], collect($plan['hubs'])->map(fn ($r) => [
            $r['action'], $r['service_id'] ?? '—', $r['slug'], $r['name'], $r['booking_mode'],
        ])->all());

        $this->info('Sub-category plan ('.count($plan['subcategories']).' rows)');
        $this->table(
            ['Action', 'Sub ID', 'Slug', 'Parent', 'Reparent?'],
            collect($plan['subcategories'])->take(20)->map(fn ($r) => [
                $r['action'], $r['sub_id'] ?? '—', $r['slug'], $r['parent_slug'], $r['reparent'] ? 'yes' : 'no',
            ])->all()
        );
        if (count($plan['subcategories']) > 20) {
            $this->comment('… '.(count($plan['subcategories']) - 20).' more sub-categories in full report.');
        }

        $assignable = count($plan['professionals']['assignable'] ?? []);
        $unassigned = count($plan['professionals']['unassigned'] ?? []);
        $this->info("Professional assignment preview: {$assignable} assignable, {$unassigned} unassigned.");

        if (! $apply) {
            $this->newLine();
            $this->comment('DRY RUN — no writes.');
            $this->comment('Production: take a full DB backup, then:');
            $this->line('  php artisan yuktione:sync-service-catalogue --apply --confirm='.YuktiOneServiceCatalogue::CONFIRM_APPLY.' --backup=/path/to/backup.sql');
            $this->writeReport($plan, null);

            return self::SUCCESS;
        }

        if ((string) $this->option('confirm') !== YuktiOneServiceCatalogue::CONFIRM_APPLY) {
            $this->error('Refusing apply. Pass --confirm='.YuktiOneServiceCatalogue::CONFIRM_APPLY);

            return self::FAILURE;
        }

        $backup = (string) $this->option('backup');
        if (! app()->environment('local')) {
            if ($backup === '' || ! is_file($backup)) {
                $this->error('Apply requires --backup=/path/to/verified/sql/dump (file must exist).');

                return self::FAILURE;
            }
        }

        if (app()->environment('production')) {
            if (! $this->confirm('Apply catalogue to PRODUCTION?', false)) {
                $this->warn('Aborted.');

                return self::FAILURE;
            }
        }

        $report = $sync->apply(! $this->option('skip-professional-mapping'));
        $post = $sync->postCheck();
        $this->info('Apply complete.');
        $this->line('Hubs present: '.$post['hubs_present'].' / '.$post['hubs_expected']);
        $this->line('Subs present: '.$post['subcategories_present'].' / '.$post['subcategories_expected']);
        if ($post['missing_hub_slugs'] !== []) {
            $this->warn('Missing hubs: '.implode(', ', $post['missing_hub_slugs']));
        }

        $this->writeReport($plan, $report + ['post_check' => $post, 'backup' => $backup]);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>|null  $applyReport
     */
    private function writeReport(array $plan, ?array $applyReport): void
    {
        $dir = storage_path('app/catalogue-sync/reports');
        File::ensureDirectoryExists($dir);
        $path = $dir.'/catalogue-'.now()->format('Y-m-d-His').'.json';
        File::put($path, json_encode([
            'catalogue_version' => YuktiOneServiceCatalogue::VERSION,
            'dry_run' => $applyReport === null,
            'plan' => $plan,
            'apply' => $applyReport,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line('Report: '.$path);
    }
}