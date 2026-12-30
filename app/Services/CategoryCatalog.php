<?php

namespace App\Services;

use App\Models\CategoryTool;
use App\Models\ExpertCategory;
use App\Models\Service;
use App\Models\SubService;
use App\Models\Tool;
use App\Support\Catalogue\YuktiOneCatalogueProfessionalMapping;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Database-driven Category queries for homepage, Explore Tools, and discovery.
 * Product Category rows live in the `services` table.
 */
class CategoryCatalog
{
    /**
     * Fallback presentation when DB categories are empty (pre-seed / tests).
     *
     * @var array<string, array{label: string, tone: string, icon: string}>
     */
    public const FALLBACK_CATEGORIES = ToolsCatalog::CATEGORIES;

    /**
     * Legacy public hub / tools slugs → canonical Category slug.
     *
     * @var array<string, string>
     */
    public const SLUG_ALIASES = [
        'mental-health' => 'mental-wellness',
        'career-business' => 'career-counselling',
        'money-finance' => 'finance-and-investments',
        'parenting' => 'mental-wellness',
        'spirituality' => 'mental-wellness',
        'health-wellness' => 'physical-fitness',
        'relationships' => 'mental-wellness',
        'lifestyle' => 'mental-wellness',
        'creativity' => 'mental-wellness',
        'nutrition-fitness' => 'nutrition-and-diet',
        'astrology-tarot' => 'astrology',
        'nutrition' => 'nutrition-and-diet',
        'fitness' => 'physical-fitness',
        'tax-matters' => 'tax-consulting',
        'investments' => 'finance-and-investments',
        'tarot' => 'tarot-reading',
        'consult-psychologists' => 'mental-wellness',
        'psychologists' => 'mental-wellness',
        'psychologist' => 'mental-wellness',
        'consult-nutritionists' => 'nutrition-and-diet',
        'nutritionists' => 'nutrition-and-diet',
        'nutritionist' => 'nutrition-and-diet',
        'consult-physical-trainers' => 'physical-fitness',
        'physical-trainers' => 'physical-fitness',
        'consult-career-counsellor' => 'career-counselling',
        'career-counsellor' => 'career-counselling',
        'consult-business-counsellor' => 'business-consulting',
        'business-counsellor' => 'business-consulting',
        'consult-accounting-tax' => 'tax-consulting',
        'consult-financial-experts' => 'finance-and-investments',
        'financial-experts' => 'finance-and-investments',
        'consult-estate-will' => 'finance-and-investments',
        'consult-astrologers' => 'astrology',
        'astrologers' => 'astrology',
        'astrologer' => 'astrology',
    ];

    /**
     * Legacy public slugs with no catalogue hub — send visitors to All Categories.
     *
     * @var list<string>
     */
    public const PUBLIC_INDEX_REDIRECT_SLUGS = [
        'consult-interior-designers',
        'interior-designers',
        'interior-designer',
        'consult-influencers',
        'influencers',
        'influencer',
        'consult-image-consultant',
        'image-consultant',
        'image-consultants',
    ];

    /**
     * Compound legacy keys that expand to multiple categories.
     *
     * @var array<string, list<string>>
     */
    public const GROUP_ALIASES = ToolsCatalog::CATEGORY_GROUP_ALIASES;

    /**
     * Default discovery needles for the nine client categories.
     *
     * @var array<string, list<string>>
     */
    public const DEFAULT_NEEDLES = [
        'mental-wellness' => ['mental', 'psycholog', 'psychiatr', 'mindset', 'therap', 'parent', 'child', 'spirit', 'meditat'],
        'career-counselling' => ['career', 'job', 'coach', 'counsel'],
        'nutrition-and-diet' => ['nutrition', 'diet', 'food', 'weight'],
        'physical-fitness' => ['fitness', 'workout', 'trainer', 'yoga', 'zumba'],
        'astrology' => ['astro', 'horoscope', 'vastu', 'kundli'],
        'tarot-reading' => ['tarot'],
        'business-consulting' => ['business', 'consult', 'cfo', 'marketing'],
        'tax-consulting' => ['tax', 'account', 'gst', 'itr'],
        'finance-and-investments' => ['finance', 'money', 'invest', 'estate', 'insurance', 'mutual'],
        'nutrition' => ['nutrition', 'diet', 'food'],
        'fitness' => ['fitness', 'workout', 'trainer', 'yoga'],
        'tarot' => ['tarot'],
        'tax-matters' => ['tax', 'account'],
        'investments' => ['finance', 'money', 'invest', 'estate'],
    ];

    /**
     * Default tones / icons for presentation when DB fields are empty.
     *
     * @var array<string, array{tone: string, icon: string}>
     */
    public const DEFAULT_PRESENTATION = [
        'mental-wellness' => ['tone' => 'mint', 'icon' => 'lotus'],
        'career-counselling' => ['tone' => 'lilac', 'icon' => 'career'],
        'nutrition-and-diet' => ['tone' => 'mint', 'icon' => 'nutrition'],
        'physical-fitness' => ['tone' => 'mint', 'icon' => 'fitness'],
        'astrology' => ['tone' => 'lavender', 'icon' => 'moon'],
        'tarot-reading' => ['tone' => 'lavender', 'icon' => 'tarot'],
        'business-consulting' => ['tone' => 'lilac', 'icon' => 'chart'],
        'tax-consulting' => ['tone' => 'cream', 'icon' => 'coins'],
        'finance-and-investments' => ['tone' => 'cream', 'icon' => 'finance'],
        'nutrition' => ['tone' => 'mint', 'icon' => 'nutrition'],
        'fitness' => ['tone' => 'mint', 'icon' => 'fitness'],
        'tarot' => ['tone' => 'lavender', 'icon' => 'tarot'],
        'tax-matters' => ['tone' => 'cream', 'icon' => 'coins'],
        'investments' => ['tone' => 'cream', 'icon' => 'finance'],
    ];

    /**
     * @return list<array{slug: string, name: string, whatsapp_code: ?string, url: string}>
     */
    public function catalogueSubcategoriesForSlug(string $slug): array
    {
        if (! Schema::hasTable('sub_services') || ! Schema::hasColumn('sub_services', 'whatsapp_code')) {
            return [];
        }
        $service = $this->findBySlug($this->canonicalizeSlug($slug) ?? $slug);
        if (! $service) {
            return [];
        }

        return $service->subServices()
            ->active()
            ->ordered()
            ->get(['slug', 'name', 'whatsapp_code'])
            ->map(fn ($sub) => [
                'slug' => (string) $sub->slug,
                'name' => (string) $sub->name,
                'whatsapp_code' => $sub->whatsapp_code,
                'url' => route('categories.show', ['category' => $service->slug, 'sub' => $sub->slug]),
            ])
            ->values()
            ->all();
    }

    private static ?bool $categoriesAvailable = null;

    private static ?bool $categoryToolTable = null;

    public function categoriesAvailable(): bool
    {
        return self::$categoriesAvailable ??= Schema::hasTable('services')
            && Schema::hasColumn('services', 'show_on_homepage');
    }

    /**
     * Canonical public hub slugs (9 catalogue categories).
     *
     * @return list<string>
     */
    public static function catalogueHubSlugs(): array
    {
        return collect(YuktiOneServiceCatalogue::categories())->pluck('slug')->all();
    }

    public function isCatalogueHubSlug(?string $slug): bool
    {
        if ($slug === null || $slug === '') {
            return false;
        }

        return in_array($slug, self::catalogueHubSlugs(), true);
    }

    /**
     * Public category hubs from the services table, in catalogue order.
     *
     * @return Collection<int, Service>
     */
    public function publicHubs(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return Cache::remember('yuktione.catalog.public-hubs', 300, function () {
            $slugs = self::catalogueHubSlugs();
            $rows = Service::query()
                ->active()
                ->whereIn('slug', $slugs)
                ->get()
                ->keyBy('slug');

            return collect($slugs)
                ->map(fn (string $slug) => $rows->get($slug))
                ->filter()
                ->values();
        });
    }

    /**
     * Resolve a public category request to a catalogue hub slug.
     * Returns null when the slug is unknown or should not render a category page.
     */
    public function publicHubSlug(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        if (in_array($slug, self::PUBLIC_INDEX_REDIRECT_SLUGS, true)) {
            return null;
        }

        $canonical = $this->canonicalizeSlug($slug) ?? $slug;
        if ($this->isCatalogueHubSlug($canonical) && $this->publicHubs()->contains(fn (Service $hub) => $hub->slug === $canonical)) {
            return $canonical;
        }

        return null;
    }

    public function shouldRedirectPublicCategoryToIndex(?string $slug): bool
    {
        return is_string($slug) && in_array($slug, self::PUBLIC_INDEX_REDIRECT_SLUGS, true);
    }

    /**
     * Active expert categories that match the 9 catalogue hubs (registration).
     *
     * @return Collection<int, ExpertCategory>
     */
    public function registrationHubs(): Collection
    {
        if (! Schema::hasTable('expert_categories')) {
            return collect();
        }

        $slugs = self::catalogueHubSlugs();
        $rows = ExpertCategory::query()
            ->active()
            ->whereIn('slug', $slugs)
            ->ordered()
            ->get(['id', 'name', 'slug', 'booking_mode']);

        $bySlug = $rows->keyBy('slug');

        return collect($slugs)
            ->map(fn (string $slug) => $bySlug->get($slug))
            ->filter()
            ->values();
    }

    /**
     * Catalogue subcategory options for professional registration.
     *
     * @return list<array{id: int, name: string, slug: string}>
     */
    public function registrationConsultationOptions(int $categoryId): array
    {
        $hub = $this->registrationHubs()->firstWhere('id', $categoryId);
        if (! $hub) {
            return [];
        }

        $service = $this->findBySlug($hub->slug);
        if (! $service || ! Schema::hasTable('sub_services')) {
            return [];
        }

        return $service->subServices()
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug'])
            ->map(fn (SubService $sub) => [
                'id' => (int) $sub->id,
                'name' => (string) $sub->name,
                'slug' => (string) $sub->slug,
            ])
            ->values()
            ->all();
    }

    /**
     * Bookable consultation offering IDs that belong to a catalogue hub.
     *
     * @return list<int>
     */
    public function bookableServiceIdsForHub(string $hubSlug): array
    {
        [$slugs, $names] = $this->consultationOfferingMatchKeysForHub($hubSlug);
        if ($slugs === [] && $names === []) {
            return [];
        }

        return Service::query()
            ->bookableActive()
            ->where(function ($query) use ($slugs, $names) {
                if ($slugs !== []) {
                    $query->whereIn('slug', $slugs);
                }
                if ($names !== []) {
                    $method = $slugs !== [] ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('name', $names);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Activate legacy consultation offering rows for a catalogue hub and attach the hub expert category.
     */
    public function ensureActiveConsultationOfferingsForHub(string $hubSlug): int
    {
        if (! Schema::hasTable('expert_categories')) {
            return 0;
        }

        $expert = ExpertCategory::query()->where('slug', $hubSlug)->first();
        if (! $expert) {
            return 0;
        }

        [$slugs, $names] = $this->consultationOfferingMatchKeysForHub($hubSlug);
        if ($slugs === [] && $names === []) {
            return 0;
        }

        return Service::query()
            ->bookable()
            ->where(function ($query) use ($slugs, $names) {
                if ($slugs !== []) {
                    $query->whereIn('slug', $slugs);
                }
                if ($names !== []) {
                    $method = $slugs !== [] ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('name', $names);
                }
            })
            ->update([
                'status' => 'active',
                'expert_category_id' => $expert->id,
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array{0: list<string>, 1: list<string>}
     */
    private function consultationOfferingMatchKeysForHub(string $hubSlug): array
    {
        $keys = [];
        $slugs = [];
        $names = [];
        foreach (YuktiOneCatalogueProfessionalMapping::rules() as $rule) {
            if (($rule['category_slug'] ?? '') !== $hubSlug) {
                continue;
            }
            foreach ($rule['offering_keys'] ?? [] as $key) {
                $keys[] = $key;
            }
            foreach ($rule['service_slugs'] ?? [] as $slug) {
                $slugs[] = $slug;
            }
            foreach ($rule['service_names'] ?? [] as $name) {
                $names[] = $name;
            }
        }

        $offerings = \App\Support\Experts\ExpertConsultationCatalogue::CONSULTATION_OFFERINGS;
        foreach ($offerings as $offering) {
            if (in_array($offering['key'], $keys, true)) {
                $slugs = array_merge($slugs, $offering['slugs']);
                $names = array_merge($names, $offering['names']);
            }
        }

        return [
            array_values(array_unique(array_filter($slugs))),
            array_values(array_unique(array_filter($names))),
        ];
    }

    /**
     * Primary bookable offering used when a new applicant picks a catalogue subcategory.
     */
    public function primaryBookableOfferingForHub(string $hubSlug): ?Service
    {
        $ids = $this->bookableServiceIdsForHub($hubSlug);
        if ($ids === []) {
            return null;
        }

        return Service::query()->bookableActive()->whereIn('id', $ids)->orderBy('display_order')->orderBy('id')->first();
    }

    public function catalogueSubcategoryForHub(int $subId, string $hubSlug): ?SubService
    {
        $hub = $this->findBySlug($hubSlug);
        if (! $hub || ! Schema::hasTable('sub_services')) {
            return null;
        }

        return SubService::query()
            ->active()
            ->where('service_id', $hub->id)
            ->whereKey($subId)
            ->first();
    }

    /**
     * @return Collection<int, Service>
     */
    public function allActive(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return Cache::remember('yuktione.catalog.categories', 300, function () {
            return Service::query()->active()->ordered()->get();
        });
    }

    /**
     * @return Collection<int, Service>
     */
    public function forHomepage(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return $this->publicHubs();
    }

    /**
     * Canonical Category Management slugs used by Explore Tools filters.
     *
     * @return list<string>
     */
    public static function toolsCategorySlugs(): array
    {
        return array_keys(self::DEFAULT_PRESENTATION);
    }

    /**
     * @return Collection<int, Service>
     */
    public function forExploreTools(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return Cache::remember('yuktione.catalog.explore-tool-categories', 300, function () {
            // Honour admin Explore Tools visibility, including non-canonical custom slugs.
            // Legacy SEO rows stay out unless an admin explicitly enables show_in_explore_tools.
            return Service::query()
                ->exploreTools()
                ->ordered()
                ->get();
        });
    }

    /**
     * Presentation map keyed by slug for ToolsCatalog / views.
     *
     * @return array<string, array{label: string, tone: string, icon: string, id?: int}>
     */
    public function toolsCategoryMap(): array
    {
        $rows = $this->forExploreTools();
        if ($rows->isEmpty()) {
            return self::FALLBACK_CATEGORIES;
        }

        $map = [];
        foreach ($rows as $category) {
            $presentation = self::DEFAULT_PRESENTATION[$category->slug] ?? ['tone' => 'mint', 'icon' => 'leaf'];
            $map[$category->slug] = [
                'label' => $category->name,
                'tone' => $category->tone ?: $presentation['tone'],
                'icon' => $category->icon_name ?: $presentation['icon'],
                'id' => $category->id,
            ];
        }

        return $map;
    }

    /**
     * Discovery map for ExploreCatalog-compatible consumers.
     *
     * @return array<string, array{label: string, tone: string, icon: string, needles: list<string>}>
     */
    public function discoveryCategoryMap(): array
    {
        $rows = $this->publicHubs();
        if ($rows->isEmpty()) {
            $legacy = [];
            foreach (self::catalogueHubSlugs() as $slug) {
                $presentation = self::DEFAULT_PRESENTATION[$slug] ?? ['tone' => 'mint', 'icon' => 'leaf'];
                $legacy[$slug] = [
                    'label' => self::FALLBACK_CATEGORIES[$slug]['label'] ?? $slug,
                    'tone' => $presentation['tone'],
                    'icon' => $presentation['icon'],
                    'needles' => self::DEFAULT_NEEDLES[$slug] ?? [],
                ];
            }

            return $legacy;
        }

        $map = [];
        foreach ($rows as $category) {
            $presentation = self::DEFAULT_PRESENTATION[$category->slug] ?? ['tone' => 'mint', 'icon' => 'leaf'];
            $map[$category->slug] = [
                'label' => $category->name,
                'tone' => $category->tone ?: $presentation['tone'],
                'icon' => $category->icon_name ?: $presentation['icon'],
                'needles' => is_array($category->discovery_needles) && $category->discovery_needles !== []
                    ? $category->discovery_needles
                    : (self::DEFAULT_NEEDLES[$category->slug] ?? []),
            ];
        }

        return $map;
    }

    public function findBySlug(string $slug): ?Service
    {
        $canonical = $this->canonicalizeSlug($slug) ?? $slug;

        if (! $this->categoriesAvailable()) {
            return null;
        }

        return Service::query()->where('slug', $canonical)->first();
    }

    public function canonicalizeSlug(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        if (isset(self::GROUP_ALIASES[$slug])) {
            return self::GROUP_ALIASES[$slug][0] ?? null;
        }

        return self::SLUG_ALIASES[$slug] ?? $slug;
    }

    /**
     * Expand a request category (including compound aliases) to tool category slugs.
     *
     * @return list<string>
     */
    public function expandToToolSlugs(?string $slug): array
    {
        if ($slug === null || $slug === '') {
            return [];
        }

        if (isset(self::GROUP_ALIASES[$slug])) {
            return self::GROUP_ALIASES[$slug];
        }

        $canonical = $this->canonicalizeSlug($slug);

        return $canonical ? [$canonical] : [];
    }

    /**
     * tool slug => category slug from pivot (with TOOL_PLACEMENT fallback).
     *
     * @return array<string, string>
     */
    public function toolCategoryPlacement(): array
    {
        if (! (self::$categoryToolTable ??= Schema::hasTable('category_tool'))) {
            return $this->legacyToolPlacement();
        }

        return Cache::remember('yuktione.catalog.category-tool-map', 300, function () {
            $pivot = CategoryTool::query()
                ->where('is_visible', true)
                ->with(['category:id,slug', 'tool:id,slug'])
                ->orderBy('display_order')
                ->get();

            if ($pivot->isEmpty()) {
                return $this->legacyToolPlacement();
            }

            $map = [];
            foreach ($pivot as $row) {
                if (! $row->tool || ! $row->category) {
                    continue;
                }
                // First assignment wins (lowest display_order).
                if (! isset($map[$row->tool->slug])) {
                    $map[$row->tool->slug] = $row->category->slug;
                }
            }

            return $map !== [] ? $map : $this->legacyToolPlacement();
        });
    }

    /**
     * @return array<string, string>
     */
    private function legacyToolPlacement(): array
    {
        $map = [];
        foreach (ToolsCatalog::legacyToolPlacement() as $toolSlug => $meta) {
            $map[$toolSlug] = $meta['tools'];
        }

        return $map;
    }

    public function redirectTargetForLegacySlug(string $slug): ?string
    {
        if (isset(self::GROUP_ALIASES[$slug])) {
            return self::GROUP_ALIASES[$slug][0] ?? null;
        }

        if (isset(self::SLUG_ALIASES[$slug])) {
            return self::SLUG_ALIASES[$slug];
        }

        return null;
    }
}
