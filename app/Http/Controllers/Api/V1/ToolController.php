<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Services\CategoryCatalog;
use App\Services\ToolsCatalog;
use App\Support\Tools\ToolIllustration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Mobile tools API — same ToolsCatalog / CategoryCatalog source as the website /tools page.
 */
class ToolController extends Controller
{
    /**
     * Slugs that already have a dedicated in-app runner.
     * Catalogue membership is independent — unpublished tools stay hidden via ToolsCatalog.
     */
    private const MOBILE_READY_SLUGS = [
        'daily-mood-check-in',
        'digital-journal',
        'gratitude-journal',
        'bmi-bmr-calculator',
        'water-intake-tracker',
        'weight-journey',
        'calorie-nutrition-tracker',
        'career-interest-test',
        'skills-strengths-assessment',
        'tarot-reflection',
        // Phase 5A — PFM (native screens + API)
        'monthly-money-planner',
        'net-worth-calculator',
        'emergency-fund-calculator',
        'financial-goal-calculator',
        'debt-emi-calculator',
        'retirement-calculator',
        'inflation-calculator',
        'savings-investment-calculator',
        // Phase 5B — Parenting & Spirituality (native screens + API)
        'parenting-stress-check',
        'child-routine-planner',
        'parent-child-conversation-guide',
        'daily-mindfulness-calm',
        'purpose-values-finder',
    ];

    /** Card copy shown by resources/views/frontend/sections/partials/tool-card.blade.php; keep in sync. */
    private const WEBSITE_CARD_COPY = [
        'daily-mood-check-in' => 'Track your mood, reflect and feel more balanced.',
        'career-interest-test' => 'Discover your strengths and ideal career path.',
        'bmi-bmr-calculator' => 'Check your body metrics and fitness range.',
        'tarot-reflection' => 'Get intuitive insights and guidance for your journey.',
        'monthly-money-planner' => 'Plan, track and manage your monthly finances.',
        'parenting-stress-check' => 'Assess your parenting stress and get helpful insights.',
        'daily-mindfulness-calm' => 'Simple practices to reduce stress and stay centered.',
        'digital-journal' => 'Write, reflect and build a healthier, happier you.',
    ];

    public function categories(): JsonResponse
    {
        $categories = ToolCategory::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ToolCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'icon' => $category->icon,
                'display_order' => $category->display_order,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'categories' => $categories,
            // Same chips the website /tools page shows (services / CategoryCatalog).
            'tools_catalogue_categories' => $this->toolsCatalogueCategories(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $catalog = app(ToolsCatalog::class);
        $q = trim(strip_tags((string) $request->query('q', '')));
        $q = Str::limit($q, 100, '');
        $categorySlug = trim((string) $request->query('category', ''));

        // Authoritative membership + order come from the website catalogue.
        $websiteCards = $catalog->publicCards()->keyBy('slug');
        $slugs = $websiteCards->keys()->all();

        $tools = Tool::query()
            ->with('category')
            ->whereIn('slug', $slugs)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Tool $tool) => $this->present($tool, false, $websiteCards->get($tool->slug)))
            ->filter()
            ->values();

        if ($categorySlug !== '') {
            $tools = $tools
                ->filter(fn (array $card) => $this->matchesToolsCategory($card, $categorySlug))
                ->values();
        }

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $tools = $tools->filter(function (array $card) use ($needle) {
                $haystack = mb_strtolower(
                    $card['name'].' '
                    .($card['catalogue_description'] ?? $card['description']).' '
                    .($card['explore_category']['label'] ?? '')
                );

                return str_contains($haystack, $needle);
            })->values();
        }

        return response()->json([
            'status' => 'success',
            'tools' => $tools,
            'topics' => ToolsCatalog::TOPICS,
            // Website /tools chips — not Explore hub keys (those stay on /experts).
            'explore_categories' => $this->toolsCatalogueCategories(),
        ]);
    }

    public function show(string $identifier): JsonResponse
    {
        $tool = Tool::query()
            ->with('category')
            ->where(function ($query) use ($identifier) {
                if (ctype_digit($identifier)) {
                    $query->where('id', (int) $identifier);
                } else {
                    $query->where('slug', $identifier);
                }
            })
            ->first();

        if (! $tool) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tool not found.',
            ], 404);
        }

        $webCard = app(ToolsCatalog::class)->cardFor($tool);
        $card = $this->present($tool, true, $webCard);

        if (! $card || $webCard === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'This tool is not publicly available.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'tool' => $card,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $webCard
     * @return array<string, mixed>|null
     */
    private function present(Tool $tool, bool $detailed = false, ?array $webCard = null): ?array
    {
        $webCard ??= app(ToolsCatalog::class)->cardFor($tool);
        if ($webCard === null) {
            return null;
        }

        if (! $tool->is_implemented || $tool->status !== 'active' || ! filled($tool->route_name)) {
            return null;
        }

        if (! Route::has($tool->route_name)) {
            return null;
        }

        $description = str_replace("\0", '', strip_tags((string) $tool->description));
        $mobileReady = in_array($tool->slug, self::MOBILE_READY_SLUGS, true);
        $canLaunch = $tool->canLaunch();

        $payload = [
            'id' => $tool->id,
            'slug' => $tool->slug,
            'name' => $tool->name,
            'description' => $detailed ? trim($description) : Str::limit(trim($description), 160),
            'icon' => $tool->icon,
            'image_url' => $this->imageUrl($tool),
            'web_url' => $webCard['url'] ?? ($canLaunch ? route($tool->route_name) : null),
            'access_type' => $tool->access_type,
            'status' => $tool->status,
            'status_label' => $tool->statusLabel(),
            'display_order' => $tool->display_order,
            'module_key' => $tool->module_key,
            'is_implemented' => (bool) $tool->is_implemented,
            'can_launch_web' => $canLaunch,
            'mobile_ready' => $mobileReady,
            'mobile_message' => $mobileReady
                ? null
                : 'This tool is available on the YuktiOne website. A dedicated mobile experience is not ready yet.',
            'category' => $tool->category ? [
                'id' => $tool->category->id,
                'name' => $tool->category->name,
                'slug' => $tool->category->slug,
            ] : null,
            'in_website_catalogue' => true,
            'card_description' => self::WEBSITE_CARD_COPY[$tool->slug]
                ?? (filled($webCard['description'] ?? null)
                    ? $webCard['description']
                    : 'Open this tool for practical guidance and a clearer next step.'),
            'catalogue_description' => $webCard['description'] ?? null,
            // Website /tools category key (mental-wellness, investments, …).
            'explore_category' => filled($webCard['category'] ?? null) ? [
                'slug' => $webCard['category'],
                'label' => $webCard['category_label'],
            ] : null,
            // All Categories / Explore hub key used by /categories/{slug}.
            'hub_category' => filled($webCard['hub_category'] ?? null) ? [
                'slug' => $webCard['hub_category'],
                'label' => $webCard['category_label'] ?? null,
            ] : null,
            'availability' => $webCard['availability'] ?? 'Available',
            'availability_state' => $webCard['availability_state'] ?? 'available',
        ];

        if ($detailed) {
            $payload['route_name'] = $tool->route_name;
        }

        return $payload;
    }

    /**
     * Same category matching rules as ToolsCatalog::matches / forExploreCategory.
     *
     * @param  array<string, mixed>  $card
     */
    private function matchesToolsCategory(array $card, string $categorySlug): bool
    {
        $toolsSlug = $card['explore_category']['slug'] ?? null;
        $hubSlug = $card['hub_category']['slug'] ?? null;

        $group = ToolsCatalog::CATEGORY_GROUP_ALIASES[$categorySlug]
            ?? CategoryCatalog::GROUP_ALIASES[$categorySlug]
            ?? null;
        if (is_array($group)) {
            return in_array($toolsSlug, $group, true);
        }

        $catalog = app(ToolsCatalog::class);
        $normalized = $catalog->normalizeCategoryKey($categorySlug) ?? $categorySlug;
        $canonical = app(CategoryCatalog::class)->canonicalizeSlug($categorySlug) ?? $categorySlug;

        return $toolsSlug === $categorySlug
            || $toolsSlug === $normalized
            || $toolsSlug === $canonical
            || $hubSlug === $categorySlug
            || $hubSlug === $canonical;
    }

    /**
     * @return list<array{slug: string, label: string, icon: string|null}>
     */
    private function toolsCatalogueCategories(): array
    {
        $map = app(CategoryCatalog::class)->toolsCategoryMap();
        if ($map === []) {
            $map = ToolsCatalog::CATEGORIES;
        }

        return collect($map)
            ->map(fn (array $meta, string $slug) => [
                'slug' => $slug,
                'label' => $meta['label'],
                'icon' => $meta['icon'] ?? null,
            ])
            ->values()
            ->all();
    }

    /** The same illustration the website tool tiles and catalogue cards render. */
    private function imageUrl(Tool $tool): ?string
    {
        $file = ToolIllustration::for($tool->slug, app(ToolsCatalog::class)->iconKey($tool));
        if ($file === null || ! is_file(public_path(ToolIllustration::DIRECTORY.$file))) {
            return null;
        }

        return asset(ToolIllustration::DIRECTORY.$file);
    }
}
