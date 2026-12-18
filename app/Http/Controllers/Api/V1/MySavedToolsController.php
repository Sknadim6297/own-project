<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CareerInterestAttempt;
use App\Models\PfmCalculation;
use App\Models\PsToolResult;
use App\Models\Tool;
use App\Models\User;
use App\Support\CareerInterest\CareerInterestCatalog;
use App\Support\ParentingSpirituality\PsCatalog;
use App\Support\Pfm\PfmCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Unified "My Saved Tools" list — same PFM / PS / Career Interest rows as
 * the website customer dashboard (#my-saved-tools).
 */
class MySavedToolsController extends Controller
{
    private const PER_PAGE = 10;

    private const FETCH_LIMIT = 150;

    /** @var array<string, string> website tool_key → mobile /tools/[id] slug */
    private const PFM_NATIVE = [
        'monthly-money-planner' => 'monthly-money-planner',
        'net-worth-calculator' => 'net-worth-calculator',
        'emergency-fund-calculator' => 'emergency-fund-calculator',
        'financial-goal-calculator' => 'financial-goal-calculator',
        'debt-emi-calculator' => 'debt-emi-calculator',
        'retirement-calculator' => 'retirement-calculator',
        'inflation-calculator' => 'inflation-calculator',
        'savings-investment-calculator' => 'savings-investment-calculator',
    ];

    /** @var array<string, string> */
    private const PS_NATIVE = [
        'parenting-stress-check' => 'parenting-stress-check',
        'child-routine-planner' => 'child-routine-planner',
        'parent-child-conversation-guide' => 'parent-child-conversation-guide',
        'daily-mindfulness-calm' => 'daily-mindfulness-calm',
        'purpose-values-finder' => 'purpose-values-finder',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $tab = in_array($request->query('tab'), ['recent', 'saved', 'drafts'], true)
            ? (string) $request->query('tab')
            : 'recent';
        $page = max(1, (int) $request->query('page', 1));

        $counts = ['recent' => 0, 'saved' => 0, 'drafts' => 0];
        $rows = collect();

        if (Schema::hasTable('pfm_calculations')) {
            $pfmQuery = PfmCalculation::query()->where('user_id', $user->id);
            $counts['recent'] += (clone $pfmQuery)->count();
            $counts['saved'] += (clone $pfmQuery)->where('is_draft', false)->count();
            $counts['drafts'] += (clone $pfmQuery)->where('is_draft', true)->count();

            $active = clone $pfmQuery;
            if ($tab === 'saved') {
                $active->where('is_draft', false);
            } elseif ($tab === 'drafts') {
                $active->where('is_draft', true);
            }
            foreach ($active->orderByDesc('updated_at')->orderByDesc('id')->limit(self::FETCH_LIMIT)->get() as $item) {
                $rows->push($this->presentPfm($item));
            }
        }

        if (Schema::hasTable('ps_tool_results')) {
            $psQuery = PsToolResult::query()->where('user_id', $user->id);
            $counts['recent'] += (clone $psQuery)->count();
            $counts['saved'] += (clone $psQuery)->where('is_draft', false)->count();
            $counts['drafts'] += (clone $psQuery)->where('is_draft', true)->count();

            $active = clone $psQuery;
            if ($tab === 'saved') {
                $active->where('is_draft', false);
            } elseif ($tab === 'drafts') {
                $active->where('is_draft', true);
            }
            foreach ($active->orderByDesc('updated_at')->orderByDesc('id')->limit(self::FETCH_LIMIT)->get() as $item) {
                $presented = $this->presentPs($item);
                if ($presented !== null) {
                    $rows->push($presented);
                }
            }
        }

        if (Schema::hasTable('career_interest_attempts')) {
            $citQuery = CareerInterestAttempt::query()->where('user_id', $user->id);
            $citCount = (clone $citQuery)->count();
            $counts['recent'] += $citCount;
            $counts['saved'] += $citCount;

            if ($tab !== 'drafts') {
                foreach ($citQuery->orderByDesc('completed_at')->orderByDesc('id')->limit(self::FETCH_LIMIT)->get() as $item) {
                    $rows->push($this->presentCit($item));
                }
            }
        }

        $sorted = $rows
            ->filter()
            ->sortByDesc(fn (array $row) => $row['sort_ts'] ?? 0)
            ->values();

        $total = $sorted->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        if ($page > $lastPage) {
            $page = $lastPage;
        }

        $items = $sorted
            ->forPage($page, self::PER_PAGE)
            ->map(function (array $row) {
                unset($row['sort_ts']);

                return $row;
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'tab' => $tab,
            'counts' => $counts,
            'items' => $items,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => self::PER_PAGE,
                'total' => $total,
            ],
        ]);
    }

    public function destroy(Request $request, string $source, int $id): JsonResponse
    {
        $user = $this->customer($request);
        $source = Str::lower($source);

        if ($source === 'pfm') {
            $record = PfmCalculation::query()->where('user_id', $user->id)->find($id);
            if (! $record) {
                return response()->json(['status' => 'error', 'message' => 'Saved tool not found.'], 404);
            }
            $record->delete();

            return response()->json(['status' => 'success', 'deleted' => true]);
        }

        if ($source === 'ps') {
            $record = PsToolResult::query()->where('user_id', $user->id)->find($id);
            if (! $record) {
                return response()->json(['status' => 'error', 'message' => 'Saved tool not found.'], 404);
            }
            $record->delete();

            return response()->json(['status' => 'success', 'deleted' => true]);
        }

        if ($source === 'cit') {
            $record = CareerInterestAttempt::query()->where('user_id', $user->id)->find($id);
            if (! $record) {
                return response()->json(['status' => 'error', 'message' => 'Saved tool not found.'], 404);
            }
            $record->delete();

            return response()->json(['status' => 'success', 'deleted' => true]);
        }

        return response()->json(['status' => 'error', 'message' => 'Unknown saved tool source.'], 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPfm(PfmCalculation $item): array
    {
        $meta = PfmCatalog::TOOLS[$item->tool_key] ?? null;
        $nativeSlug = self::PFM_NATIVE[$item->tool_key] ?? $item->tool_key;
        $title = $item->title ?: ($meta['name'] ?? 'Money tool');
        $summary = (string) ($item->summary ?: ($meta['description'] ?? ''));

        return [
            'id' => (int) $item->id,
            'source' => 'pfm',
            'tool_key' => $item->tool_key,
            'title' => $title,
            'summary' => Str::limit($summary, 140),
            'category' => 'Money & Finance',
            'is_draft' => (bool) $item->is_draft,
            'native_slug' => $nativeSlug,
            'native_supported' => isset(self::PFM_NATIVE[$item->tool_key]),
            'image_url' => $this->toolImageUrl($nativeSlug, $item->tool_key),
            'updated_at' => optional($item->updated_at)?->toIso8601String(),
            'sort_ts' => optional($item->updated_at)->getTimestamp() ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentPs(PsToolResult $item): ?array
    {
        $meta = PsCatalog::TOOLS[$item->tool_key] ?? null;
        if (! $meta) {
            return null;
        }
        $nativeSlug = self::PS_NATIVE[$item->tool_key] ?? $item->tool_key;
        $title = $item->title ?: ($meta['name'] ?? 'Wellbeing tool');
        $summary = (string) ($item->summary ?: ($meta['description'] ?? ''));

        return [
            'id' => (int) $item->id,
            'source' => 'ps',
            'tool_key' => $item->tool_key,
            'title' => $title,
            'summary' => Str::limit($summary, 140),
            'category' => $meta['category_label'] ?? 'Wellbeing',
            'is_draft' => (bool) $item->is_draft,
            'native_slug' => $nativeSlug,
            'native_supported' => isset(self::PS_NATIVE[$item->tool_key]),
            'image_url' => $this->toolImageUrl($nativeSlug, $item->tool_key),
            'updated_at' => optional($item->updated_at)?->toIso8601String(),
            'sort_ts' => optional($item->updated_at)->getTimestamp() ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCit(CareerInterestAttempt $item): array
    {
        $categories = CareerInterestCatalog::categories();
        $tops = collect($item->top_categories ?? [])
            ->map(fn ($key) => $categories[$key]['label'] ?? $key)
            ->filter()
            ->implode(', ');
        $stamp = $item->updated_at ?? $item->completed_at;

        return [
            'id' => (int) $item->id,
            'source' => 'cit',
            'tool_key' => 'career-interest-test',
            'title' => 'Career Interest Test',
            'summary' => $tops !== '' ? 'Top interests: '.$tops : 'Interest profile saved to your account.',
            'category' => 'Career',
            'is_draft' => false,
            'native_slug' => 'career-interest-test',
            'native_supported' => true,
            'image_url' => $this->toolImageUrl('career-interest-test', 'career-interest-test'),
            'updated_at' => optional($stamp)?->toIso8601String(),
            'sort_ts' => optional($stamp)->getTimestamp() ?? 0,
        ];
    }

    private function toolImageUrl(string ...$slugs): ?string
    {
        if (! Schema::hasTable('tools') || ! Schema::hasColumn('tools', 'card_image')) {
            return null;
        }

        $tool = Tool::query()
            ->whereIn('slug', array_values(array_unique(array_filter($slugs))))
            ->whereNotNull('card_image')
            ->where('card_image', '!=', '')
            ->first();

        if (! $tool || ! is_string($tool->card_image) || trim($tool->card_image) === '') {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', $tool->card_image), '/');
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url($path);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
