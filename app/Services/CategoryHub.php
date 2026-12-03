<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
// CategoryCatalog provides DB-backed discovery maps.

/**
 * Public All Categories hub built on existing ExploreCatalog + ToolsCatalog mappings.
 * Does not invent DB relationships; reuses needle-based category keys already used on the site.
 */
class CategoryHub
{
    /**
     * Public display labels (screenshot-aligned). Keys match ExploreCatalog::CATEGORIES.
     */
    public const DISPLAY_LABELS = [
        'mental-health' => 'Mental Wellbeing',
        'astrology-tarot' => 'Astrology & Tarot',
        'relationships' => 'Relationships',
        'career-business' => 'Career',
        'money-finance' => 'Finance',
        'health-wellness' => 'Health & Wellness',
        'parenting' => 'Parenting',
        'lifestyle' => 'Lifestyle & More',
        'spirituality' => 'Spirituality',
        'creativity' => 'Creativity',
        'nutrition-fitness' => 'Nutrition & Fitness',
    ];

    /**
     * Short, brand-safe taglines for category detail headers.
     * Keys cover ExploreCatalog slugs and canonical Service category slugs.
     */
    public const TAGLINES = [
        'mental-health' => 'Support for a calmer, stronger you',
        'mental-wellness' => 'Support for a calmer, stronger you',
        'astrology-tarot' => 'Reflective insight for clarity and direction',
        'astrology' => 'Reflective insight for clarity and direction',
        'tarot' => 'Reflective insight for clarity and direction',
        'relationships' => 'Guidance for healthier, more connected bonds',
        'career-business' => 'Clarity for work, growth, and next steps',
        'career-counselling' => 'Clarity for work, growth, and next steps',
        'money-finance' => 'Practical support for calmer money decisions',
        'tax-matters' => 'Practical support for calmer money decisions',
        'investments' => 'Practical support for calmer money decisions',
        'health-wellness' => 'Everyday wellness for a brighter balance',
        'fitness' => 'Everyday wellness for a brighter balance',
        'parenting' => 'Support for raising children with confidence',
        'lifestyle' => 'Inspiration for living with intention',
        'spirituality' => 'Space for grounding, meaning, and stillness',
        'creativity' => 'Spark ideas and creative momentum',
        'nutrition-fitness' => 'Fuel and movement for a healthier you',
        'nutrition' => 'Fuel and movement for a healthier you',
        'business-consulting' => 'Clarity for work, growth, and next steps',
    ];

    /**
     * Legacy Explore photo map (kept for reference / other callers).
     * All Categories hub cards no longer use these — only admin-uploaded images.
     */
    public const IMAGES = [
        'mental-health' => 'cat-stones.jpg',
        'mental-wellness' => 'cat-stones.jpg',
        'astrology-tarot' => 'cat-moon.jpg',
        'astrology' => 'cat-moon.jpg',
        'tarot' => 'cat-moon.jpg',
        'relationships' => 'cat-heart.jpg',
        'career-business' => 'cat-career.jpg',
        'career-counselling' => 'cat-career.jpg',
        'money-finance' => 'cat-growth.jpg',
        'investments' => 'cat-growth.jpg',
        'tax-matters' => 'cat-growth.jpg',
        'health-wellness' => 'cat-health.jpg',
        'fitness' => 'cat-health.jpg',
        'parenting' => 'cat-parent.jpg',
        'lifestyle' => 'cat-lifestyle.jpg',
        'spirituality' => 'cat-meditate.jpg',
        'creativity' => 'cat-create.jpg',
        'nutrition-fitness' => 'cat-fruit.jpg',
        'nutrition' => 'cat-fruit.jpg',
        'business-consulting' => 'cat-lotus.jpg',
    ];

    /**
     * Photo-card accent tones shared with the home "Explore by Need" strip.
     */
    public const PHOTO_TONES = [
        'mental-health' => 'violet',
        'mental-wellness' => 'violet',
        'astrology-tarot' => 'violet',
        'astrology' => 'violet',
        'tarot' => 'violet',
        'relationships' => 'magenta',
        'career-business' => 'blue',
        'career-counselling' => 'blue',
        'money-finance' => 'magenta',
        'investments' => 'magenta',
        'tax-matters' => 'magenta',
        'health-wellness' => 'green',
        'fitness' => 'green',
        'parenting' => 'amber',
        'lifestyle' => 'amber',
        'spirituality' => 'violet',
        'creativity' => 'blue',
        'nutrition-fitness' => 'green',
        'nutrition' => 'green',
        'business-consulting' => 'blue',
    ];

    /**
     * Compact blurbs for photo cards (home + All Categories).
     */
    public const SHORT_BLURBS = [
        'mental-health' => 'Calm mind, steady support',
        'mental-wellness' => 'Calm mind, steady support',
        'astrology-tarot' => 'Insight for your path',
        'astrology' => 'Insight for your path',
        'tarot' => 'Insight for your path',
        'relationships' => 'Connect with care',
        'career-business' => 'Clarity for work & growth',
        'career-counselling' => 'Clarity for work & growth',
        'money-finance' => 'Grow money with clarity',
        'investments' => 'Grow money with clarity',
        'tax-matters' => 'Grow money with clarity',
        'health-wellness' => 'Body care that lasts',
        'fitness' => 'Body care that lasts',
        'parenting' => 'Support for family life',
        'lifestyle' => 'Everyday better living',
        'spirituality' => 'Find quiet & meaning',
        'creativity' => 'Unlock your ideas',
        'nutrition-fitness' => 'Eat well, feel stronger',
        'nutrition' => 'Eat well, feel stronger',
        'business-consulting' => 'Clarity for work & growth',
    ];

    public function __construct(
        private readonly ExploreCatalog $explore,
        private readonly ToolsCatalog $tools,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?string $search = null): array
    {
        $search = Str::lower(trim(strip_tags((string) $search)));
        $catalog = app(CategoryCatalog::class);
        $discovery = $catalog->discoveryCategoryMap();
        $toolCounts = $this->tools->hubCategoryCounts();
        $expertCounts = $this->expertCountsByCategory();
        $programmeCounts = $this->programmeCountsByCategory();

        $rows = [];
        foreach ($discovery as $slug => $meta) {
            $label = (string) ($meta['label'] ?? self::DISPLAY_LABELS[$slug] ?? $slug);
            if ($search !== '' && ! str_contains(Str::lower($label.' '.$slug), $search)) {
                continue;
            }

            $tools = (int) ($toolCounts[$slug] ?? 0);
            $experts = (int) ($expertCounts[$slug] ?? 0);
            $programmes = (int) ($programmeCounts[$slug] ?? 0);

            $service = $catalog->findBySlug($slug);
            // Public hub cards use only admin-uploaded category images — no stock/default art.
            $configuredImage = $this->configuredImageUrl($service?->image, $service?->icon_path);

            $rows[] = [
                'slug' => $slug,
                'label' => $label,
                'tone' => $meta['tone'] ?? 'mint',
                'photo_tone' => self::PHOTO_TONES[$slug] ?? self::PHOTO_TONES[$this->exploreKeyForSlug($slug)] ?? 'magenta',
                'icon' => $meta['icon'] ?? 'leaf',
                'image' => null,
                'image_url' => $configuredImage,
                'blurb' => self::SHORT_BLURBS[$slug] ?? self::SHORT_BLURBS[$this->exploreKeyForSlug($slug)] ?? ($meta['label'] ?? ''),
                'tagline' => self::TAGLINES[$slug] ?? '',
                'url' => route('categories.show', $slug),
                'counts' => [
                    'tools' => $tools,
                    'experts' => $experts,
                    'programmes' => $programmes,
                    'total' => $tools + $experts + $programmes,
                ],
            ];
        }

        return $rows;
    }

    /**
     * Prefer a reverse Explore alias when the canonical Service slug has no art key.
     */
    private function exploreKeyForSlug(string $slug): string
    {
        foreach (CategoryCatalog::SLUG_ALIASES as $legacy => $canonical) {
            if ($canonical === $slug) {
                return $legacy;
            }
        }

        return $slug;
    }

    private function configuredImageUrl(?string $image, ?string $iconPath): ?string
    {
        foreach ([$image, $iconPath] as $path) {
            $path = trim((string) $path);
            if ($path === '') {
                continue;
            }
            // Absolute remote URLs stay as-is.
            if (preg_match('#^https?://#i', $path) === 1) {
                return $path;
            }

            // Prefer root-relative URLs so images work on 127.0.0.1:8000 even when
            // APP_URL is http://localhost (or another host without the serve port).
            $path = str_replace('\\', '/', $path);
            if (str_starts_with($path, '/storage/')) {
                $diskRelative = ltrim(substr($path, strlen('/storage/')), '/');
                if (! is_file(storage_path('app/public/'.$diskRelative))) {
                    continue;
                }

                return $path;
            }
            if (str_starts_with($path, 'storage/')) {
                $diskRelative = ltrim(substr($path, strlen('storage/')), '/');
                if (! is_file(storage_path('app/public/'.$diskRelative))) {
                    continue;
                }

                return '/storage/'.$diskRelative;
            }
            if (str_starts_with($path, '/frontend/') || str_starts_with($path, 'frontend/')) {
                $publicRelative = ltrim($path, '/');
                if (! is_file(public_path($publicRelative))) {
                    continue;
                }

                return '/'.$publicRelative;
            }
            if (str_starts_with($path, '/')) {
                return $path;
            }

            $diskRelative = ltrim($path, '/');
            if (! is_file(storage_path('app/public/'.$diskRelative))) {
                continue;
            }

            return '/storage/'.$diskRelative;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $slug, string $tab = 'tools'): array
    {
        $catalog = app(CategoryCatalog::class);
        $canonical = $catalog->canonicalizeSlug($slug) ?? $slug;
        $discovery = $catalog->discoveryCategoryMap();

        if (! array_key_exists($canonical, $discovery) && ! array_key_exists($slug, ExploreCatalog::CATEGORIES)) {
            abort(404);
        }

        $meta = $discovery[$canonical] ?? ExploreCatalog::CATEGORIES[$slug] ?? ['label' => $canonical, 'tone' => 'mint', 'icon' => 'leaf'];
        $tab = $this->normalizeTab($tab);
        $label = (string) ($meta['label'] ?? self::DISPLAY_LABELS[$canonical] ?? $canonical);
        $service = $catalog->findBySlug($canonical);
        $description = $this->resolveDescription($canonical, $service, $label);

        $tools = $this->tools->forExploreCategory($canonical);
        try {
            $experts = $this->expertsForCategory($canonical);
        } catch (\Throwable) {
            $experts = collect();
        }
        try {
            $programmes = $this->programmesForCategory($canonical);
        } catch (\Throwable) {
            $programmes = collect();
        }

        return [
            'category' => [
                'slug' => $canonical,
                'label' => $label,
                'tone' => $meta['tone'] ?? 'mint',
                'icon' => $meta['icon'] ?? 'leaf',
                'description' => $description,
                'tagline' => $description,
            ],
            'tab' => $tab,
            'tabs' => $this->tabs(),
            'counts' => [
                'tools' => $tools->count(),
                'experts' => $experts->count(),
                'programmes' => $programmes->count(),
            ],
            'tools' => $tools,
            'experts' => $experts,
            'programmes' => $programmes,
            'programmesEnabled' => (bool) config('yuktione.programmes_enabled'),
        ];
    }

    /**
     * Prefer admin category copy; never repeat the category name as the lead.
     */
    private function resolveDescription(string $slug, mixed $service, string $label): string
    {
        $candidates = [];

        // Prefer explicit admin short copy, then curated brand lines, then SEO meta.
        if ($service) {
            $candidates[] = (string) ($service->short_description ?? '');
        }

        $candidates[] = self::TAGLINES[$slug] ?? '';
        $candidates[] = self::SHORT_BLURBS[$slug] ?? '';

        foreach (CategoryCatalog::SLUG_ALIASES as $legacy => $canonical) {
            if ($canonical !== $slug) {
                continue;
            }
            $candidates[] = self::TAGLINES[$legacy] ?? '';
            $candidates[] = self::SHORT_BLURBS[$legacy] ?? '';
        }

        if ($service) {
            $candidates[] = (string) ($service->meta_description ?? '');
        }

        $labelNorm = Str::lower(trim($label));

        foreach ($candidates as $raw) {
            $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $raw)) ?? '');
            if ($text === '') {
                continue;
            }
            if (Str::lower($text) === $labelNorm) {
                continue;
            }

            return Str::limit($text, 160, '…');
        }

        return '';
    }

    /**
     * @return array<string, string>
     */
    private function tabs(): array
    {
        return [
            'experts' => 'Experts',
            'tools' => 'Tools',
            'programmes' => 'Programmes',
        ];
    }

    private function normalizeTab(string $tab): string
    {
        $tab = Str::lower(trim($tab));
        $allowed = array_keys($this->tabs());

        return in_array($tab, $allowed, true) ? $tab : 'tools';
    }

    private function expertsForCategory(string $slug): Collection
    {
        return $this->collectBrowseCards([
            'type' => 'experts',
            'types' => ['experts'],
            'category' => $slug,
            'sort' => 'relevant',
        ], 'expert');
    }

    private function programmesForCategory(string $slug): Collection
    {
        if (! config('yuktione.programmes_enabled')) {
            return collect();
        }

        return $this->collectBrowseCards([
            'type' => 'programmes',
            'types' => ['programmes'],
            'category' => $slug,
            'sort' => 'newest',
        ], 'programme');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function collectBrowseCards(array $query, string $kind): Collection
    {
        $all = collect();
        $page = 1;
        $original = app('request');

        try {
            do {
                $request = Request::create('/gridlisting', 'GET', array_merge($query, ['page' => $page]));
                // LengthAwarePaginator resolves the page from the container request.
                app()->instance('request', $request);

                $browse = $this->explore->browse($request);
                /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $items */
                $items = $browse['items'];
                $batch = collect($items->items())
                    ->filter(fn ($card) => ($card['kind'] ?? null) === $kind)
                    ->values();
                $all = $all->concat($batch);
                $hasMore = $items->hasMorePages();
                $page++;
            } while ($hasMore && $page <= 12);
        } finally {
            app()->instance('request', $original);
        }

        return $all
            ->unique(fn ($card) => (string) ($card['url'] ?? ($card['title'] ?? '').'|'.($card['kind'] ?? '')))
            ->values();
    }

    /**
     * @return array<string, int>
     */
    private function expertCountsByCategory(): array
    {
        $definitions = app(CategoryCatalog::class)->discoveryCategoryMap();
        $out = array_fill_keys(array_keys($definitions !== [] ? $definitions : ExploreCatalog::CATEGORIES), 0);

        try {
            foreach (array_keys($out) as $slug) {
                $request = Request::create('/gridlisting', 'GET', [
                    'type' => 'experts',
                    'types' => ['experts'],
                    'category' => $slug,
                ]);
                $browse = $this->explore->browse($request);
                /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $items */
                $items = $browse['items'];
                $out[$slug] = (int) $items->total();
            }
        } catch (\Throwable) {
            // Missing expert tables in isolated tests — keep zero counts.
        }

        return $out;
    }

    /**
     * @return array<string, int>
     */
    private function programmeCountsByCategory(): array
    {
        $definitions = app(CategoryCatalog::class)->discoveryCategoryMap();
        $out = array_fill_keys(array_keys($definitions !== [] ? $definitions : ExploreCatalog::CATEGORIES), 0);

        if (! config('yuktione.programmes_enabled')) {
            return $out;
        }

        try {
            $request = Request::create('/gridlisting', 'GET', [
                'type' => 'programmes',
                'types' => ['programmes'],
            ]);
            $browse = $this->explore->browse($request);
            $counts = $browse['counts']['categories'] ?? [];

            foreach ($out as $slug => $_) {
                $out[$slug] = (int) ($counts[$slug] ?? 0);
            }
        } catch (\Throwable) {
            // Missing programme tables in isolated tests — keep zero counts.
        }

        return $out;
    }
}
