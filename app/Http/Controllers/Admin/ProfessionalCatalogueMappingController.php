<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\Service;
use App\Services\Catalogue\ProfessionalCatalogueMappingService;
use App\Services\ExpertCategoryRegistry;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProfessionalCatalogueMappingController extends Controller
{
    public function index(Request $request, ProfessionalCatalogueMappingService $mapping)
    {
        $mapping->syncReviewQueue();

        $professionals = $mapping->paginateForAdmin($request->only(['q', 'status', 'category']));
        $counts = $mapping->summaryCounts();
        $hubs = $mapping->hubOptions();
        $categoryCounts = $mapping->categoryWiseMappedCounts();
        $catalogueShape = $mapping->catalogueShapeCheck();
        $dryRunPreview = collect($mapping->buildDryRunReport())
            ->when($request->filled('q'), function ($rows) use ($request) {
                $needle = Str::lower(trim((string) $request->input('q')));

                return $rows->filter(function (array $row) use ($needle) {
                    return str_contains(Str::lower((string) $row['name']), $needle)
                        || str_contains(Str::lower((string) ($row['email'] ?? '')), $needle);
                });
            })
            ->take(20)
            ->values()
            ->all();

        return view('admin.professional-catalogue-mapping.index', [
            'professionals' => $professionals,
            'counts' => $counts,
            'hubs' => $hubs,
            'filters' => $request->only(['q', 'status', 'category']),
            'categoryCounts' => $categoryCounts,
            'catalogueShape' => $catalogueShape,
            'dryRunPreview' => $dryRunPreview,
            'openReviews' => \App\Models\ExpertMappingReview::query()->whereIn('status', ['pending', 'skipped'])->count(),
        ]);
    }

    public function edit(Professional $professional, ProfessionalCatalogueMappingService $mapping)
    {
        $professional->load(['profile', 'professionalServices.service', 'professionalServices.subServices']);
        $audit = $mapping->auditProfessional($professional);
        $hubs = $mapping->hubOptions();
        $selectedHub = (string) ($audit['before']['category_slug'] ?? $audit['after']['category_slug'] ?? '');
        $subcategories = $selectedHub !== '' ? $mapping->catalogueSubcategoriesForHub($selectedHub) : collect();
        $consultationServices = $this->consultationOptionsForHub($selectedHub);

        return view('admin.professional-catalogue-mapping.edit', [
            'professional' => $professional,
            'audit' => $audit,
            'hubs' => $hubs,
            'subcategories' => $subcategories,
            'consultationServices' => $consultationServices,
        ]);
    }

    public function subcategories(Request $request, ProfessionalCatalogueMappingService $mapping)
    {
        $slug = (string) $request->query('category_slug', '');

        return response()->json([
            'subcategories' => $mapping->catalogueSubcategoriesForHub($slug)->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
            ])->values(),
            'consultation_services' => $this->consultationOptionsForHub($slug),
        ]);
    }

    public function update(Request $request, Professional $professional, ProfessionalCatalogueMappingService $mapping)
    {
        $data = $request->validate([
            'category_slug' => 'required|string|max:160',
            'sub_slugs' => 'nullable|array',
            'sub_slugs.*' => 'string|max:160',
            'consultation_service_id' => 'nullable|integer|exists:services,id',
            'lock' => 'nullable|boolean',
        ]);

        $ok = $mapping->applyMapping(
            $professional,
            $data['category_slug'],
            array_values(array_filter((array) ($data['sub_slugs'] ?? []))),
            isset($data['consultation_service_id']) ? (int) $data['consultation_service_id'] : null,
            $request->boolean('lock')
        );

        if (! $ok) {
            return back()->with('error', 'Could not save mapping. Pick a valid consultation offering for this category.');
        }

        return redirect()
            ->route('admin.professional-catalogue-mapping.index')
            ->with('success', 'Catalogue mapping saved for '.$professional->name.'.');
    }

    public function destroy(Professional $professional, ProfessionalCatalogueMappingService $mapping)
    {
        $mapping->removeMapping($professional, true);

        return back()->with('success', 'Mapping cleared. Expert is hidden from category hubs until remapped.');
    }

    public function bulkApply(Request $request, ProfessionalCatalogueMappingService $mapping)
    {
        $data = $request->validate([
            'professional_ids' => 'required|array|min:1',
            'professional_ids.*' => 'integer|exists:professionals,id',
        ]);

        $result = $mapping->bulkApplyHighConfidence($data['professional_ids'], true);

        return back()->with(
            'success',
            "Bulk apply finished: {$result['applied']} applied, {$result['skipped']} skipped (locked, low confidence, or manual review)."
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function consultationOptionsForHub(string $hubSlug): array
    {
        if ($hubSlug === '') {
            return [];
        }
        $ids = app(ExpertCategoryRegistry::class)->bookableServiceIdsForSlug($hubSlug);
        if ($ids === []) {
            return [];
        }
        $catalogue = app(ExpertConsultationCatalogue::class);

        return Service::query()
            ->bookable()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get()
            ->filter(fn (Service $s) => $catalogue->classifyService($s)['role'] === 'consultation_offering')
            ->map(fn (Service $s) => ['id' => $s->id, 'name' => $s->name])
            ->values()
            ->all();
    }
}