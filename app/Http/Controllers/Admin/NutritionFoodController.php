<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesToolRegistry;
use App\Http\Controllers\Controller;
use App\Models\NutritionFood;
use App\Models\NutritionFoodCategory;
use App\Services\Nutrition\NutritionFoodBulkActionService;
use App\Services\Nutrition\NutritionFoodReviewService;
use App\Support\Nutrition\NutritionCatalog;
use App\Support\Nutrition\NutritionPublicationRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;


class NutritionFoodController extends Controller
{
    use AuthorizesToolRegistry;

    public function index(Request $request, NutritionFoodBulkActionService $bulk)
    {
        $this->authorizeToolRegistry('tools_management');

        $perPage = (int) $request->query('per_page', 25);
        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        $filters = $bulk->normalizeFilters($request->only([
            'q', 'status', 'completeness', 'catalogue_type', 'published', 'flagged', 'batch_id', 'license',
        ]));

        $foods = $bulk->filteredQuery($filters)
            ->with(['category', 'importBatch'])
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.nutrition.foods.index', [
            'foods' => $foods,
            'statuses' => NutritionCatalog::VERIFICATION_STATUSES,
            'completeness' => NutritionCatalog::NUTRIENT_COMPLETENESS,
            'catalogueTypes' => NutritionCatalog::CATALOGUE_TYPES,
            'stats' => $bulk->catalogueStats(),
            'filters' => $filters,
            'matchedTotal' => $foods->total(),
        ]);
    }

    public function bulk(Request $request, NutritionFoodBulkActionService $bulk)
    {
        $this->authorizeToolRegistry('tools_management');

        $data = $request->validate([
            'action' => ['required', 'in:preview_publish,preview_source_approve,source_approve,publish,unpublish,needs_verification,clear_licensing'],
            'selection_mode' => ['required', 'in:ids,filtered'],
            'food_ids' => ['nullable', 'array'],
            'food_ids.*' => ['integer'],
            'confirm_filtered' => ['sometimes', 'boolean'],
            'confirm_publish' => ['sometimes', 'boolean'],
            'confirm_source_approve' => ['sometimes', 'boolean'],
            'source_basis' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'q' => ['nullable', 'string', 'max:180'],
            'status' => ['nullable', 'string', 'max:40'],
            'completeness' => ['nullable', 'string', 'max:40'],
            'catalogue_type' => ['nullable', 'string', 'max:40'],
            'published' => ['nullable', 'string', 'max:10'],
            'flagged' => ['nullable', 'string', 'max:10'],
            'batch_id' => ['nullable', 'integer'],
            'license' => ['nullable', 'string', 'max:40'],
        ]);

        if ($data['action'] === 'publish' && ! $request->boolean('confirm_publish')) {
            return back()->withErrors([
                'action' => 'Confirm bulk publication after reviewing the eligibility summary.',
            ])->withInput();
        }
        if ($data['action'] === 'source_approve' && ! $request->boolean('confirm_source_approve')) {
            return back()->withErrors([
                'action' => 'Confirm bulk source approval after reviewing the eligibility summary. This is not professional verification.',
            ])->withInput();
        }

        try {
            $result = $bulk->run(
                $data['action'],
                $data['food_ids'] ?? [],
                $data['selection_mode'],
                $bulk->normalizeFilters($request->only([
                    'q', 'status', 'completeness', 'catalogue_type', 'published', 'flagged', 'batch_id', 'license',
                ])),
                auth('admin')->id(),
                $data['source_basis'] ?? null,
                $data['notes'] ?? null,
                $request->boolean('confirm_filtered')
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()])->withInput();
        }

        if (in_array($data['action'], ['preview_publish', 'preview_source_approve'], true)) {
            return back()
                ->with('bulk_preview', $result['classification'] ?? null)
                ->with('success', implode(' ', $result['messages'] ?? []));
        }

        $summary = sprintf(
            'Bulk %s finished: %d succeeded, %d skipped, %d failed (of %d processed; selection %d).',
            $data['action'],
            $result['succeeded'],
            $result['skipped'],
            $result['failed'],
            $result['processed'],
            $result['selection_count'] ?? $result['processed']
        );

        return back()
            ->with('success', $summary)
            ->with('bulk_messages', $result['messages'] ?? []);
    }


    public function create()
    {
        $this->authorizeToolRegistry('tools_management');

        return view('admin.nutrition.foods.form', [
            'food' => new NutritionFood(['reference_basis' => 'per_100g', 'verification_status' => 'unverified']),
            'categories' => NutritionFoodCategory::query()->orderBy('name')->get(),
            'states' => NutritionCatalog::PREPARATION_STATES,
            'bases' => NutritionCatalog::REFERENCE_BASES,
            'statuses' => NutritionCatalog::VERIFICATION_STATUSES,
            'completeness' => NutritionCatalog::NUTRIENT_COMPLETENESS,
            'catalogueTypes' => NutritionCatalog::CATALOGUE_TYPES,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeToolRegistry('tools_management');
        $data = $this->validated($request);
        $food = NutritionFood::query()->create($data);
        $this->syncDefaultServing($food, $request);

        return redirect()->route('admin.nutrition-foods.edit', $food)->with('success', 'Food created as unverified until reviewed.');
    }

    public function edit(NutritionFood $nutritionFood, NutritionPublicationRules $publicationRules)
    {
        $this->authorizeToolRegistry('tools_management');
        $nutritionFood->load([
            'servings' => fn ($q) => $q->orderBy('display_order')->orderBy('id'),
            'category',
            'plateComponents' => fn ($q) => $q->orderBy('display_order'),
            'reviewEvents' => fn ($q) => $q->latest()->limit(30),
            'duplicateReviews.candidate',
        ]);

        return view('admin.nutrition.foods.form', [
            'food' => $nutritionFood,
            'categories' => NutritionFoodCategory::query()->orderBy('name')->get(),
            'states' => NutritionCatalog::PREPARATION_STATES,
            'bases' => NutritionCatalog::REFERENCE_BASES,
            'statuses' => NutritionCatalog::VERIFICATION_STATUSES,
            'completeness' => NutritionCatalog::NUTRIENT_COMPLETENESS,
            'catalogueTypes' => NutritionCatalog::CATALOGUE_TYPES,
            'licensing' => $publicationRules->licensingState($nutritionFood),
            'publishEligibility' => $publicationRules->publishEligibility($nutritionFood),
        ]);
    }

    public function update(Request $request, NutritionFood $nutritionFood, NutritionPublicationRules $publicationRules)
    {
        $this->authorizeToolRegistry('tools_management');
        if ($nutritionFood->isVerified() && ! $request->boolean('allow_verified_edit')) {
            return back()->withErrors(['verification_status' => 'Verified foods are protected. Confirm allow_verified_edit to change nutrient values.']);
        }
        $data = $this->validated($request);
        $requestedStatus = (string) ($data['verification_status'] ?? '');
        $currentStatus = (string) $nutritionFood->verification_status;
        if (in_array($requestedStatus, ['source_approved', 'verified'], true) && $requestedStatus !== $currentStatus) {
            return back()->withErrors([
                'verification_status' => 'Use the Review actions panel to source-approve or professionally verify. The food form cannot silently upgrade review level.',
            ])->withInput();
        }
        if (($data['is_published'] ?? false) === true) {
            if (! $nutritionFood->relationLoaded('reviewEvents')) {
                $nutritionFood->load(['reviewEvents' => fn ($q) => $q->where('action', 'clear_licensing')]);
            }
            $probe = $nutritionFood->replicate();
            $probe->id = $nutritionFood->id;
            $probe->exists = true;
            $probe->fill($data);
            $probe->setRelation('reviewEvents', $nutritionFood->reviewEvents);
            $eligibility = $publicationRules->publishEligibility($probe);
            if (! $eligibility['eligible']) {
                return back()->withErrors([
                    'is_published' => implode(' ', $eligibility['reasons']),
                ])->withInput();
            }
        }
        $nutritionFood->update($data);
        $this->syncDefaultServing($nutritionFood, $request);

        return redirect()->route('admin.nutrition-foods.edit', $nutritionFood)->with('success', 'Food updated.');
    }

    public function review(Request $request, NutritionFood $nutritionFood, NutritionFoodReviewService $reviews)
    {
        $this->authorizeToolRegistry('tools_management');
        $data = $request->validate([
            'action' => ['required', 'in:verify,source_approve,needs_verification,reject,publish,unpublish,clear_licensing'],
            'source_basis' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'publish_after_verify' => ['sometimes', 'boolean'],
        ]);

        try {
            $reviews->transition(
                $nutritionFood,
                $data['action'],
                auth('admin')->id(),
                $data['source_basis'] ?? null,
                $data['notes'] ?? null,
                null,
                $request->boolean('publish_after_verify') ? true : null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('success', 'Review action recorded.');
    }


    public function storeCategory(Request $request)
    {
        $this->authorizeToolRegistry('tools_management');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);
        $slug = Str::slug($data['name']);
        NutritionFoodCategory::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $data['name'], 'is_active' => true]
        );

        return back()->with('success', 'Category saved.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'nutrition_food_category_id' => ['nullable', 'integer', 'exists:nutrition_food_categories,id'],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:120'],
            'variant' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'alternative_names_text' => ['nullable', 'string', 'max:1000'],
            'preparation_state' => ['required', Rule::in(array_keys(NutritionCatalog::PREPARATION_STATES))],
            'reference_basis' => ['required', Rule::in(array_keys(NutritionCatalog::REFERENCE_BASES))],
            'calories_kcal' => ['nullable', 'numeric'],
            'protein_g' => ['nullable', 'numeric'],
            'carbs_g' => ['nullable', 'numeric'],
            'fat_g' => ['nullable', 'numeric'],
            'fibre_g' => ['nullable', 'numeric'],
            'sugar_g' => ['nullable', 'numeric'],
            'sodium_mg' => ['nullable', 'numeric'],
            'saturated_fat_g' => ['nullable', 'numeric'],
            'source_name' => ['nullable', 'string', 'max:180'],
            'source_url' => ['nullable', 'string', 'max:255'],
            'source_attribution' => ['nullable', 'string', 'max:500'],
            'source_license' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'verification_status' => ['required', Rule::in(array_keys(NutritionCatalog::VERIFICATION_STATUSES))],
            'nutrient_completeness' => ['nullable', Rule::in(array_keys(NutritionCatalog::NUTRIENT_COMPLETENESS))],
            'is_flagged' => ['sometimes', 'boolean'],
            'flag_reason' => ['nullable', 'string', 'max:500'],
            'requires_deep_fry_review' => ['sometimes', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
        $data['is_published'] = $request->boolean('is_published');
        $data['is_flagged'] = $request->boolean('is_flagged');
        $data['requires_deep_fry_review'] = $request->boolean('requires_deep_fry_review');
        // Form publish checkbox is only a request; eligibility (source-approved OR professionally verified + licensing/flags/data) is enforced in update().
        if (($data['is_published'] ?? false) && ! in_array($data['verification_status'] ?? '', ['verified', 'source_approved'], true)) {
            $data['is_published'] = false;
        }
        foreach (['calories_kcal', 'protein_g', 'carbs_g', 'fat_g', 'fibre_g', 'sugar_g', 'sodium_mg', 'saturated_fat_g'] as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
                $data[$field] = null;
            }
        }
        $aliases = collect(preg_split('/[,;\n]+/', (string) ($data['alternative_names_text'] ?? '')))
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique(fn ($name) => Str::lower($name))
            ->values()
            ->all();
        unset($data['alternative_names_text']);
        $data['alternative_names'] = $aliases === [] ? null : $aliases;
        $data['description'] = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
        $data['normalized_name'] = Str::of($data['name'])->lower()->trim()->toString();

        return $data;
    }


    private function syncDefaultServing(NutritionFood $food, Request $request): void
    {
        if (! $request->filled('serving_label')) {
            return;
        }
        $payload = $request->validate([
            'serving_label' => ['required', 'string', 'max:80'],
            'serving_quantity' => ['required', 'numeric', 'gt:0'],
            'serving_unit' => ['required', 'string', 'max:40'],
            'serving_grams' => ['nullable', 'numeric', 'gt:0'],
        ]);

        DB::transaction(function () use ($food, $payload) {
            $serving = $food->servings()->first();
            $attrs = [
                'label' => $payload['serving_label'],
                'quantity' => $payload['serving_quantity'],
                'unit' => $payload['serving_unit'],
                'grams_equivalent' => $payload['serving_grams'] ?? null,
            ];
            if ($serving) {
                $serving->update($attrs);
            } else {
                $food->servings()->create($attrs);
            }
        });
    }
}
