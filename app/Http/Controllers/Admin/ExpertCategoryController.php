<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExpertCategoryController extends Controller
{
    public function index()
    {
        $categories = ExpertCategory::query()
            ->withCount([
                'consultationServices as services_count',
                'profiles as profiles_count',
            ])
            ->ordered()
            ->get();

        return view('admin.expert-categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.expert-categories.create');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        ExpertCategory::create($data);

        return redirect()
            ->route('admin.expert-categories.index')
            ->with('success', 'Expert category created.');
    }

    public function show(ExpertCategory $expertCategory)
    {
        return redirect()->route('admin.expert-categories.edit', $expertCategory);
    }

    public function edit(ExpertCategory $expertCategory)
    {
        $expertCategory->load(['consultationServices' => fn ($q) => $q->orderBy('name')]);
        $catalogue = app(ExpertConsultationCatalogue::class);
        $unassigned = Service::query()
            ->bookable()
            ->where(function ($q) use ($expertCategory) {
                $q->whereNull('expert_category_id')
                    ->orWhere('expert_category_id', $expertCategory->id);
            })
            ->orderBy('name')
            ->get()
            ->filter(fn (Service $service) => $catalogue->classifyService($service)['role'] === 'consultation_offering')
            ->values();

        return view('admin.expert-categories.edit', [
            'category' => $expertCategory,
            'unassigned' => $unassigned,
        ]);
    }

    public function update(Request $request, ExpertCategory $expertCategory)
    {
        $data = $this->validated($request, $expertCategory->id);
        $expertCategory->update($data);

        $serviceIds = array_map('intval', (array) $request->input('service_ids', []));
        $this->syncBookableServices($expertCategory, $serviceIds);

        return redirect()
            ->route('admin.expert-categories.edit', $expertCategory)
            ->with('success', 'Expert category updated.');
    }

    public function destroy(ExpertCategory $expertCategory)
    {
        $linkedPros = ProfessionalService::query()
            ->whereIn(
                'service_id',
                Service::query()->where('expert_category_id', $expertCategory->id)->pluck('id')
            )
            ->exists();

        if ($linkedPros || $expertCategory->consultationServices()->exists()) {
            $expertCategory->update([
                'is_active' => false,
                'show_on_customer' => false,
            ]);

            return back()->with('success', 'Category has linked services/professionals — deactivated instead of deleted.');
        }

        $expertCategory->delete();

        return redirect()
            ->route('admin.expert-categories.index')
            ->with('success', 'Expert category deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $id = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => [
                'nullable',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('expert_categories', 'slug')->ignore($id),
            ],
            'tone' => 'nullable|string|max:32',
            'icon' => 'nullable|string|max:64',
            'display_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
            'show_on_customer' => 'nullable|boolean',
            'hide_when_empty' => 'nullable|boolean',
            'tools_slugs' => 'nullable|string|max:500',
        ]);

        $data['slug'] = $data['slug'] ?: Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active');
        $data['show_on_customer'] = $request->boolean('show_on_customer');
        $data['hide_when_empty'] = $request->boolean('hide_when_empty');
        $data['display_order'] = (int) ($data['display_order'] ?? 0);
        $data['tools_slugs'] = collect(preg_split('/[\s,]+/', (string) ($data['tools_slugs'] ?? '')))
            ->map(fn ($s) => trim($s))
            ->filter()
            ->values()
            ->all();

        return $data;
    }

    /**
     * @param  list<int>  $serviceIds
     */
    private function syncBookableServices(ExpertCategory $category, array $serviceIds): void
    {
        $serviceIds = array_values(array_unique(array_filter($serviceIds)));

        // Detach services previously on this category but not selected.
        Service::query()
            ->bookable()
            ->where('expert_category_id', $category->id)
            ->when($serviceIds !== [], fn ($q) => $q->whereNotIn('id', $serviceIds))
            ->update(['expert_category_id' => null]);

        if ($serviceIds === []) {
            ExpertCategory::clearCaches();

            return;
        }

        // Prevent attaching a service that already belongs to another category with professionals.
        $blocked = Service::query()
            ->whereIn('id', $serviceIds)
            ->whereNotNull('expert_category_id')
            ->where('expert_category_id', '!=', $category->id)
            ->whereHas('professionalServices')
            ->pluck('name');

        if ($blocked->isNotEmpty()) {
            abort(422, 'Cannot reassign services with professionals: '.$blocked->implode(', '));
        }

        $catalogue = app(ExpertConsultationCatalogue::class);
        $consultationIds = Service::query()
            ->whereIn('id', $serviceIds)
            ->get()
            ->filter(fn (Service $service) => $catalogue->classifyService($service)['role'] === 'consultation_offering')
            ->pluck('id')
            ->all();

        if ($consultationIds === []) {
            ExpertCategory::clearCaches();

            return;
        }

        Service::query()
            ->whereIn('id', $consultationIds)
            ->update([
                'is_bookable' => true,
                'expert_category_id' => $category->id,
            ]);

        ExpertCategory::clearCaches();
    }

    private function alignProfile(Professional $professional, Service $service): void
    {
        $profile = $professional->profile;
        if (! $profile) {
            return;
        }

        $profile->expert_category_id = $service->expert_category_id;
        $profile->consultation_service_id = $service->id;
        if (\Illuminate\Support\Facades\Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            $profile->catalogue_mapping_locked = true;
        }
        if (trim((string) $profile->specialization) === '') {
            $profile->specialization = $service->name;
        }
        $profile->save();
    }
}
