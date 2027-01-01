<?php

namespace App\Services\Professional;

use App\Models\Availability;
use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Services\CategoryCatalog;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Models\Service;
use App\Services\Dashboard\ProfessionalDashboardStats;
use App\Services\ExpertCategoryRegistry;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
use App\Support\Experts\ExpertEligibility;
use App\Traits\ImageUploadTraits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProfessionalOwnedServiceManager
{
    use ImageUploadTraits;

    public const CATALOGUE_MAPPING_REQUIRED = 'Your profile must be mapped to a YuktiOne catalogue category by an administrator before you can add or update services. Please contact YuktiOne support or wait for catalogue mapping review to complete.';

    public function __construct(
        private readonly ExpertConsultationCatalogue $catalogue,
        private readonly ExpertConsultationAccess $access,
        private readonly ExpertCategoryRegistry $registry,
        private readonly ExpertEligibility $eligibility,
        private readonly ProfessionalDashboardStats $dashboard,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Professional $professional): array
    {
        $professional->loadMissing(['profile', 'professionalServices.service', 'professionalServices.subServices']);
        $services = $this->access->uniqueConsultationLinks($professional);
        $services->load(['service', 'subServices']);

        return [
            'services' => $services->map(fn (ProfessionalService $service) => $this->present($service, $professional))->values()->all(),
            'can_create' => ProfessionalService::where('professional_id', $professional->id)->doesntExist(),
            'one_service_limit' => true,
            'max_sub_services' => $this->maxSelectableSubcategories($professional),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ];
    }

    public function maxSelectableSubcategories(Professional $professional): int
    {
        return app(CategoryCatalog::class)->maxSubcategorySelectionsForHub(
            $this->resolveMappedHubCategory($professional)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function optionsPayload(Professional $professional): array
    {
        $context = $this->createContext($professional);
        $profile = $professional->profile;

        $catalog = app(CategoryCatalog::class);
        $mappedHub = $context['mappedHub'];
        $hubLabel = $catalog->categoryLabelForHub($mappedHub);

        return [
            'specialization' => $profile?->specialization,
            'expert_category_id' => $mappedHub?->id,
            'consultation_service_id' => $profile?->consultation_service_id,
            'matching_service_id' => $context['matchingServiceId'],
            'can_create' => $context['can_create'],
            'block_reason' => $context['error'],
            'requires_catalogue_mapping' => (bool) ($context['requiresCatalogueMapping'] ?? false),
            'mapped_hub' => $mappedHub ? [
                'id' => $mappedHub->id,
                'name' => $hubLabel,
                'slug' => $mappedHub->slug,
            ] : null,
            'expert_categories' => $catalog->catalogueHubOptionsForUi(),
            'consultation_offerings' => $context['services']->map(fn (Service $service) => [
                'id' => $service->id,
                'expert_category_id' => $mappedHub?->id,
                'catalogue_category' => $hubLabel,
            ])->values()->all(),
            'max_sub_services' => $this->maxSelectableSubcategories($professional),
        ];
    }

    /**
     * @return array{
     *     error: ?string,
     *     can_create: bool,
     *     services: \Illuminate\Support\Collection<int, Service>,
     *     specialization: ?string,
     *     matchingServiceId: ?int,
     *     mappedHub: ?ExpertCategory,
     *     catalogueMappingLocked: bool,
     *     requiresCatalogueMapping: bool,
     * }
     */
    public function mappedHubCategory(Professional $professional): ?ExpertCategory
    {
        return $this->resolveMappedHubCategory($professional);
    }

    public function createContext(Professional $professional): array
    {
        $professional->loadMissing(['profile', 'professionalServices.service']);
        $profile = $professional->profile;
        $specialization = $profile?->specialization;
        $existing = ProfessionalService::where('professional_id', $professional->id)->exists();
        $services = collect();
        $matchingServiceId = null;
        $error = null;
        $mappedHub = $this->resolveMappedHubCategory($professional);
        $requiresCatalogueMapping = $mappedHub === null;

        if ($existing) {
            $error = 'You can only add one service. Please edit your existing service instead.';
        }

        if ($mappedHub) {
            $intended = $profile?->consultation_service_id
                ? Service::query()->bookable()->find($profile->consultation_service_id)
                : null;
            if ($intended && $this->catalogue->classifyService($intended)['role'] !== 'consultation_offering') {
                $intended = null;
            }

            $matchingServiceId = $intended?->id ?? $this->resolveConsultationOfferingId($professional, $mappedHub);
            if ($matchingServiceId) {
                $resolved = Service::query()->bookable()->find($matchingServiceId);
                if ($resolved && $this->professionalMayUseOffering($professional, $resolved, $mappedHub)) {
                    $services = collect([$resolved]);
                } else {
                    $matchingServiceId = null;
                }
            }

            if (! $error && ($matchingServiceId === null || $services->isEmpty())) {
                $error = 'No bookable consultation offering is linked to your mapped catalogue category. Please contact YuktiOne support.';
            }
        } elseif (! $error) {
            $error = self::CATALOGUE_MAPPING_REQUIRED;
        }

        return [
            'error' => $error,
            'can_create' => ! $existing && $error === null && $mappedHub !== null,
            'services' => $services,
            'specialization' => $specialization,
            'matchingServiceId' => $matchingServiceId,
            'mappedHub' => $mappedHub,
            'catalogueMappingLocked' => (bool) ($profile?->catalogue_mapping_locked),
            'requiresCatalogueMapping' => $requiresCatalogueMapping,
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function subServicesFor(Professional $professional, int $serviceId): array
    {
        $mappedHub = $this->requireMappedHub($professional);
        $service = Service::find($serviceId);
        if (! $service || ! $this->professionalMayUseOffering($professional, $service, $mappedHub)) {
            throw new ProfessionalModuleException('The selected category is not available for your profile.', 403);
        }

        return $this->catalogueSubcategoryOptions($mappedHub);
    }

    /**
     * @return list<array{id: int, name: string, slug: string}>
     */
    public function subcategoriesForExpertCategory(Professional $professional, int $expertCategoryId): array
    {
        $mappedHub = $this->resolveMappedHubCategory($professional);
        $catalog = app(CategoryCatalog::class);
        $requestedHub = $catalog->resolveCanonicalHubExpertCategoryById($expertCategoryId);
        if (! $mappedHub || ! $requestedHub || $mappedHub->slug !== $requestedHub->slug) {
            throw new ProfessionalModuleException('This category is not linked to your profile.', 403);
        }

        return $this->catalogueSubcategoryOptions($mappedHub);
    }

    public function findOwned(Professional $professional, int $id): ProfessionalService
    {
        $service = ProfessionalService::with(['service', 'subServices'])
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();

        if (! $service) {
            throw new ProfessionalModuleException('Service not found.', 404);
        }

        return $service;
    }

    public function store(Request $request, Professional $professional): ProfessionalService
    {
        if (ProfessionalService::where('professional_id', $professional->id)->exists()) {
            throw new ProfessionalModuleException('You can only add one service. Please edit your existing service instead.', 409);
        }

        $this->requireMappedHub($professional);

        $validated = $this->validateService($request, $professional);
        $selectedService = Service::findOrFail($validated['serviceId']);
        if (! $this->professionalMayUseOffering($professional, $selectedService)) {
            throw new ProfessionalModuleException('You can only create services in your registered category.', 422);
        }

        $subServiceIds = $validated['subServices'] ?? [];
        $this->assertSubServices($professional, $selectedService, $subServiceIds);

        $service = new ProfessionalService();
        $service->professional_id = $professional->id;
        $service->service_id = $selectedService->id;
        $service->service_name = $selectedService->name ?: 'Online Service';
        $service->category = $service->service_name;
        $service->duration = $validated['serviceDuration'];
        $service->description = 'Online session service';
        $service->features = $validated['features'] ?? ['online'];
        $service->tags = $validated['serviceTags'] ?? null;
        $service->requirements = $validated['serviceRequirements'] ?? null;
        $this->storeImage($request, $service, $professional->id);

        try {
            $created = DB::transaction(function () use ($professional, $service, $subServiceIds) {
                Professional::whereKey($professional->id)->lockForUpdate()->firstOrFail();
                if (ProfessionalService::where('professional_id', $professional->id)->exists()) {
                    return false;
                }

                $service->save();
                if ($subServiceIds) {
                    $service->subServices()->attach($subServiceIds);
                }

                return true;
            });
        } catch (\Throwable $exception) {
            $this->deleteImage($service->image_path);
            Log::error('Failed to create professional service.', [
                'professional_id' => $professional->id,
                'exception' => $exception,
            ]);
            throw new ProfessionalModuleException('The service could not be saved. Please try again.', 500);
        }

        if (! $created) {
            $this->deleteImage($service->image_path);
            throw new ProfessionalModuleException('You can only add one service. Please edit your existing service instead.', 409);
        }

        return $service->fresh(['service', 'subServices']);
    }

    public function update(Request $request, Professional $professional, int $id): ProfessionalService
    {
        $this->requireMappedHub($professional);

        $validated = $this->validateService($request, $professional);
        $service = $this->findOwned($professional, $id);

        if ($service->service_id && (int) $validated['serviceId'] !== (int) $service->service_id) {
            throw new ProfessionalModuleException('The service category cannot be changed after creation.', 422);
        }

        $serviceCategory = Service::findOrFail($validated['serviceId']);
        if (! $this->professionalMayUseOffering($professional, $serviceCategory)) {
            throw new ProfessionalModuleException('You can only use a category matching your registered profile mapping.', 422);
        }

        $subServiceIds = $validated['subServices'] ?? [];
        $this->assertSubServices($professional, $serviceCategory, $subServiceIds, 'One or more selected subcategories do not belong to your category.');

        if (! $service->service_id) {
            $service->service_id = $serviceCategory->id;
            $service->service_name = $serviceCategory->name;
            $service->category = $serviceCategory->name;
        }

        $service->duration = $validated['serviceDuration'];
        $service->description = 'Online session service';
        $service->features = $validated['features'] ?? ['online'];
        $service->tags = $validated['serviceTags'] ?? null;
        $service->requirements = $validated['serviceRequirements'] ?? null;
        if (empty($service->category)) {
            $service->category = $service->service_name;
        }

        $oldImagePath = null;
        if ($request->hasFile('serviceImage')) {
            $oldImagePath = $service->image_path;
            $this->storeImage($request, $service, $professional->id);
        }

        try {
            DB::transaction(function () use ($service, $subServiceIds) {
                $service->save();
                $service->subServices()->sync($subServiceIds);
            });
        } catch (\Throwable $exception) {
            if ($request->hasFile('serviceImage') && $service->image_path) {
                $this->deleteImage($service->image_path);
            }
            Log::error('Failed to update professional service.', [
                'professional_id' => $service->professional_id,
                'service_id' => $service->id,
                'exception' => $exception,
            ]);
            throw new ProfessionalModuleException('The service could not be saved. Please try again.', 500);
        }

        if ($oldImagePath) {
            $this->deleteImage($oldImagePath);
        }

        return $service->fresh(['service', 'subServices']);
    }

    public function destroy(Professional $professional, int $id): void
    {
        $service = $this->findOwned($professional, $id);

        if (Rate::where('professional_service_id', $service->id)->exists()
            || Availability::where('professional_service_id', $service->id)->exists()) {
            throw new ProfessionalModuleException(
                'This service cannot be deleted while rates or availability are linked to it.',
                409,
            );
        }

        $imagePath = $service->image_path;
        $service->subServices()->detach();
        $service->delete();
        $this->deleteImage($imagePath);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(ProfessionalService $service, ?Professional $professional = null): array
    {
        $catalog = app(CategoryCatalog::class);
        $categoryLabel = $catalog->displayCategoryLabelForProfessionalService($professional, $service);

        return [
            'id' => $service->id,
            'service_id' => $service->service_id,
            'catalogue_category' => $categoryLabel,
            'service_name' => $categoryLabel,
            'mapping_required' => $categoryLabel === CategoryCatalog::MAPPING_REQUIRED_LABEL,
            'duration' => $service->duration,
            'features' => is_array($service->features) ? array_values($service->features) : [],
            'tags' => $service->tags,
            'requirements' => $service->requirements,
            'image_path' => $service->image_path,
            'sub_services' => $service->subServices->map(fn ($sub) => [
                'id' => (int) $sub->id,
                'name' => (string) $sub->name,
            ])->values()->all(),
            'can_delete' => ! Rate::where('professional_service_id', $service->id)->exists()
                && ! Availability::where('professional_service_id', $service->id)->exists(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mutationMeta(Professional $professional): array
    {
        $fresh = $professional->fresh(['profile', 'professionalServices.service']);

        return [
            'setup' => $this->setupSlice($fresh),
            'eligibility' => $this->eligibilitySlice($fresh),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateService(Request $request, Professional $professional): array
    {
        $maxSubs = $this->maxSelectableSubcategories($professional);

        return $request->validate([
            'serviceId' => 'required|integer|exists:services,id',
            'serviceDuration' => 'required|integer|min:15|max:240',
            'features' => 'nullable|array|max:20',
            'features.*' => 'string|max:255',
            'serviceTags' => 'nullable|string|max:1000',
            'serviceRequirements' => 'nullable|string|max:5000',
            'subServices' => 'nullable|array|max:'.$maxSubs,
            'subServices.*' => 'required|integer|distinct|exists:sub_services,id',
            'serviceImage' => 'nullable|image|max:5120',
        ]);
    }

    /**
     * @param  list<int|string>  $subServiceIds
     */
    private function assertSubServices(Professional $professional, Service $service, array $subServiceIds, string $message = 'One or more selected subcategories do not belong to the selected category.'): void
    {
        if ($subServiceIds === []) {
            return;
        }

        $mappedHub = $this->requireMappedHub($professional);
        $catalog = app(CategoryCatalog::class);
        foreach ($subServiceIds as $id) {
            if (! $catalog->catalogueSubcategoryForHub((int) $id, $mappedHub->slug)) {
                throw new ProfessionalModuleException($message, 422);
            }
        }
    }

    private function professionalMayUseOffering(Professional $professional, Service $service, ?ExpertCategory $mappedHub = null): bool
    {
        if (! $service->is_bookable) {
            return false;
        }

        $mappedHub ??= $this->resolveMappedHubCategory($professional);
        $profile = $professional->profile;

        if ($mappedHub) {
            $allowed = app(CategoryCatalog::class)->bookableServiceIdsForHub($mappedHub->slug);
            if (in_array((int) $service->id, $allowed, true)) {
                return true;
            }
        }

        if ($profile?->consultation_service_id) {
            return (int) $profile->consultation_service_id === (int) $service->id;
        }

        return false;
    }

    private function requireMappedHub(Professional $professional): ExpertCategory
    {
        $mappedHub = $this->resolveMappedHubCategory($professional);
        if (! $mappedHub) {
            throw new ProfessionalModuleException(self::CATALOGUE_MAPPING_REQUIRED, 422);
        }

        return $mappedHub;
    }

    private function resolveMappedHubCategory(Professional $professional): ?ExpertCategory
    {
        return app(CategoryCatalog::class)->resolveCatalogueHubForProfessional($professional);
    }

    private function resolveConsultationOfferingId(Professional $professional, ExpertCategory $mappedHub): ?int
    {
        $profile = $professional->profile;
        if ($profile?->consultation_service_id) {
            $offering = Service::query()->bookable()->find($profile->consultation_service_id);
            if ($offering && $this->professionalMayUseOffering($professional, $offering, $mappedHub)) {
                return (int) $offering->id;
            }
        }

        return app(CategoryCatalog::class)->primaryBookableOfferingForHub($mappedHub->slug)?->id;
    }

    /**
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function catalogueSubcategoryOptions(ExpertCategory $mappedHub): array
    {
        return app(CategoryCatalog::class)->registrationConsultationOptions((int) $mappedHub->id);
    }

    private function matchesSpecialization(Professional $professional, Service $service, string $specialization): bool
    {
        if (! $service->is_bookable) {
            return false;
        }
        if ($this->catalogue->classifyService($service)['role'] !== 'consultation_offering'
            && $this->access->consultationCatalogueExists()) {
            return false;
        }

        $profile = $professional->profile;
        if ($profile?->consultation_service_id) {
            return (int) $profile->consultation_service_id === (int) $service->id;
        }
        if ($profile?->expert_category_id) {
            return (int) $profile->expert_category_id === (int) $service->expert_category_id;
        }

        $primary = strtolower(trim(explode(',', $specialization)[0]));

        return $primary !== '' && strtolower((string) $service->name) === $primary;
    }

    /**
     * When a profile has no stored category, list consultation offerings for the
     * expert category already related to the professional's Explore hub link.
     * Does not choose or write a mapping.
     *
     * @return \Illuminate\Support\Collection<int, Service>
     */
    private function offeringsForLinkedExploreHub(Professional $professional): \Illuminate\Support\Collection
    {
        $linked = $this->access->canonicalProfessionalService($professional)?->service;
        if (! $linked) {
            return collect();
        }

        $class = $this->catalogue->classifyService($linked);
        if ($class['role'] !== 'explore_hub' || empty($class['category'])) {
            return collect();
        }

        $category = $this->registry->findBySlug((string) $class['category']);
        if (! $category) {
            return collect();
        }

        return $this->registry->bookableServices((int) $category->id);
    }

    private function storeImage(Request $request, ProfessionalService $service, int $professionalId): void
    {
        if (! $request->hasFile('serviceImage')) {
            return;
        }

        try {
            $service->image_path = $this->uploadImage($request, 'serviceImage', 'uploads/professional/photo');
            if (! $service->image_path) {
                throw new ProfessionalModuleException('Image upload failed.', 400);
            }
        } catch (ProfessionalModuleException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            Log::error('Failed to upload professional service image.', [
                'professional_id' => $professionalId,
                'exception' => $exception,
            ]);
            throw new ProfessionalModuleException('The service image could not be uploaded. Please try again.', 500);
        }
    }

    private function subServiceIsActive(mixed $sub): bool
    {
        $status = method_exists($sub, 'getRawOriginal')
            ? $sub->getRawOriginal('status')
            : ($sub->status ?? null);

        return $status === 1 || $status === '1' || $status === 'active' || $status === true;
    }

    private function deleteImage(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function setupSlice(Professional $professional): array
    {
        $stats = $this->dashboard->for($professional);

        return $stats['setup'];
    }

    /**
     * @return array<string, mixed>
     */
    private function eligibilitySlice(Professional $professional): array
    {
        return [
            'publicly_visible' => $this->eligibility->isPubliclyVisible($professional),
            'booking_eligible' => $this->eligibility->isPubliclyVisible($professional)
                && $this->eligibility->bookingBlockReason($professional) === null,
            'booking_block_reason' => $this->eligibility->bookingBlockReason($professional),
            'mapping_review' => $this->registry->professionalHasOpenMappingReview((int) $professional->id),
            'preview_banner' => $this->eligibility->previewBanner($professional),
        ];
    }
}
