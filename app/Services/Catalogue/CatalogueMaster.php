<?php

namespace App\Services\Catalogue;

use App\Models\Service;
use App\Models\SubService;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Runtime catalogue: active 9 hubs and 45 subs from the database (seeded from approved HTML).
 */
class CatalogueMaster
{
    /**
     * @return list<string>
     */
    public function hubSlugs(): array
    {
        return $this->hubs()->pluck('slug')->all();
    }

    /**
     * @return Collection<int, Service>
     */
    public function hubs(): Collection
    {
        if (! Schema::hasTable('services') || ! Schema::hasColumn('services', 'show_on_homepage')) {
            return collect();
        }

        return Cache::remember('yuktione.catalogue.master.hubs', 300, function () {
            $seedSlugs = collect(YuktiOneServiceCatalogue::categories())->pluck('slug');
            $rows = Service::query()
                ->active()
                ->whereIn('slug', $seedSlugs)
                ->get()
                ->keyBy('slug');

            return $seedSlugs
                ->map(fn (string $slug) => $rows->get($slug))
                ->filter()
                ->values();
        });
    }

    public function hubBySlug(string $slug): ?Service
    {
        return $this->hubs()->first(fn (Service $hub) => $hub->slug === $slug);
    }

    /**
     * @return Collection<int, SubService>
     */
    public function subcategoriesForHub(string $hubSlug): Collection
    {
        $hub = $this->hubBySlug($hubSlug);
        if (! $hub || ! Schema::hasTable('sub_services')) {
            return collect();
        }

        return SubService::query()
            ->active()
            ->where('service_id', (int) $hub->id)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array{categories: int, subcategories: int, ok: bool}
     */
    public function shapeCheck(): array
    {
        $expectedCats = count(YuktiOneServiceCatalogue::categories());
        $expectedSubs = collect(YuktiOneServiceCatalogue::categories())->sum(fn ($c) => count($c['subcategories']));
        $cats = $this->hubs()->count();
        $subs = 0;
        foreach ($this->hubSlugs() as $slug) {
            $subs += $this->subcategoriesForHub($slug)->count();
        }

        return [
            'categories' => $cats,
            'subcategories' => $subs,
            'ok' => $cats === $expectedCats && $subs === $expectedSubs,
        ];
    }
}