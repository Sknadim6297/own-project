<?php

namespace App\Services\Catalogue;

use App\Models\ExpertCategory;
use App\Models\Profile;
use App\Support\Experts\ExpertEligibility;
use Illuminate\Support\Facades\Cache;

class CatalogueExpertCounts
{
    public function __construct(
        private readonly ExpertEligibility $eligibility,
        private readonly CatalogueMaster $master,
    ) {}

    /**
     * @return array<string, int> hub slug → public expert count
     */
    public function countsByHub(): array
    {
        return Cache::remember('yuktione.catalogue.public-expert-counts-by-hub', 120, function () {
            $out = array_fill_keys($this->master->hubSlugs(), 0);
            $slugById = ExpertCategory::query()
                ->active()
                ->whereIn('slug', $this->master->hubSlugs())
                ->pluck('slug', 'id');

            $publicIds = $this->eligibility->publicIds();
            if ($publicIds === [] || $slugById->isEmpty()) {
                return $out;
            }

            $rows = Profile::query()
                ->whereIn('professional_id', $publicIds)
                ->whereIn('expert_category_id', $slugById->keys())
                ->selectRaw('expert_category_id, COUNT(*) as aggregate')
                ->groupBy('expert_category_id')
                ->get();

            foreach ($rows as $row) {
                $slug = $slugById[(int) $row->expert_category_id] ?? null;
                if ($slug !== null) {
                    $out[$slug] = (int) $row->aggregate;
                }
            }

            return $out;
        });
    }

    public function countForHub(string $hubSlug): int
    {
        return (int) ($this->countsByHub()[$hubSlug] ?? 0);
    }

    public static function forgetCache(): void
    {
        Cache::forget('yuktione.catalogue.public-expert-counts-by-hub');
    }
}