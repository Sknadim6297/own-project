<?php

namespace App\Services\Professional;

use App\Models\Availability;
use App\Models\ExpertCategory;
use App\Models\Professional;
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
            'services' => $services->map(fn (ProfessionalService $service) => $this->present($service))->values()->all(),
            'can_create' => ProfessionalService::where('professional_id', $professional->id)->doesntExist(),
            'one_service_limit' => true,
            'max_sub_services' => 2,
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function optionsPayload(Professional $professional): array
    {
        $context = $this->createContext($professional);
        $profile = $professional->profile;

        return [
            'specialization' => $profile?->specialization,
            'expert_category_id' => $profile?->expert_category_id,
            'consultation_service_id' => $profile?->consultation_service_id,
            'matching_service_id' => $context['matchingServiceId'],
            'can_create' => $context['can_create'],
            'block_reason' => $context['error'],
            'expert_categories' => ExpertCategory::query()
                ->active()
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (ExpertCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                ])
                ->values()
                ->all(),
            'consultation_offerings' => $context['services']->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'expert_category_id' => $service->expert_category_id,
            ])->values()->all(),
            'max_sub_services' => 2,
        ];
    }

    /**
     * @return array{error: ?string, can_create: bool, services: \Illuminate\Support\Collection<int, Service>, specialization: ?string, matchingServiceId: ?int}
     */
    public function createContext(Professional $professional): array
    {
        $professional->loadMissing(['profile', 'professionalServices.service']);
        $profile = $professional->profile;
        $specialization = $profile?->specialization;
        $existing = ProfessionalService::where('professional_id', $professional->id)->exists();
        $services = collect();
        $matchingServiceId = null;
        $error = null;

        if ($existing) {
            $error = 'You can only add one service. Please edit your existing service instead.';
        }

        $intended = $profile?->consultation_service_id
            ? Service::query()->bookable()->find($profile->consultation_service_id)
            : null;
        if ($intended && $this->catalogue->classifyService($intended)['role'] !== 'consultation_offering') {
            $intended = null;
        }

        if (! $intended && $profile?->expert_category_id) {
            $services = Service::query()
                ->bookableActive()
                ->where('expert_category_id', $profile->expert_category_id)
                ->ordered()
                ->get()
                ->filter(fn (Service $service) => $this->catalogue->classifyService($service)['role'] === 'consultation_offering')
                ->values();
        } elseif ($intended) {
            $matchingServiceId = $intended->id;
            $services = collect([$intended]);
        } elseif ($specialization) {
            $exact = $this->registry->resolveConsultationServiceDeterministic((string) $specialization);
            if ($exact) {
                $matchingServiceId = $exact->id;
                $services = collect([$exact]);
            }
        }

        if ($services->isEmpty()) {
            $services = $this->offeringsForLinkedExploreHub($professional);
        }

        if (! $error && ! $profile?->expert_category_id && ! $profile?->consultation_service_id && ! $specialization) {
            $error = 'Please complete your profile category before creating services.';
        } elseif (! $error && $services->isEmpty()) {
            $error = 'No bookable consultation type is linked to your profile. Please contact support.';
        }

        return [
            'error' => $error,
            'can_create' => ! $existing && $error === null,
            'services' => $services,
            'specialization' => $specialization,
            'matchingServiceId' => $matchingServiceId,
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function subServicesFor(Professional $professional, int $serviceId): array
    {
        $service = Service::find($serviceId);
        $specialization = $professional->profile?->specialization;
        if (! $service || ! $specialization || ! $this->matchesSpecialization($professional, $service, $specialization)) {
            throw new ProfessionalModuleException('The selected service is not available for your specialization.', 403);
        }

        return $this->access->consultationSubServices($service)
            ->filter(fn ($sub) => $this->subServiceIsActive($sub))
            ->values()
            ->map(fn ($sub) => ['id' => (int) $sub->id, 'name' => (string) $sub->name])
            ->all();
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

        $validated = $this->validateService($request);
        $selectedService = Service::findOrFail($validated['serviceId']);
        $specialization = $professional->profile?->specialization;
        if (! $specialization || ! $this->matchesSpecialization($professional, $selectedService, $specialization)) {
            throw new ProfessionalModuleException('You can only create services in your registered specialization.', 422);
        }

        $subServiceIds = $validated['subServices'] ?? [];
        $this->assertSubServices($selectedService, $subServiceIds);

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
        $validated = $this->validateService($request);
        $service = $this->findOwned($professional, $id);

        if ($service->service_id && (int) $validated['serviceId'] !== (int) $service->service_id) {
            throw new ProfessionalModuleException('The service category cannot be changed after creation.', 422);
        }

        $serviceCategory = Service::findOrFail($validated['serviceId']);
        $specialization = $professional->profile?->specialization;
        if (! $specialization || ! $this->matchesSpecialization($professional, $serviceCategory, $specialization)) {
            throw new ProfessionalModuleException('You can only use a service category matching your registered specialization.', 422);
        }

        $subServiceIds = $validated['subServices'] ?? [];
        $this->assertSubServices($serviceCategory, $subServiceIds, 'One or more selected sub-services do not belong to your service.');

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
    public function present(ProfessionalService $service): array
    {
        return [
            'id' => $service->id,
            'service_id' => $service->service_id,
            'service_name' => $service->service?->name ?? $service->service_name,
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
    private function validateService(Request $request): array
    {
        return $request->validate([
            'serviceId' => 'required|integer|exists:services,id',
            'serviceDuration' => 'required|integer|min:15|max:240',
            'features' => 'nullable|array|max:20',
            'features.*' => 'string|max:255',
            'serviceTags' => 'nullable|string|max:1000',
            'serviceRequirements' => 'nullable|string|max:5000',
            'subServices' => 'nullable|array|max:2',
            'subServices.*' => 'required|integer|distinct|exists:sub_services,id',
            'serviceImage' => 'nullable|image|max:5120',
        ]);
    }

    /**
     * @param  list<int|string>  $subServiceIds
     */
    private function assertSubServices(Service $service, array $subServiceIds, string $message = 'One or more selected services do not belong to the selected category.'): void
    {
        if ($subServiceIds && collect($subServiceIds)->contains(fn ($id) => ! $this->access->subServiceBelongsToConsultation((int) $id, $service))) {
            throw new ProfessionalModuleException($message, 422);
        }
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
