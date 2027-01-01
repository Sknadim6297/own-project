<?php

namespace App\Console\Commands;

use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Services\Catalogue\CatalogueMaster;
use App\Services\Catalogue\CatalogueProfessionalAssigner;
use App\Services\CategoryCatalog;
use App\Services\ExploreCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class YuktiOneCatalogueReportCommand extends Command
{
    protected $signature = 'yuktione:catalogue-report
        {--migrate : Assign only professionals with no catalogue hub}
        {--reconcile : One-time: fix hub when consultation offering disagrees with profile (skips locked)}
        {--compare-html= : Path to YuktiOne Service Catalogue HTML for DB diff}';

    protected $description = 'Catalogue shape, hub/sub counts, and professional assignment summary';

    public function handle(CatalogueMaster $master, CategoryCatalog $catalog): int
    {
        $shape = $master->shapeCheck();
        $this->info('Catalogue shape: '.$shape['categories'].' categories, '.$shape['subcategories'].' subcategories'.($shape['ok'] ? ' (OK)' : ' (MISMATCH)'));

        $hubRows = [];
        foreach ($master->hubSlugs() as $slug) {
            $hubRows[] = [$slug, $master->subcategoriesForHub($slug)->count()];
        }
        $this->table(['Hub', 'Subs in DB'], $hubRows);

        $htmlPath = (string) $this->option('compare-html');
        if ($htmlPath === '') {
            $htmlPath = (string) (getenv('USERPROFILE') ?: '').'\Downloads\YuktiOne Service Catalogue.html';
        }
        if (is_file($htmlPath)) {
            $diffs = $this->compareHtmlToSeed($htmlPath);
            $this->info('HTML vs seed: '.($diffs === [] ? 'identical structure' : count($diffs).' diff(s)'));
            foreach (array_slice($diffs, 0, 10) as $d) {
                $this->line(' - '.$d);
            }
        }

        if ($this->option('migrate') || $this->option('reconcile')) {
            $result = app(CatalogueProfessionalAssigner::class)->migrate((bool) $this->option('reconcile'));
            $this->info("Migrate: {$result['migrated']}, reconciled: {$result['reconciled']}, subs: {$result['subs_enriched']}, locked skip: {$result['skipped_locked']}, unassigned: {$result['unassigned']}");
        }

        $byHub = [];
        foreach ($master->hubSlugs() as $slug) {
            $ids = $catalog->expertCategoryIdsForPublicHub($slug);
            $byHub[$slug] = $ids === []
                ? 0
                : Professional::query()->where('status', 'accepted')->whereHas('profile', fn ($p) => $p->whereIn('expert_category_id', $ids))->count();
        }
        $this->table(['Hub', 'Accepted professionals'], collect($byHub)->map(fn ($n, $s) => [$s, $n])->values()->all());

        $explore = app(ExploreCatalog::class);
        $ref = new \ReflectionMethod($explore, 'expertIdQuery');
        $ref->setAccessible(true);
        $publicByHub = [];
        foreach ($master->hubSlugs() as $slug) {
            $filters = [
                'q' => '', 'type' => 'experts', 'types' => ['experts'], 'category' => $slug,
                'specialization' => '', 'service' => '', 'sub_service' => '', 'experience' => '',
                'price' => [], 'rating' => [], 'availability' => [], 'sort' => 'relevant', 'view' => 'grid',
            ];
            $publicByHub[$slug] = $ref->invoke($explore, $filters)->count();
        }
        $this->table(['Hub', 'Public listing count'], collect($publicByHub)->map(fn ($n, $s) => [$s, $n])->values()->all());

        $subRows = \Illuminate\Support\Facades\DB::table('prof_service_sub_services')
            ->join('sub_services', 'sub_services.id', '=', 'prof_service_sub_services.sub_service_id')
            ->join('services', 'services.id', '=', 'sub_services.service_id')
            ->whereIn('services.slug', $master->hubSlugs())
            ->groupBy('sub_services.slug', 'sub_services.name')
            ->selectRaw('sub_services.slug, sub_services.name, COUNT(*) as c')
            ->orderBy('sub_services.slug')
            ->get();
        $this->info('Subcategory assignment counts (pivot rows):');
        $this->table(['Sub slug', 'Name', 'Pros'], $subRows->map(fn ($r) => [$r->slug, $r->name, $r->c])->all());

        $unassigned = Professional::query()
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->whereDoesntHave('profile')
                    ->orWhereHas('profile', fn ($p) => $p->whereNull('expert_category_id'));
            })
            ->get(['id', 'name', 'email']);
        $this->line('Unassigned accepted professionals: '.$unassigned->count());
        foreach ($unassigned as $u) {
            $this->line("  #{$u->id} {$u->name} — no approved catalogue hub");
        }

        $path = storage_path('app/catalogue-sync/reports/catalogue-summary-'.now()->format('Y-m-d-His').'.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'shape' => $shape,
            'by_hub' => $byHub,
            'public_by_hub' => $publicByHub,
            'unassigned' => $unassigned,
        ], JSON_PRETTY_PRINT));
        $this->line('Report: '.$path);

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function compareHtmlToSeed(string $path): array
    {
        $html = file_get_contents($path) ?: '';
        $diffs = [];
        foreach (\App\Support\Catalogue\YuktiOneServiceCatalogue::categories() as $cat) {
            $catName = html_entity_decode($cat['name'], ENT_QUOTES | ENT_HTML5);
            if (! str_contains($html, $catName) && ! str_contains($html, str_replace(' & ', ' &amp; ', $catName))) {
                $diffs[] = "Category missing in HTML: {$cat['name']} ({$cat['slug']})";
            }
            if (! str_contains($html, $cat['slug'])) {
                $diffs[] = "Category slug missing in HTML: {$cat['slug']}";
            }
            foreach ($cat['subcategories'] as $sub) {
                $name = html_entity_decode($sub['name'], ENT_QUOTES | ENT_HTML5);
                if (! str_contains($html, $name) && ! str_contains($html, str_replace(' & ', ' &amp; ', $name))) {
                    $diffs[] = "Sub missing in HTML: {$sub['name']}";
                }
                if (! str_contains($html, (string) $sub['slug'])) {
                    $diffs[] = "Sub slug missing in HTML: {$sub['slug']}";
                }
                if (! str_contains($html, '['.$sub['whatsapp_code'].']')) {
                    $diffs[] = "WA code missing for {$sub['slug']}: {$sub['whatsapp_code']}";
                }
            }
        }

        return $diffs;
    }
}