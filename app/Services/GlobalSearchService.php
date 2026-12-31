<?php

namespace App\Services;

use App\Helpers\ImageHelper;
use App\Models\AllEvent;
use App\Models\BlogPost;
use App\Models\Professional;
use App\Models\Service;
use App\Models\SubService;
use App\Models\Tool;
use App\Support\Experts\ExpertEligibility;
use App\Support\Tools\ToolIllustration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GlobalSearchService
{
    public const TYPES = ['tools', 'categories', 'services', 'experts', 'programmes', 'articles'];

    private const SUGGEST_LIMIT = 4;

    private const INDEX_TTL = 600;

    private const VERSION_KEY = 'yuktione.search.index.version';

    /** @var array<string, mixed>|null */
    private ?array $memoryIndex = null;

    public function __construct(
        private readonly ToolsCatalog $tools,
        private readonly CategoryCatalog $categories,
        private readonly CategoryHub $categoryHub,
        private readonly ExpertEligibility $experts,
    ) {
    }

    public function normalize(mixed $query): string
    {
        $query = trim(strip_tags((string) $query));
        $query = preg_replace('/\s+/u', ' ', $query) ?? '';

        return Str::limit($query, 80, '');
    }

    public static function forgetIndex(): void
    {
        $version = (string) Cache::get(self::VERSION_KEY, '1');
        Cache::forget(self::indexCacheKey($version));
        Cache::forever(self::VERSION_KEY, (string) (((int) $version) + 1));
    }

    /**
     * Compact public catalogue for client-side suggestions.
     *
     * @return array{version: string, popular: list<array{label: string, query: string}>, items: list<array<string, mixed>>}
     */
    public function catalog(): array
    {
        $index = $this->index();

        return [
            'version' => $index['version'],
            'popular' => $index['popular'],
            'items' => collect($index['items'])
                ->map(fn (array $item) => $this->publicItem($item))
                ->filter()
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{query: string, groups: list<array<string, mixed>>, popular: list<array{label: string, query: string}>, total: int}
     */
    public function suggest(string $query): array
    {
        $index = $this->index();
        $groups = [];
        $total = 0;

        foreach ($this->ranked($query) as $type => $items) {
            $total += $items->count();
            if ($items->isEmpty()) {
                continue;
            }

            $groups[] = [
                'type' => $type,
                'label' => $this->groupLabel($type),
                'items' => $items->take(self::SUGGEST_LIMIT)
                    ->map(fn (array $item) => $this->resultItem($item))
                    ->filter()
                    ->values()
                    ->all(),
            ];
        }

        return [
            'query' => $query,
            'groups' => $groups,
            'popular' => $index['popular'],
            'total' => $total,
        ];
    }

    /**
     * @return array{query: string, type: string, items: list<array<string, mixed>>, total: int, page: int, last_page: int, counts: array<string, int>}
     */
    public function results(string $query, string $type, int $page, int $perPage = 12): array
    {
        $type = in_array($type, self::TYPES, true) ? $type : 'all';
        $page = max(1, $page);
        $collected = $query === '' ? [] : $this->ranked($query, true);
        $counts = ['all' => 0];

        foreach (self::TYPES as $key) {
            $counts[$key] = ($collected[$key] ?? collect())->count();
            $counts['all'] += $counts[$key];
        }

        $items = $type === 'all'
            ? collect($collected)->flatten(1)->unique(fn (array $item) => $item['type'].'-'.$item['id'])->sortByDesc('score')->values()
            : ($collected[$type] ?? collect())->values();

        $total = $items->count();
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min($page, $lastPage);

        return [
            'query' => $query,
            'type' => $type,
            'items' => $items->slice(($page - 1) * $perPage, $perPage)
                ->map(fn (array $item) => $this->resultItem($item))
                ->filter()
                ->values()
                ->all(),
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'counts' => $counts,
        ];
    }

    /**
     * @return list<array{label: string, query: string}>
     */
    public function popular(): array
    {
        return $this->index()['popular'];
    }

    /**
     * @return array{version: string, popular: list<array{label: string, query: string}>, items: list<array<string, mixed>>}
     */
    private function index(): array
    {
        if ($this->memoryIndex !== null) {
            return $this->memoryIndex;
        }

        $version = (string) Cache::get(self::VERSION_KEY, '1');

        return $this->memoryIndex = Cache::remember(
            self::indexCacheKey($version),
            self::INDEX_TTL,
            fn () => $this->buildIndex($version)
        );
    }

    /**
     * @return array{version: string, popular: list<array{label: string, query: string}>, items: list<array<string, mixed>>}
     */
    private function buildIndex(string $version): array
    {
        $items = collect()
            ->concat($this->toolItems())
            ->concat($this->categoryItems())
            ->concat($this->serviceItems())
            ->concat($this->expertItems())
            ->concat($this->programmeItems())
            ->concat($this->articleItems())
            ->values()
            ->all();

        return [
            'version' => $version,
            'popular' => $this->popularFromItems($items),
            'items' => $items,
        ];
    }

    /**
     * @return array<string, Collection<int, array<string, mixed>>>
     */
    private function ranked(string $query, bool $revalidate = false): array
    {
        $grouped = [];
        foreach (self::TYPES as $type) {
            $grouped[$type] = collect();
        }

        if ($query === '') {
            return $grouped;
        }

        $matches = collect($this->index()['items'])
            ->map(function (array $item) use ($query) {
                $score = $this->score($query, $item['keywords'] ?? []);
                if ($score < 1) {
                    return null;
                }
                $item['score'] = $score;

                return $item;
            })
            ->filter()
            ->values();

        if ($revalidate) {
            $matches = $this->revalidate($matches);
        }

        foreach (self::TYPES as $type) {
            $grouped[$type] = $matches
                ->where('type', $type)
                ->sortByDesc('score')
                ->values();
        }

        return $grouped;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function revalidate(Collection $items): Collection
    {
        if ($items->isEmpty()) {
            return $items;
        }

        $allowed = [
            'tools' => Tool::query()
                ->publiclyAvailable()
                ->whereIn('id', $items->where('type', 'tools')->pluck('id'))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            'categories' => $this->categories->publicHubs()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            'services' => SubService::query()
                ->active()
                ->whereHas('service', fn ($service) => $service->active())
                ->whereIn('id', $items->where('type', 'services')->pluck('id'))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            'experts' => Professional::query()
                ->with(['profile', 'professionalServices.service'])
                ->whereIn('id', $items->where('type', 'experts')->pluck('id')->all() ?: [0])
                ->get()
                ->filter(fn (Professional $expert) => $this->experts->isPubliclyVisible($expert))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            'programmes' => config('yuktione.programmes_enabled')
                ? AllEvent::query()
                    ->where('status', 'approved')
                    ->whereIn('id', $items->where('type', 'programmes')->pluck('id'))
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
                : [],
            'articles' => BlogPost::query()
                ->whereHas('blog', fn ($blog) => $blog->where('status', 'active'))
                ->whereIn('id', $items->where('type', 'articles')->pluck('id'))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
        ];

        return $items
            ->filter(function (array $item) use ($allowed) {
                $ids = $allowed[$item['type']] ?? [];

                return in_array((int) $item['id'], $ids, true);
            })
            ->values();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function toolItems(): array
    {
        $placement = $this->categories->toolCategoryPlacement();
        $categoryMap = $this->categories->toolsCategoryMap();
        $categoryNeedles = $this->categories->publicHubs()
            ->mapWithKeys(function (Service $category) {
                $needles = is_array($category->discovery_needles) ? implode(' ', $category->discovery_needles) : '';

                return [(string) $category->slug => trim($category->slug.' '.$needles)];
            })
            ->all();

        return Tool::query()
            ->publiclyAvailable()
            ->orderBy('display_order')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'slug',
                'description',
                'route_name',
                'card_image',
                'is_implemented',
                'status',
                'module_key',
            ])
            ->map(function (Tool $tool) use ($placement, $categoryMap, $categoryNeedles) {
                if (! $this->isPublicTool($tool)) {
                    return null;
                }

                if (! isset($placement[$tool->slug])) {
                    return null;
                }

                $category = $this->toolCategoryLabel($tool, $placement, $categoryMap);
                $categorySlug = $placement[$tool->slug];
                $icon = $this->tools->iconKey($tool);
                $image = $this->relativeImage(ToolIllustration::resolveSrc(
                    is_string($tool->card_image) ? $tool->card_image : null,
                    (string) $tool->slug,
                    $icon
                ));

                return $this->indexItem(
                    'tools',
                    'Tool',
                    (int) $tool->id,
                    (string) $tool->name,
                    $category !== '' ? $category : null,
                    $image,
                    (string) $tool->slug,
                    (string) $tool->route_name,
                    [],
                    [
                        $tool->name,
                        $tool->slug,
                        $category,
                        $categoryNeedles[$categorySlug] ?? $categorySlug,
                        $tool->module_key,
                        Str::limit(trim(strip_tags((string) $tool->description)), 180, ''),
                    ]
                );
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categoryItems(): array
    {
        return $this->categories->publicHubs()
            ->map(function (Service $category) {
                if (! filled($category->slug)) {
                    return null;
                }

                $needles = is_array($category->discovery_needles) ? implode(' ', $category->discovery_needles) : '';

                return $this->indexItem(
                    'categories',
                    'Category',
                    (int) $category->id,
                    (string) $category->name,
                    'Explore category',
                    $this->relativeImage($this->categoryHub->listingImageUrl($category)),
                    (string) $category->slug,
                    'categories.show',
                    ['category' => $category->slug],
                    [
                        $category->name,
                        $category->slug,
                        $category->short_description,
                        $needles,
                    ]
                );
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serviceItems(): array
    {
        return SubService::query()
            ->with('service:id,name,slug,status')
            ->active()
            ->whereHas('service', fn ($service) => $service->active())
            ->ordered()
            ->get(['id', 'service_id', 'name', 'slug', 'description', 'image', 'status', 'display_order'])
            ->map(function (SubService $service) {
                $slug = $service->slug ?: Str::slug((string) $service->name);

                return $this->indexItem(
                    'services',
                    'Service',
                    (int) $service->id,
                    (string) $service->name,
                    $service->service?->name,
                    $this->storageRelative($service->image),
                    $slug,
                    'professionals',
                    ['sub_service' => $slug],
                    [
                        $service->name,
                        $slug,
                        $service->description,
                        $service->service?->name,
                    ]
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function expertItems(): array
    {
        $ids = $this->experts->publicIds();
        if ($ids === []) {
            return [];
        }

        return Professional::query()
            ->with([
                'profile:id,professional_id,photo,specialization',
                'professionalServices:id,professional_id,service_id',
                'professionalServices.service:id,name',
                'professionalServices.subServices:id,name',
            ])
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'status', 'active'])
            ->map(function (Professional $expert) {
                $specialization = trim((string) ($expert->profile?->specialization ?? ''));
                $serviceNames = $expert->professionalServices
                    ->pluck('service.name')
                    ->filter()
                    ->unique()
                    ->implode(' ');
                $subServiceNames = $expert->professionalServices
                    ->flatMap(fn ($service) => $service->subServices->pluck('name'))
                    ->filter()
                    ->unique()
                    ->implode(' ');

                return $this->indexItem(
                    'experts',
                    'Expert',
                    (int) $expert->id,
                    (string) $expert->name,
                    $specialization !== '' ? $specialization : ($expert->professionalServices->first()?->service?->name),
                    $this->relativeImage(ImageHelper::professionalPhotoUrl($expert->profile?->photo)),
                    null,
                    'professionals.details',
                    [
                        'id' => $expert->id,
                        'professional_name' => Str::slug((string) $expert->name),
                    ],
                    [$expert->name, $specialization, $serviceNames, $subServiceNames]
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function programmeItems(): array
    {
        if (! config('yuktione.programmes_enabled')) {
            return [];
        }

        return AllEvent::query()
            ->with('eventDetails:id,event_id,city,event_mode,event_type,banner_image')
            ->where('status', 'approved')
            ->orderByDesc('date')
            ->get(['id', 'card_image', 'heading', 'mini_heading', 'short_description', 'date', 'status'])
            ->map(function (AllEvent $programme) {
                $detail = $programme->eventDetails->first();
                $meta = collect([
                    $detail?->event_mode ? ucfirst((string) $detail->event_mode) : null,
                    $detail?->city,
                ])->filter()->implode(' · ');
                $image = $this->storageRelative($programme->card_image)
                    ?: $this->storageRelative($detail?->banner_image);

                return $this->indexItem(
                    'programmes',
                    'Programme',
                    (int) $programme->id,
                    (string) $programme->heading,
                    $meta !== '' ? $meta : $programme->mini_heading,
                    $image,
                    null,
                    'programmes.show',
                    ['id' => $programme->id],
                    [
                        $programme->heading,
                        $programme->mini_heading,
                        $programme->short_description,
                        $detail?->city,
                        $detail?->event_mode,
                        $detail?->event_type,
                    ]
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function articleItems(): array
    {
        return BlogPost::query()
            ->with('blog:id,title,description_short,image,status')
            ->whereHas('blog', fn ($blog) => $blog->where('status', 'active'))
            ->latest('published_at')
            ->get(['id', 'blog_id', 'image', 'category', 'published_at'])
            ->map(function (BlogPost $article) {
                $title = trim((string) ($article->blog?->title ?? ''));
                if ($title === '') {
                    return null;
                }

                $slug = Str::slug($title);

                return $this->indexItem(
                    'articles',
                    'Article',
                    (int) $article->id,
                    $title,
                    $article->category,
                    $this->storageRelative($article->image ?: $article->blog?->image),
                    $slug,
                    'blog.show',
                    ['identifier' => $slug !== '' ? $slug : $article->id],
                    [
                        $title,
                        $article->category,
                        $article->blog?->description_short,
                    ]
                );
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  list<string|null>  $keywords
     * @param  array<string, mixed>  $routeParams
     * @return array<string, mixed>
     */
    private function indexItem(
        string $type,
        string $typeLabel,
        int $id,
        string $title,
        ?string $meta,
        ?string $image,
        ?string $slug,
        string $route,
        array $routeParams,
        array $keywords
    ): array {
        return [
            'type' => $type,
            'type_label' => $typeLabel,
            'id' => $id,
            'title' => $title,
            'meta' => $meta,
            'image' => $image,
            'slug' => $slug,
            'route' => $route,
            'route_params' => $routeParams,
            'keywords' => collect($keywords)
                ->map(fn ($value) => trim(strip_tags((string) $value)))
                ->filter()
                ->unique()
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function publicItem(array $item): ?array
    {
        $url = $this->itemUrl($item);
        if ($url === null) {
            return null;
        }

        return [
            'type' => $item['type'],
            'type_label' => $item['type_label'],
            'id' => $item['id'],
            'title' => $item['title'],
            'meta' => $item['meta'],
            'image' => $this->publicImage($item['image'] ?? null),
            'url' => $url,
            'slug' => $item['slug'] ?? null,
            'keywords' => $item['keywords'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function resultItem(array $item): ?array
    {
        $public = $this->publicItem($item);
        if ($public === null) {
            return null;
        }

        unset($public['keywords']);
        $public['score'] = $item['score'] ?? 0;

        return $public;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemUrl(array $item): ?string
    {
        try {
            return route((string) $item['route'], $item['route_params'] ?? []);
        } catch (\Throwable) {
            return null;
        }
    }

    private function publicImage(mixed $path): ?string
    {
        if (! filled($path)) {
            return null;
        }

        $path = (string) $path;
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return ImageHelper::publicUrl($path);
    }

    private function relativeImage(?string $url): ?string
    {
        if (! filled($url)) {
            return null;
        }

        $url = trim($url);
        if ($this->isPrivateDocument($url)) {
            return null;
        }

        if (Str::startsWith($url, ['http://', 'https://'])) {
            $parts = parse_url($url);
            $path = (string) ($parts['path'] ?? '');
            $host = strtolower((string) ($parts['host'] ?? ''));
            $localHosts = ['localhost', '127.0.0.1', strtolower((string) request()->getHost())];
            if ($path !== '' && in_array($host, $localHosts, true)) {
                return $this->relativeImage($path);
            }

            return $url;
        }

        $path = ltrim(str_replace('\\', '/', $url), '/');
        $base = trim((string) request()->getBasePath(), '/');
        if ($base !== '' && Str::startsWith($path, $base.'/')) {
            $path = substr($path, strlen($base) + 1);
        }

        return $path !== '' && ! $this->isPrivateDocument($path) ? $path : null;
    }

    private function storageRelative(mixed $path): ?string
    {
        $path = is_array($path) ? ($path[0] ?? null) : $path;
        if (! filled($path)) {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', (string) $path), '/');
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $this->relativeImage($path);
        }

        if (Str::startsWith($path, 'storage/')) {
            $path = Str::after($path, 'storage/');
        }

        if ($path === '' || $this->isPrivateDocument($path)) {
            return null;
        }

        return 'storage/'.$path;
    }

    private function isPrivateDocument(string $path): bool
    {
        $normalized = Str::lower(str_replace('\\', '/', $path));

        return str_contains($normalized, 'professional_documents')
            || str_contains($normalized, '/documents/');
    }

    private function isPublicTool(Tool $tool): bool
    {
        if (! $tool->canLaunch()) {
            return false;
        }

        $name = (string) $tool->route_name;
        foreach (['history', 'complete', 'reflection', 'finish', 'emotions'] as $marker) {
            if (str_contains($name, $marker)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $placement
     * @param  array<string, array{label?: string}>  $categoryMap
     */
    private function toolCategoryLabel(Tool $tool, array $placement, array $categoryMap): string
    {
        $slug = $placement[$tool->slug] ?? 'mental-wellness';

        return (string) ($categoryMap[$slug]['label'] ?? ToolsCatalog::CATEGORIES[$slug]['label'] ?? '');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{label: string, query: string}>
     */
    private function popularFromItems(array $items): array
    {
        $labels = collect($items)
            ->where('type', 'categories')
            ->pluck('title')
            ->filter()
            ->take(6)
            ->map(fn ($name) => [
                'label' => (string) $name,
                'query' => (string) $name,
            ])
            ->values()
            ->all();

        if ($labels !== []) {
            return $labels;
        }

        return collect($items)
            ->where('type', 'tools')
            ->pluck('title')
            ->filter()
            ->take(6)
            ->map(fn ($name) => [
                'label' => (string) $name,
                'query' => (string) $name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string|null>  $fields
     */
    private function score(string $query, array $fields): int
    {
        $needle = Str::lower($query);
        $tokens = $this->tokens($query);
        $primary = 0;
        $secondary = 0;

        foreach ($fields as $index => $field) {
            $haystack = Str::lower(trim(strip_tags((string) $field)));
            if ($haystack === '') {
                continue;
            }

            $score = 0;

            if ($haystack === $needle) {
                $score = 100;
            } elseif (Str::startsWith($haystack, $needle)) {
                $score = 88;
            } elseif (str_contains($haystack, $needle)) {
                $score = 76;
            } elseif ($tokens !== [] && collect($tokens)->every(fn ($token) => str_contains($haystack, $token))) {
                $score = 68;
            } elseif (count($tokens) <= 1) {
                $matchedTokens = collect($tokens)->filter(fn ($token) => str_contains($haystack, $token))->count();
                if ($matchedTokens > 0) {
                    $score = 40 + ($matchedTokens * 6);
                }
            }

            $score = max($score, $this->typoScore($needle, $haystack));

            foreach (preg_split('/\s+/u', $haystack) ?: [] as $word) {
                $word = trim($word, ".,;:!?()[]\"'");
                $score = max($score, $this->typoScore($needle, $word));
                if (count($tokens) === 1) {
                    $score = max($score, $this->typoScore($tokens[0], $word));
                }
            }

            if ($index === 0) {
                $primary = max($primary, $score);
            } else {
                $secondary = max($secondary, $score);
            }
        }

        $combined = Str::lower(trim(strip_tags(implode(' ', array_filter($fields)))));
        if ($primary < 1 && $combined !== '' && $tokens !== [] && collect($tokens)->every(fn ($token) => str_contains($combined, $token))) {
            $secondary = max($secondary, 58);
        }

        if ($primary > 0) {
            return min(120, $primary + ($secondary > 0 ? 4 : 0));
        }

        return $secondary > 0 ? min(70, max(1, $secondary - 18)) : 0;
    }

    private function typoScore(string $needle, string $candidate): int
    {
        if ($needle === '' || $candidate === '' || mb_strlen($needle) < 4 || mb_strlen($candidate) < 4) {
            return 0;
        }

        if (abs(mb_strlen($needle) - mb_strlen($candidate)) > 2) {
            return 0;
        }

        $left = substr($needle, 0, 255);
        $right = substr($candidate, 0, 255);
        $distance = levenshtein($left, $right);
        $length = max(strlen($left), strlen($right));

        if ($distance === 1 && $length >= 4) {
            return 48;
        }

        if ($distance === 2 && $length >= 7) {
            return 32;
        }

        return 0;
    }

    /**
     * @return list<string>
     */
    private function tokens(string $query): array
    {
        return collect(preg_split('/\s+/u', Str::lower($query)) ?: [])
            ->filter(fn ($token) => mb_strlen($token) >= 1)
            ->values()
            ->all();
    }

    private function groupLabel(string $type): string
    {
        return match ($type) {
            'tools' => 'Tools',
            'experts' => 'Experts',
            'categories' => 'Categories',
            'services' => 'Services',
            'programmes' => 'Programmes',
            'articles' => 'Articles',
            default => 'Results',
        };
    }

    private static function indexCacheKey(string $version): string
    {
        return 'yuktione.search.index.'.$version.'.'.(int) config('yuktione.programmes_enabled');
    }
}
