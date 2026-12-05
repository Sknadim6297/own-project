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
     * Dot-separated style matches the All Categories card reference.
     */
    public const SHORT_BLURBS = [
        'mental-health' => 'Calm • Heal • Thrive',
        'mental-wellness' => 'Calm • Heal • Thrive',
        'astrology-tarot' => 'Align • Reflect • Guide',
        'astrology' => 'Align • Reflect • Guide',
        'tarot' => 'Draw • Reflect • Clarify',
        'relationships' => 'Connect • Care • Grow',
        'career-business' => 'Plan • Grow • Transition',
        'career-counselling' => 'Plan • Grow • Transition',
        'money-finance' => 'Save • Plan • Grow',
        'investments' => 'Invest • Build • Grow',
        'tax-matters' => 'File • Plan • Protect',
        'health-wellness' => 'Move • Restore • Balance',
        'fitness' => 'Move • Strengthen • Balance',
        'parenting' => 'Guide • Support • Nurture',
        'lifestyle' => 'Live • Balance • Enjoy',
        'spirituality' => 'Pause • Reflect • Centre',
        'creativity' => 'Explore • Create • Express',
        'nutrition-fitness' => 'Eat • Nourish • Glow',
        'nutrition' => 'Eat • Nourish • Glow',
        'business-consulting' => 'Build • Scale • Lead',
    ];

    /**
     * Curated product art for hub cards (reference-style studio shots).
     *
     * @var array<string, string>
     */
    public const CARD_ART = [
        'mental-wellness' => 'mental.jpg',
        'mental-health' => 'mental.jpg',
        'career-counselling' => 'career.jpg',
        'career-business' => 'career.jpg',
        'nutrition' => 'nutrition.jpg',
        'nutrition-fitness' => 'nutrition.jpg',
        'fitness' => 'fitness.jpg',
        'health-wellness' => 'fitness.jpg',
        'astrology' => 'astrology.jpg',
        'astrology-tarot' => 'astrology.jpg',
        'tarot' => 'tarot.jpg',
        'business-consulting' => 'business.jpg',
        'tax-matters' => 'finance.jpg',
        'investments' => 'finance.jpg',
        'money-finance' => 'finance.jpg',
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
            $configuredImage = $this->configuredImageUrl($service?->image, $service?->icon_path);
            $icon = (string) ($meta['icon'] ?? 'leaf');
            $blurb = self::SHORT_BLURBS[$slug]
                ?? self::SHORT_BLURBS[$this->exploreKeyForSlug($slug)]
                ?? $this->blurbForLabel($label, $icon);

            $rows[] = [
                'slug' => $slug,
                'label' => $label,
                'tone' => $meta['tone'] ?? 'mint',
                'photo_tone' => self::PHOTO_TONES[$slug] ?? self::PHOTO_TONES[$this->exploreKeyForSlug($slug)] ?? 'magenta',
                'icon' => $this->iconForCard($slug, $label, $icon),
                'image' => null,
                'image_url' => $this->cardImageUrl($slug, $label, $icon, $configuredImage),
                'blurb' => $blurb,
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
     * Prefer admin-panel category images; fall back to curated studio art only when none set / missing on disk.
     */
    private function cardImageUrl(string $slug, string $label, string $icon, ?string $configured): ?string
    {
        if ($configured !== null && $configured !== '') {
            if (preg_match('#^https?://#i', $configured) === 1) {
                return $configured;
            }

            if (str_starts_with($configured, '/storage/')) {
                $relative = ltrim(substr($configured, strlen('/storage/')), '/');
                if (is_file(storage_path('app/public/'.$relative))) {
                    return $configured;
                }
            } else {
                return $configured;
            }
        }

        $art = self::CARD_ART[$slug]
            ?? self::CARD_ART[$this->exploreKeyForSlug($slug)]
            ?? $this->cardArtForLabel($label, $icon);

        if ($art !== null) {
            return asset('frontend/assets/img/categories/'.$art);
        }

        return null;
    }

    private function cardArtForLabel(string $label, string $icon): ?string
    {
        $hay = Str::lower($label.' '.$icon);

        return match (true) {
            str_contains($hay, 'astrolog') => 'astrology.jpg',
            str_contains($hay, 'tarot') => 'tarot.jpg',
            str_contains($hay, 'nutrition') || str_contains($hay, 'food') || str_contains($hay, 'diet') => 'nutrition.jpg',
            str_contains($hay, 'fitness') || str_contains($hay, 'trainer') || str_contains($hay, 'yoga') || str_contains($hay, 'physical') => 'fitness.jpg',
            str_contains($hay, 'psycholog') || str_contains($hay, 'mental') || str_contains($hay, 'wellness') || str_contains($hay, 'therap') => 'mental.jpg',
            str_contains($hay, 'tax') || str_contains($hay, 'account') || str_contains($hay, 'invest') || str_contains($hay, 'financ') || str_contains($hay, 'estate') || str_contains($hay, 'will') => 'finance.jpg',
            str_contains($hay, 'interior') || str_contains($hay, 'image consultant') || str_contains($hay, 'influencer') || str_contains($hay, 'design') => 'business.jpg',
            str_contains($hay, 'business') || str_contains($hay, 'consult') => 'business.jpg',
            str_contains($hay, 'career') || str_contains($hay, 'counsel') || $icon === 'career' || $icon === 'briefcase' => 'career.jpg',
            default => 'career.jpg',
        };
    }

    private function iconForCard(string $slug, string $label, string $icon): string
    {
        $hay = Str::lower($label.' '.$slug);

        return match (true) {
            str_contains($hay, 'astrolog') => 'moon',
            str_contains($hay, 'tarot') => 'tarot',
            str_contains($hay, 'nutrition') || str_contains($hay, 'food') => 'nutrition',
            str_contains($hay, 'fitness') || str_contains($hay, 'trainer') || str_contains($hay, 'physical') => 'fitness',
            str_contains($hay, 'psycholog') || str_contains($hay, 'mental') || str_contains($hay, 'wellness') => 'lotus',
            str_contains($hay, 'tax') || str_contains($hay, 'account') || str_contains($hay, 'invest') || str_contains($hay, 'financ') => 'finance',
            str_contains($hay, 'business') => 'chart',
            str_contains($hay, 'career') || str_contains($hay, 'counsel') => 'career',
            default => $icon !== '' ? $icon : 'career',
        };
    }

    private function blurbForLabel(string $label, string $icon): string
    {
        $hay = Str::lower($label.' '.$icon);

        return match (true) {
            str_contains($hay, 'astrolog') => 'Align • Reflect • Guide',
            str_contains($hay, 'tarot') => 'Draw • Reflect • Clarify',
            str_contains($hay, 'nutrition') || str_contains($hay, 'food') => 'Eat • Nourish • Glow',
            str_contains($hay, 'fitness') || str_contains($hay, 'trainer') || str_contains($hay, 'physical') => 'Move • Strengthen • Balance',
            str_contains($hay, 'psycholog') || str_contains($hay, 'mental') || str_contains($hay, 'wellness') => 'Calm • Heal • Thrive',
            str_contains($hay, 'tax') || str_contains($hay, 'account') || str_contains($hay, 'financ') || str_contains($hay, 'estate') || str_contains($hay, 'will') => 'Save • Plan • Grow',
            str_contains($hay, 'interior') || str_contains($hay, 'design') || str_contains($hay, 'influencer') || str_contains($hay, 'image') => 'Style • Create • Inspire',
            str_contains($hay, 'business') => 'Build • Scale • Lead',
            str_contains($hay, 'career') || str_contains($hay, 'counsel') => 'Plan • Grow • Transition',
            default => 'Explore • Learn • Grow',
        };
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
                return $path;
            }
            if (str_starts_with($path, 'storage/')) {
                return '/storage/'.ltrim(substr($path, strlen('storage/')), '/');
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

            // Admin Service / Category uploads are stored on the public disk.
            // Trust the DB path so /categories prefers admin images over curated art.
            return '/storage/'.ltrim($path, '/');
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
