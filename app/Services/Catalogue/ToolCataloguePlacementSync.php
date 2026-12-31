<?php

namespace App\Services\Catalogue;

use App\Models\CategoryTool;
use App\Models\Service;
use App\Models\Tool;
use App\Services\CategoryCatalog;
use App\Services\ToolsCatalog;
use Illuminate\Support\Facades\Schema;

/**
 * Align category_tool pivot rows with ToolsCatalog legacy placement (canonical 9-hub slugs).
 */
final class ToolCataloguePlacementSync
{
    /** @var list<string> Tool slugs that must not be auto-mapped (QA / admin decision). */
    public const REVIEW_SLUGS = [
        'phase22-qa-dashboard-tool',
    ];

    /** @var list<string> Service slugs that are QA-only and must not surface on Explore Tools chips. */
    public const QA_SERVICE_SLUGS = [
        'qa-career-guidance',
    ];

    /**
     * @return array{
     *     expected: array<string, string>,
     *     pivot: array<string, string>,
     *     missing_pivot: list<string>,
     *     wrong_pivot: array<string, array{expected: string, actual: string}>,
     *     duplicate_pivot: array<string, list<string>>,
     *     review: list<string>,
     *     unmapped_tools: list<string>
     * }
     */
    public function audit(): array
    {
        $catalog = app(CategoryCatalog::class);
        $expected = $this->expectedToolsCategorySlugs();
        $pivot = $catalog->toolCategoryPlacement();

        $missing = [];
        $wrong = [];
        foreach ($expected as $toolSlug => $categorySlug) {
            if (! isset($pivot[$toolSlug])) {
                $missing[] = $toolSlug;
                continue;
            }
            $actual = $catalog->canonicalizeSlug($pivot[$toolSlug]) ?? $pivot[$toolSlug];
            if ($actual !== $categorySlug) {
                $wrong[$toolSlug] = ['expected' => $categorySlug, 'actual' => $actual];
            }
        }

        $duplicate = [];
        if (Schema::hasTable('category_tool')) {
            CategoryTool::query()
                ->where('is_visible', true)
                ->with(['tool:id,slug', 'category:id,slug'])
                ->get()
                ->groupBy('tool_id')
                ->each(function ($rows, $toolId) use (&$duplicate) {
                    if ($rows->count() < 2) {
                        return;
                    }
                    $slug = $rows->first()->tool?->slug ?? (string) $toolId;
                    $duplicate[$slug] = $rows->pluck('category.slug')->filter()->values()->all();
                });
        }

        $review = self::REVIEW_SLUGS;
        $unmapped = Tool::query()
            ->pluck('slug')
            ->filter(fn (string $slug) => ! isset($expected[$slug]) && ! in_array($slug, $review, true))
            ->values()
            ->all();

        return [
            'expected' => $expected,
            'pivot' => $pivot,
            'missing_pivot' => $missing,
            'wrong_pivot' => $wrong,
            'duplicate_pivot' => $duplicate,
            'review' => $review,
            'unmapped_tools' => $unmapped,
        ];
    }

    /**
     * @return array{attached: int, removed_duplicates: int, skipped: list<string>}
     */
    public function apply(): array
    {
        if (! Schema::hasTable('category_tool') || ! Schema::hasTable('tools') || ! Schema::hasTable('services')) {
            return ['attached' => 0, 'removed_duplicates' => 0, 'skipped' => ['tables_missing']];
        }

        $catalog = app(CategoryCatalog::class);
        $expected = $this->expectedToolsCategorySlugs();
        $categoriesBySlug = Service::query()->pluck('id', 'slug');
        $toolsBySlug = Tool::query()->pluck('id', 'slug');
        $orderByCategory = [];
        $attached = 0;
        $skipped = [];

        foreach ($expected as $toolSlug => $categorySlug) {
            $toolId = $toolsBySlug[$toolSlug] ?? null;
            $categoryId = $categoriesBySlug[$categorySlug] ?? null;

            if (! $toolId) {
                $skipped[] = "{$toolSlug}:tool_missing";
                continue;
            }
            if (! $categoryId) {
                $alias = $catalog->canonicalizeSlug($categorySlug) ?? $categorySlug;
                $categoryId = $categoriesBySlug[$alias] ?? null;
            }
            if (! $categoryId) {
                $skipped[] = "{$toolSlug}:category_missing({$categorySlug})";
                continue;
            }

            $orderByCategory[$categoryId] = ($orderByCategory[$categoryId] ?? 0) + 1;

            CategoryTool::query()->updateOrCreate(
                [
                    'service_id' => $categoryId,
                    'tool_id' => $toolId,
                ],
                [
                    'display_order' => $orderByCategory[$categoryId],
                    'is_visible' => true,
                ]
            );
            $attached++;
        }

        $removedDuplicates = $this->removeDuplicatePivotRows($expected);
        $this->hideEmptyNonCatalogueExploreChips();
        $this->deactivateQaArtifacts();

        Service::clearCatalogCaches();

        return [
            'attached' => $attached,
            'removed_duplicates' => $removedDuplicates,
            'skipped' => $skipped,
        ];
    }

    /**
     * tool slug => canonical catalogue hub slug used on /tools filters.
     *
     * @return array<string, string>
     */
    public function expectedToolsCategorySlugs(): array
    {
        $catalog = app(CategoryCatalog::class);
        $map = [];
        foreach (ToolsCatalog::legacyToolPlacement() as $toolSlug => $meta) {
            $map[$toolSlug] = $catalog->canonicalizeSlug($meta['tools']) ?? $meta['tools'];
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $expected
     */
    private function removeDuplicatePivotRows(array $expected): int
    {
        $removed = 0;
        $keepCategoryByTool = [];
        foreach ($expected as $toolSlug => $categorySlug) {
            $toolId = Tool::query()->where('slug', $toolSlug)->value('id');
            $categoryId = Service::query()->where('slug', $categorySlug)->value('id');
            if ($toolId && $categoryId) {
                $keepCategoryByTool[(int) $toolId] = (int) $categoryId;
            }
        }

        CategoryTool::query()
            ->where('is_visible', true)
            ->get()
            ->groupBy('tool_id')
            ->each(function ($rows, $toolId) use ($keepCategoryByTool, &$removed) {
                if ($rows->count() < 2) {
                    return;
                }
                $keepServiceId = $keepCategoryByTool[(int) $toolId] ?? null;
                foreach ($rows as $row) {
                    if ($keepServiceId !== null && (int) $row->service_id === $keepServiceId) {
                        continue;
                    }
                    if ($keepServiceId === null && $rows->first()->id === $row->id) {
                        continue;
                    }
                    $row->delete();
                    $removed++;
                }
            });

        return $removed;
    }

    /**
     * Turn off public listing for confirmed QA rows (records kept for history / admin).
     */
    public function deactivateQaArtifacts(): void
    {
        if (Schema::hasTable('tools') && self::REVIEW_SLUGS !== []) {
            Tool::query()
                ->whereIn('slug', self::REVIEW_SLUGS)
                ->update(['status' => 'inactive']);
        }

        if (Schema::hasTable('services') && Schema::hasColumn('services', 'show_in_explore_tools')) {
            Service::query()
                ->whereIn('slug', self::QA_SERVICE_SLUGS)
                ->update([
                    'status' => 'inactive',
                    'show_in_explore_tools' => false,
                ]);
        }
    }

    private function hideEmptyNonCatalogueExploreChips(): void
    {
        if (! Schema::hasColumn('services', 'show_in_explore_tools')) {
            return;
        }

        $hubSlugs = CategoryCatalog::catalogueHubSlugs();
        Service::query()
            ->exploreTools()
            ->whereNotIn('slug', $hubSlugs)
            ->whereDoesntHave('tools', function ($query) {
                $query->where('category_tool.is_visible', true);
            })
            ->update(['show_in_explore_tools' => false]);
    }
}