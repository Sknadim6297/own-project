<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\NutritionFood;
use App\Models\NutritionFoodCategory;
use App\Models\NutritionMealEntry;
use App\Models\Tool;
use App\Services\Nutrition\NutritionCalculator;
use App\Services\NutritionPortionCalculator;
use App\Services\NutritionTrackerService;
use App\Support\Auth\IntendedUrl;
use App\Support\Nutrition\NutritionCatalogueAccess;
use App\Support\Nutrition\NutritionCatalog;
use App\Support\Nutrition\NutritionProfileRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class NutritionTrackerController extends Controller
{
    public function __construct(
        private NutritionTrackerService $tracker,
        private NutritionPortionCalculator $calculator,
        private NutritionCalculator $nutritionCalculator,
        private NutritionCatalogueAccess $catalogueAccess,
    ) {
    }

    public function dashboard(Request $request)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.nutrition.closed');
        }

        $authenticated = Auth::guard('user')->check();
        $profile = null;
        $screen = $request->query('screen');

        if ($authenticated) {
            $userId = (int) Auth::guard('user')->id();
            $pendingSaved = $this->tracker->consumePendingProfile($userId);
            $goal = $pendingSaved ?: $this->tracker->goalsFor($userId);
            $profile = $this->tracker->presentProfile($goal);

            if ($screen === null || $screen === '') {
                $screen = $this->tracker->hasCompleteProfile($goal) ? 'today' : 'target';
            }
        }

        $user = Auth::guard('user')->user();

        return view('frontend.sections.nutrition.tracker', [
            'authenticated' => $authenticated,
            'catalogueCount' => $this->catalogueCount($user),
            'cataloguePreview' => $this->catalogueAccess->canPreviewDrafts($user),
            'importWorkbooksMissing' => NutritionCatalog::missingImportWorkbooks() !== [],
            'screen' => $screen,
            'profile' => $profile,
            'calcConstants' => NutritionCalculator::clientConstants(),
            'trackingToday' => $this->tracker->today(),
        ]);
    }

    public function search(Request $request)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.nutrition.closed');
        }

        $q = trim((string) $request->query('q', ''));
        $category = $request->query('category');
        $state = $request->query('state');
        $like = $this->searchLikePattern($q);

        $foods = NutritionFood::query()
            ->catalogueVisible()
            ->with(['category', 'servings'])
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('normalized_name', 'like', $like)
                        ->orWhere('brand', 'like', $like)
                        ->orWhere('variant', 'like', $like)
                        ->orWhere('description', 'like', $like);

                    // Regional aliases (JSON array). MySQL JSON columns need CAST for LIKE; SQLite stores JSON as text.
                    if ($inner->getConnection()->getDriverName() === 'mysql') {
                        $inner->orWhereRaw('CAST(alternative_names AS CHAR) LIKE ?', [$like]);
                    } else {
                        $inner->orWhere('alternative_names', 'like', $like);
                    }
                });
            })
            ->when($category, fn ($query) => $query->where('nutrition_food_category_id', $category))
            ->when($state, fn ($query) => $query->where('preparation_state', $state))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('frontend.sections.nutrition.search', [
            'foods' => $foods,
            'q' => $q,
            'category' => $category,
            'state' => $state,
            'categories' => NutritionFoodCategory::query()
                ->where('is_active', true)
                ->whereHas('foods', fn ($q) => $q->catalogueVisible())
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(),
            'states' => NutritionCatalog::PREPARATION_STATES,
            'meal' => $request->query('meal', 'breakfast'),
            'authenticated' => Auth::guard('user')->check(),
            'catalogueCount' => $this->catalogueCount(),
            'importWorkbooksMissing' => NutritionCatalog::missingImportWorkbooks() !== [],
            'filtersActive' => $q !== '' || filled($category) || filled($state),
        ]);
    }

    public function portion(Request $request, NutritionFood $food)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.nutrition.closed');
        }
        abort_unless($food->is_published && $food->verification_status !== 'rejected', 404);
        $food->load('servings', 'category');

        $preview = null;
        $error = null;
        if ($request->filled('quantity') && $request->filled('unit')) {
            try {
                $preview = $this->calculator->estimate(
                    $food,
                    (string) $request->query('quantity'),
                    (string) $request->query('unit'),
                    $request->query('serving_id') ? (int) $request->query('serving_id') : null
                );
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return view('frontend.sections.nutrition.portion', [
            'food' => $food,
            'preview' => $preview,
            'error' => $error,
            'meal' => $request->query('meal', 'breakfast'),
            'authenticated' => Auth::guard('user')->check(),
            'meals' => NutritionCatalog::MEAL_TYPES,
        ]);
    }

    public function storeEntry(Request $request)
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'food_id' => ['required', 'integer', 'exists:nutrition_foods,id'],
            'meal_type' => ['required', Rule::in(array_keys(NutritionCatalog::MEAL_TYPES))],
            'quantity' => ['required'],
            'unit' => ['required', 'string', 'max:40'],
            'serving_id' => ['nullable', 'integer'],
            'consumed_at' => ['nullable', 'date'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        $food = NutritionFood::query()->findOrFail($data['food_id']);

        try {
            $at = ! empty($data['consumed_at'])
                ? CarbonImmutable::parse($data['consumed_at'], NutritionCatalog::TIMEZONE)
                : null;
            $this->tracker->addMealEntry(
                (int) Auth::guard('user')->id(),
                $food,
                $data['meal_type'],
                (string) $data['quantity'],
                (string) $data['unit'],
                $data['idempotency_key'],
                $at,
                isset($data['serving_id']) ? (int) $data['serving_id'] : null
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['quantity' => $exception->getMessage()]);
        }

        return redirect()->route('tools.nutrition.meal', [
            'date' => $this->tracker->today(),
            'meal' => $data['meal_type'],
        ])->with('status', 'Food added to meal.');
    }

    public function meal(Request $request)
    {
        $this->requireOpenAuth();
        $date = $this->resolveDate($request->query('date'));
        $meal = $request->query('meal', 'breakfast');
        if (! isset(NutritionCatalog::MEAL_TYPES[$meal])) {
            $meal = 'breakfast';
        }
        $summary = $this->tracker->daySummary((int) Auth::guard('user')->id(), $date);

        return view('frontend.sections.nutrition.meal', [
            'summary' => $summary,
            'meal' => $meal,
            'meals' => NutritionCatalog::MEAL_TYPES,
            'timezone' => NutritionCatalog::TIMEZONE,
        ]);
    }

    public function updateEntry(Request $request, NutritionMealEntry $entry)
    {
        $this->requireOpenAuth();
        $this->authorizeEntry($entry);
        $data = $request->validate([
            'quantity' => ['required'],
            'unit' => ['required', 'string', 'max:40'],
            'meal_type' => ['nullable', Rule::in(array_keys(NutritionCatalog::MEAL_TYPES))],
            'serving_id' => ['nullable', 'integer'],
        ]);
        $food = $entry->food ?: NutritionFood::query()->find($entry->nutrition_food_id);
        if (! $food) {
            return back()->withErrors(['quantity' => 'The original food is no longer available for recalculation.']);
        }
        try {
            $this->tracker->updateMealEntry(
                $entry,
                $food,
                (string) $data['quantity'],
                (string) $data['unit'],
                isset($data['serving_id']) ? (int) $data['serving_id'] : null,
                $data['meal_type'] ?? null
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['quantity' => $exception->getMessage()]);
        }

        return back()->with('status', 'Entry updated.');
    }

    public function destroyEntry(Request $request, NutritionMealEntry $entry)
    {
        $this->requireOpenAuth();
        $this->authorizeEntry($entry);
        $date = $entry->consumed_at
            ? $entry->consumed_at->timezone(NutritionCatalog::TIMEZONE)->toDateString()
            : ($entry->tracking_date?->toDateString() ?: $this->tracker->today());
        $meal = $entry->meal_type;
        // Remove side dishes with the parent entry.
        $entry->sideEntries()->delete();
        $this->tracker->deleteMealEntry($entry);

        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Entry removed.']);
        }

        return redirect()->route('tools.nutrition.meal', ['date' => $date, 'meal' => $meal])
            ->with('status', 'Entry removed.');
    }

    public function insights(Request $request)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.nutrition.closed');
        }

        $authenticated = Auth::guard('user')->check();
        $profile = null;
        if ($authenticated) {
            $profile = $this->tracker->presentProfile(
                $this->tracker->goalsFor((int) Auth::guard('user')->id())
            );
        }

        $user = Auth::guard('user')->user();

        return view('frontend.sections.nutrition.tracker', [
            'authenticated' => $authenticated,
            'catalogueCount' => $this->catalogueCount($user),
            'cataloguePreview' => $this->catalogueAccess->canPreviewDrafts($user),
            'importWorkbooksMissing' => NutritionCatalog::missingImportWorkbooks() !== [],
            'screen' => 'history',
            'profile' => $profile,
            'calcConstants' => NutritionCalculator::clientConstants(),
            'trackingToday' => $this->tracker->today(),
        ]);
    }

    public function goalsForm()
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.nutrition.closed');
        }

        $authenticated = Auth::guard('user')->check();
        $profile = null;
        if ($authenticated) {
            $profile = $this->tracker->presentProfile(
                $this->tracker->goalsFor((int) Auth::guard('user')->id())
            );
        }
        $user = Auth::guard('user')->user();

        return view('frontend.sections.nutrition.tracker', [
            'authenticated' => $authenticated,
            'catalogueCount' => $this->catalogueCount($user),
            'cataloguePreview' => $this->catalogueAccess->canPreviewDrafts($user),
            'importWorkbooksMissing' => NutritionCatalog::missingImportWorkbooks() !== [],
            'screen' => 'target',
            'profile' => $profile,
            'calcConstants' => NutritionCalculator::clientConstants(),
            'trackingToday' => $this->tracker->today(),
        ]);
    }

    public function updateGoals(Request $request)
    {
        $this->requireOpenAuth();

        // Full My Target profile save (SPA). Derived BMR/BMI/macros are calculated server-side.
        if ($request->filled('sex') || $request->filled('activity_level') || $request->filled('activity_index')) {
            $data = $request->validate(NutritionProfileRules::saveRules());
            if (empty($data['activity_level']) && ! array_key_exists('activity_index', $data)) {
                return $this->goalsErrorResponse($request, 'Activity level is required.');
            }

            try {
                $goal = $this->tracker->saveProfile((int) Auth::guard('user')->id(), $data);
            } catch (InvalidArgumentException $exception) {
                return $this->goalsErrorResponse($request, $exception->getMessage());
            }

            $payload = [
                'status' => 'success',
                'message' => 'Nutrition target saved.',
                'profile' => $this->tracker->presentProfile($goal),
            ];

            if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
                return response()->json($payload);
            }

            return redirect()
                ->route('tools.nutrition', ['screen' => 'today'])
                ->with('status', 'Nutrition target saved.');
        }

        // Legacy calorie-only goal update (admin/API-compatible form posts).
        $data = $request->validate([
            'track_only' => ['sometimes', 'boolean'],
            'calories_kcal' => ['nullable', 'integer', 'min:500', 'max:10000'],
            'protein_g' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'carbs_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'fat_g' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ]);
        $data['track_only'] = $request->boolean('track_only');
        $goal = $this->tracker->updateGoals((int) Auth::guard('user')->id(), $data);

        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'profile' => $this->tracker->presentProfile($goal),
            ]);
        }

        return redirect()->route('tools.nutrition')->with('status', 'Nutrition goals updated.');
    }

    /**
     * Guest: stash My Target inputs in the server session and send them through login.
     */
    public function stashPendingProfile(Request $request)
    {
        if (! $this->isOpen()) {
            abort(403);
        }

        if (Auth::guard('user')->check()) {
            return $this->updateGoals($request);
        }

        $data = $request->validate(NutritionProfileRules::saveRules());
        if (empty($data['activity_level']) && ! array_key_exists('activity_index', $data)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Activity level is required.',
            ], 422);
        }

        try {
            $this->tracker->stashPendingProfile($data);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 422);
        }

        $resume = route('tools.nutrition', ['screen' => 'today']);
        session([
            IntendedUrl::USER_KEY => $resume,
            'url.intended' => $resume,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Sign in to save your nutrition target.',
            'login_url' => route('login', ['role' => 'customer']),
            'redirect_url' => $resume,
        ]);
    }

    private function resolveDate(?string $date): string
    {
        if (! is_string($date) || $date === '') {
            return $this->tracker->today();
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $date, NutritionCatalog::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return $this->tracker->today();
        }
    }

    private function goalsErrorResponse(Request $request, string $message)
    {
        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
            ], 422);
        }

        return back()->withInput()->withErrors(['profile' => $message]);
    }

    private function requireOpenAuth(): void
    {
        if (! $this->isOpen()) {
            abort(403);
        }
        if (! Auth::guard('user')->check()) {
            abort(403);
        }
    }

    private function authorizeEntry(NutritionMealEntry $entry): void
    {
        if ((int) $entry->user_id !== (int) Auth::guard('user')->id()) {
            abort(403);
        }
    }

    private function isOpen(): bool
    {
        try {
            $tool = Tool::query()->where('slug', 'calorie-nutrition-tracker')->first();
        } catch (QueryException) {
            return false;
        }

        return $tool ? $tool->canLaunch() : false;
    }

    private function catalogueCount($user = null): int
    {
        try {
            return (int) NutritionFood::query()
                ->tap(fn ($q) => $this->catalogueAccess->scopeAccessible($q, $user))
                ->count();
        } catch (QueryException) {
            return 0;
        }
    }

    private function searchLikePattern(string $term): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        return '%'.$escaped.'%';
    }
}
