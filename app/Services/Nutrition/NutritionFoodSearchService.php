<?php

namespace App\Services\Nutrition;

use App\Models\NutritionFood;
use App\Models\NutritionMealIdea;
use App\Models\User;
use App\Support\Nutrition\NutritionCatalogueAccess;

/**
 * Server-side food search mirroring the latest client HTML ranking rules.
 */
class NutritionFoodSearchService
{
    /** @var array<string, int> */
    private const RANK = [
        'complete_plate' => 0,
        'home_dish' => 1,
        'raw_household' => 2,
        'common_food' => 2,
        'brand_checked' => 3,
        'packaged_off' => 4,
        'raw_ifct_full' => 5,
    ];

    /** @var list<string> */
    private const STOP = [
        'with', 'and', 'n', 'the', 'of', 'in', 'a', 'an', 'ki', 'ka', 'ke', 'aur', 'wala', 'wali',
        'style', 'made', 'home', 'homemade', 'some', 'plate', 'bowl', 'katori', 'one', '1', '2', '3',
        'piece', 'pieces', 'glass', 'cup', 'serving',
    ];

    /** @var list<string> */
    private const PRIORITY_NAMES = [
        'Milk, cow',
        'Milk, buffalo',
        'Curd (dahi)',
        'Roti / Chapati / Phulka',
        'Rice, cooked / boiled (Uble chawal)',
        'Plain parantha/paratha',
        'Idli',
        'Plain dosa',
        'Masala dosa',
        'Sambar',
        'Poha',
        'Semolina upma',
    ];

    public function __construct(
        private NutritionCatalogueAccess $access,
        private NutritionClientHtmlMetadata $htmlMetadata,
    ) {
    }

    /**
     * @param  array<string, int>  $freqMap  nutrition_food_id => use count
     * @return array{items: list<array<string, mixed>>, total: int, close: bool, preview: bool}
     */
    public function search(
        ?User $user,
        string $query,
        string $filter = 'All',
        ?string $brand = null,
        int $offset = 0,
        int $limit = 60,
        array $freqMap = []
    ): array {
        $preview = $this->access->canPreviewDrafts($user);
        $syn = $this->synonymDictionary();
        $words = $this->queryWords($query, $syn);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);

        $base = NutritionFood::query()
            ->tap(fn ($q) => $this->access->scopeAccessible($q, $user))
            ->with(['servings' => fn ($q) => $q->orderBy('display_order')->orderBy('id')]);

        $this->applyFilter($base, $filter, $brand);

        // Bound candidates with SQL before PHP ranking.
        if ($words !== []) {
            $base->where(function ($outer) use ($words) {
                foreach ($words as $alts) {
                    $outer->where(function ($inner) use ($alts) {
                        foreach ($alts as $term) {
                            $like = '%'.$this->escapeLike($term).'%';
                            $inner->orWhere('name', 'like', $like)
                                ->orWhere('brand', 'like', $like)
                                ->orWhere('food_group', 'like', $like)
                                ->orWhere('normalized_name', 'like', $like)
                                ->orWhere('client_food_id', 'like', $like);
                        }
                    });
                }
            });
        } elseif ($filter === 'All') {
            // No query on All: ideas/frequent are handled by other endpoints.
            return ['items' => [], 'total' => 0, 'close' => false, 'preview' => $preview];
        } elseif ($filter !== 'Non-veg') {
            // Filter chip with empty query: paginate in SQL (type rank then name; frequency boost via score path when searching).
            $total = (clone $base)->count();
            $typeOrder = "'complete_plate','home_dish','raw_household','common_food','brand_checked','packaged_off','raw_ifct_full'";
            $base->orderByRaw("FIELD(catalogue_type, {$typeOrder})")
                ->orderBy('name')
                ->offset($offset)
                ->limit($limit);
            $slice = $base->get();

            return [
                'items' => $slice->map(fn (NutritionFood $f) => $this->presentFoodCard($f, $preview, $freqMap))->all(),
                'total' => $total,
                'close' => false,
                'preview' => $preview,
            ];
        }

        // Text query path (and Non-veg empty query): fetch bounded candidates then rank in PHP.
        $candidates = $base->limit($words === [] ? 2500 : 500)->get();

        // Non-veg chip: apply original HTML name patterns in PHP (driver-safe; not persisted).
        if ($filter === 'Non-veg') {
            $candidates = $candidates->filter(fn (NutritionFood $f) => $this->isNonVegName((string) $f->name))->values();
        }

        $close = false;

        if ($words !== []) {
            $exact = $candidates->filter(fn (NutritionFood $f) => $this->matchesAllWords($f, $words))->values();
            if ($exact->isEmpty() && count($words) > 1) {
                $need = max(1, (int) ceil(count($words) / 2));
                $exact = $candidates
                    ->map(fn (NutritionFood $f) => [$f, $this->matchedWordCount($f, $words)])
                    ->filter(fn ($pair) => $pair[1] >= $need)
                    ->sortByDesc(fn ($pair) => $pair[1])
                    ->map(fn ($pair) => $pair[0])
                    ->values();
                $close = $exact->isNotEmpty();
            }
            $candidates = $exact;
        }

        $priority = array_fill_keys(array_map('mb_strtolower', self::PRIORITY_NAMES), true);
        $ranked = $candidates->sort(function (NutritionFood $a, NutritionFood $b) use ($words, $query, $freqMap, $priority) {
            return $this->score($a, $query, $words, $freqMap, $priority)
                <=> $this->score($b, $query, $words, $freqMap, $priority);
        })->values();

        $total = $ranked->count();
        $slice = $ranked->slice($offset, $limit)->values();

        return [
            'items' => $slice->map(fn (NutritionFood $f) => $this->presentFoodCard($f, $preview, $freqMap))->all(),
            'total' => $total,
            'close' => $close,
            'preview' => $preview,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function mealIdeas(?User $user, string $mealType, string $cuisine): array
    {
        $preview = $this->access->canPreviewDrafts($user);
        $ideas = NutritionMealIdea::query()
            ->where('meal_type', $mealType)
            ->where('cuisine', $cuisine)
            ->orderBy('display_order')
            ->with(['food.servings' => fn ($q) => $q->orderBy('display_order')->orderBy('id')])
            ->get();

        $items = [];
        foreach ($ideas as $idea) {
            $food = $idea->food;
            if (! $food || ! $this->access->foodIsAccessible($food, $user)) {
                continue;
            }
            $card = $this->presentFoodCard($food, $preview);
            $card['idea'] = [
                'default_measure' => $idea->default_measure,
                'calories_kcal' => $idea->calories_kcal !== null ? (float) $idea->calories_kcal : null,
                'food_name' => $idea->food_name,
            ];
            $items[] = $card;
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    public function topBrands(?User $user, int $limit = 40): array
    {
        return NutritionFood::query()
            ->tap(fn ($q) => $this->access->scopeAccessible($q, $user))
            ->whereIn('catalogue_type', ['packaged_off', 'brand_checked'])
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->selectRaw('brand, COUNT(*) as c')
            ->groupBy('brand')
            ->orderByDesc('c')
            ->limit($limit)
            ->pluck('brand')
            ->all();
    }

    /**
     * @param  array<string, int>  $freqMap
     * @return array<string, mixed>
     */
    public function presentFoodCard(NutritionFood $food, bool $preview, array $freqMap = []): array
    {
        $serving = $food->servings->first();
        $kcalHint = null;
        if ($food->catalogue_type === 'complete_plate') {
            $kcalHint = $food->calories_kcal !== null ? (float) $food->calories_kcal : null;
        } elseif ($serving && $serving->calories_kcal !== null) {
            $kcalHint = (float) $serving->calories_kcal;
        } elseif ($serving && $serving->equivalent_amount !== null && $food->calories_kcal !== null
            && $serving->equivalent_unit === 'g') {
            $kcalHint = ((float) $food->calories_kcal) * ((float) $serving->equivalent_amount) / 100;
        } elseif ($food->calories_kcal !== null) {
            $kcalHint = (float) $food->calories_kcal;
        }

        $presentation = app(\App\Support\Nutrition\NutritionPublicationRules::class)
            ->customerSourcePresentation($food);

        return [
            'id' => (int) $food->id,
            'client_food_id' => $food->client_food_id,
            'name' => $food->name,
            'brand' => $food->brand,
            'catalogue_type' => $food->catalogue_type,
            'food_group' => $food->food_group,
            'verification_status' => $food->verification_status,
            'is_published' => (bool) $food->is_published,
            'preview_draft' => $preview && ! $food->is_published,
            'is_flagged' => (bool) $food->is_flagged,
            'requires_deep_fry_review' => (bool) $food->requires_deep_fry_review,
            'is_vegetarian' => $food->is_vegetarian, // null = unknown
            'calories_hint' => $kcalHint,
            'default_serving_label' => $serving?->label,
            'source_name' => $food->source_name,
            'source_license' => $food->source_license,
            'source_attribution' => $food->source_attribution,
            'attribution_line' => $presentation['attribution_line'],
            'nutrition_disclaimer' => $presentation['nutrition_disclaimer'],
            'review_level_label' => $presentation['review_level_label'],
            'use_count' => (int) ($freqMap[(int) $food->id] ?? 0),
        ];
    }

    private function applyFilter($query, string $filter, ?string $brand): void
    {
        switch ($filter) {
            case 'Plates':
                $query->where('catalogue_type', 'complete_plate');
                break;
            case 'Home-cooked':
                $query->where('catalogue_type', 'home_dish');
                break;
            case 'Packaged':
                $query->whereIn('catalogue_type', ['packaged_off', 'brand_checked']);
                if ($brand) {
                    $query->where('brand', $brand);
                }
                break;
            case 'Non-veg':
                // Exclude IFCT-full like original All/Non-veg pool; name filter applied in PHP.
                $query->where('catalogue_type', '!=', 'raw_ifct_full');
                break;
            case 'All':
            default:
                // Original All excludes full IFCT list.
                $query->where('catalogue_type', '!=', 'raw_ifct_full');
                break;
        }
    }

    /**
     * @param  array<string, list<string>>  $syn
     * @return list<list<string>>
     */
    private function queryWords(string $query, array $syn): array
    {
        $normalized = $this->normalize($query);
        $parts = array_values(array_filter(explode(' ', trim($normalized))));
        $stop = array_fill_keys(self::STOP, true);
        $words = [];
        foreach ($parts as $part) {
            if ($part === '' || isset($stop[$part])) {
                continue;
            }
            $alts = $syn[$part] ?? [$part];
            $words[] = array_values(array_unique(array_map(fn ($w) => $this->strip((string) $w), $alts)));
        }

        return $words;
    }

    /**
     * @param  list<list<string>>  $words
     */
    private function matchesAllWords(NutritionFood $food, array $words): bool
    {
        $hay = $this->searchHaystack($food);
        foreach ($words as $alts) {
            if (! $this->hit($hay, $alts)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<list<string>>  $words
     */
    private function matchedWordCount(NutritionFood $food, array $words): int
    {
        $hay = $this->searchHaystack($food);
        $n = 0;
        foreach ($words as $alts) {
            if ($this->hit($hay, $alts)) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  list<list<string>>  $words
     * @param  array<string, int>  $freqMap
     * @param  array<string, bool>  $priority
     */
    private function score(NutritionFood $food, string $query, array $words, array $freqMap, array $priority): float
    {
        $type = (string) $food->catalogue_type;
        $s = (self::RANK[$type] ?? 5) * 10;
        $hay = $this->searchHaystack($food);
        $n = trim($this->normalize($food->name));
        $qq = implode(' ', array_map(fn ($a) => $this->strip($a[0] ?? ''), $words));

        if ($n === $qq) {
            $s -= 60;
        } elseif (str_starts_with($n, $qq)) {
            $s -= 40;
        } elseif (str_contains($hay, ' '.$qq)) {
            $s -= 20;
        }

        $s -= $this->matchedWordCount($food, $words) * 6;
        foreach ($words as $alts) {
            $token = $this->strip($alts[0] ?? '');
            if ($token !== '' && str_contains($hay, ' '.$token.' ')) {
                $s -= 8;
            }
        }

        $clientId = (string) $food->client_food_id;
        $isPri = isset($priority[mb_strtolower((string) $food->name)])
            || (($type === 'raw_household' || $type === 'common_food') && preg_match('/^[SN]\d/', $clientId))
            || ($type === 'home_dish' && isset($priority[mb_strtolower((string) $food->name)]));
        if ($isPri) {
            $s -= 50;
        }

        $fq = (int) ($freqMap[(int) $food->id] ?? 0);
        $s -= min($fq, 12) * 12;
        $s += min(mb_strlen((string) $food->name), 80) / 20;

        return $s;
    }

    private function searchHaystack(NutritionFood $food): string
    {
        return $this->normalize(trim($food->name.' '.($food->brand ?? '')));
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value);
        if (class_exists(\Normalizer::class)) {
            $value = \Normalizer::normalize($value, \Normalizer::FORM_D) ?: $value;
        }
        $value = preg_replace('/\p{Mn}/u', '', $value) ?? $value;
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value;
        $parts = array_filter(explode(' ', trim($value)));
        $parts = array_map(fn ($w) => $this->strip($w), $parts);

        return ' '.implode(' ', $parts).' ';
    }

    private function strip(string $w): string
    {
        $len = strlen($w);
        if ($len > 4 && preg_match('/ies$/', $w)) {
            return substr($w, 0, -3).'y';
        }
        if ($len > 3 && preg_match('/(ch|sh|x|s)es$/', $w)) {
            return substr($w, 0, -2);
        }
        if ($len > 3 && preg_match('/[^s]s$/', $w)) {
            return substr($w, 0, -1);
        }

        return $w;
    }

    /**
     * @param  list<string>  $alts
     */
    private function hit(string $haystack, array $alts): bool
    {
        foreach ($alts as $a) {
            $t = $this->strip($a);
            if ($t !== '' && str_contains($haystack, ' '.$t)) {
                return true;
            }
        }

        return false;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @return array<string, list<string>>
     */
    private function synonymDictionary(): array
    {
        return cache()->remember('nutrition.html.search_synonyms', 3600, function () {
            try {
                return $this->htmlMetadata->extract()['search_synonyms'] ?? [];
            } catch (\Throwable) {
                return [];
            }
        });
    }

    /**
     * Original HTML NVRX/VGRX filter — used for the Non-veg chip only; not stored on foods.
     */
    private function isNonVegName(string $name): bool
    {
        $nv = (bool) preg_match(
            '/\b(chicken|mutton|lamb|fish|prawns?|shrimps?|eggs?|keema|kheema|meat|bacon|ham|sausages?|crab|tuna|salmon|pork|beef|anda|ande|machli|maach|jhinga|murgh?|gosht|seafood|pepperoni|salami|omelette|omlet|bhurji|nargisi)\b/i',
            $name
        );
        if (! $nv) {
            return false;
        }

        return ! preg_match('/eggless|without egg|eggplant|vegetarian egg|vegeterian|egg ?free|mayonnaise without/i', $name);
    }
}
