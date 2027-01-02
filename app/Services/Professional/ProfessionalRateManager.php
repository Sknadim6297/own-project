<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Services\CategoryCatalog;
use App\Services\Dashboard\ProfessionalDashboardStats;
use App\Services\ExpertCategoryRegistry;
use App\Support\Catalogue\YuktiOneSessionPlans;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ProfessionalRateManager
{
    /** @deprecated Use YuktiOneSessionPlans::creatable() */
    public const SESSION_TYPES = [];

    public function __construct(
        private readonly ExpertConsultationAccess $access,
        private readonly ExpertEligibility $eligibility,
        private readonly ExpertCategoryRegistry $registry,
        private readonly ProfessionalDashboardStats $dashboard,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Professional $professional): array
    {
        $rates = $this->ownedRatesQuery($professional)
            ->with(['professionalService.service', 'subService'])
            ->orderBy('id')
            ->get();

        $professional->loadMissing(['professionalServices.service', 'professionalServices.subServices']);
        $services = $this->access->uniqueConsultationLinks($professional);
        $services->load(['service', 'subServices']);

        return [
            'rates' => $rates->map(fn (Rate $rate) => $this->present($rate))->values()->all(),
            'session_types' => array_column(YuktiOneSessionPlans::creatable(), 'name'),
            'session_plans' => YuktiOneSessionPlans::creatable(),
            'services' => $services->map(function (ProfessionalService $service) use ($professional) {
                $catalog = app(CategoryCatalog::class);
                $label = $catalog->displayCategoryLabelForProfessionalService($professional, $service);

                return [
                    'id' => $service->id,
                    'service_id' => $service->service_id,
                    'name' => $label,
                    'catalogue_category' => $label,
                    'sub_services' => $service->subServices->map(fn ($sub) => [
                        'id' => (int) $sub->id,
                        'name' => (string) $sub->name,
                    ])->values()->all(),
                ];
            })->values()->all(),
            'can_create' => $services->isNotEmpty(),
            'setup' => $this->dashboard->for($professional)['setup'],
            'eligibility' => $this->eligibilitySlice($professional),
        ];
    }

    /**
     * @return list<array{session_type: string, sub_service_id: int|null}>
     */
    public function usedCombinations(Professional $professional, int $professionalServiceId): array
    {
        $service = ProfessionalService::where('professional_id', $professional->id)->find($professionalServiceId);
        if (! $service) {
            throw new ProfessionalModuleException('Service not found.', 404);
        }

        return Rate::where('professional_id', $professional->id)
            ->where(function ($query) use ($service) {
                $query->where('professional_service_id', $service->id)
                    ->orWhereNull('professional_service_id');
            })
            ->get(['session_type', 'sub_service_id'])
            ->map(fn (Rate $rate) => [
                'session_type' => $rate->session_type,
                'sub_service_id' => $rate->sub_service_id !== null ? (int) $rate->sub_service_id : null,
            ])
            ->values()
            ->all();
    }

    public function findOwned(Professional $professional, int $id): Rate
    {
        $rate = $this->ownedRatesQuery($professional)
            ->with(['professionalService.service', 'subService'])
            ->where('id', $id)
            ->first();

        if (! $rate) {
            throw new ProfessionalModuleException('Rate not found.', 404);
        }

        return $rate;
    }

    /**
     * @return list<Rate>
     */
    public function store(Request $request, Professional $professional): array
    {
        $validated = $request->validate([
            'professional_service_id' => 'required|integer|exists:professional_services,id',
            'rateData' => 'required|array|min:1|max:100',
            'rateData.*.session_type' => 'required|string|max:64',
            'rateData.*.sub_service_id' => 'nullable|exists:sub_services,id',
            'rateData.*.num_sessions' => 'nullable|integer|min:1|max:10000',
            'rateData.*.rate_per_session' => 'nullable|numeric|min:0|max:999999.99',
            'rateData.*.final_rate' => 'nullable|numeric|min:0|max:999999.99',
            'rateData.*.is_active' => 'nullable|boolean',
            'rateData.*.features' => 'nullable|array',
            'rateData.*.features.*' => 'nullable|string|max:255',
        ]);

        $professionalService = ProfessionalService::where('professional_id', $professional->id)
            ->with('subServices')
            ->find($validated['professional_service_id']);
        if (! $professionalService) {
            throw new ProfessionalModuleException('You can only add rates for your own service.', 404);
        }

        $allowedSubServiceIds = array_map('intval', $professionalService->subServices->modelKeys());
        $combinations = [];
        $normalizedRows = [];
        $ordered = collect($validated['rateData'])->sortBy(function (array $rate) {
            $plan = YuktiOneSessionPlans::find($rate['session_type'] ?? '');

            return $plan && ! ($plan['fixed_sessions'] ?? true)
                ? (int) ($rate['num_sessions'] ?? 999)
                : ($plan['sessions'] ?? 999);
        })->values();
        foreach ($ordered as $rate) {
            if (! empty($rate['sub_service_id']) && ! in_array((int) $rate['sub_service_id'], $allowedSubServiceIds, true)) {
                throw new ProfessionalModuleException('A selected sub-service does not belong to your service.', 422);
            }
            $key = $rate['session_type'].'|'.($rate['sub_service_id'] ?? 'null');
            if (isset($combinations[$key])) {
                throw new ProfessionalModuleException('Duplicate session types with the same sub-service are not allowed in the same submission.', 422);
            }
            $combinations[$key] = true;
            if ($this->combinationExists($professional->id, (int) $professionalService->id, $rate['session_type'], $rate['sub_service_id'] ?? null)) {
                $subServiceMsg = isset($rate['sub_service_id']) ? ' with this sub-service' : '';
                throw new ProfessionalModuleException('You already have a rate for session type "'.$rate['session_type'].'"'.$subServiceMsg.'.', 422);
            }
            $normalizedRows[] = $rate;
        }
        $validated['rateData'] = $normalizedRows;

        try {
            return DB::transaction(function () use ($professional, $professionalService, $validated) {
                ProfessionalService::where('professional_id', $professional->id)
                    ->lockForUpdate()
                    ->findOrFail($professionalService->id);

                $created = [];
                foreach ($validated['rateData'] as $rate) {
                    if ($this->combinationExists($professional->id, (int) $professionalService->id, $rate['session_type'], $rate['sub_service_id'] ?? null)) {
                        throw new ProfessionalModuleException('A rate already exists for this session type and service.', 422);
                    }
                    try {
                        $normalized = YuktiOneSessionPlans::normalizeWrite($rate, (int) $professional->id, $rate['sub_service_id'] ?? null);
                    } catch (InvalidArgumentException $exception) {
                        throw new ProfessionalModuleException($exception->getMessage(), 422);
                    }
                    if ($normalized['final_rate'] > 999999.99) {
                        throw new ProfessionalModuleException('The final rate cannot exceed ₹999,999.99.', 422);
                    }
                    $created[] = Rate::create(array_merge([
                        'professional_id' => $professional->id,
                        'professional_service_id' => $professionalService->id,
                        'service_id' => $professionalService->service_id,
                        'sub_service_id' => $rate['sub_service_id'] ?? null,
                        'features' => $this->cleanFeatures($rate['features'] ?? null),
                    ], YuktiOneSessionPlans::attributesForSave($normalized)));
                }

                return $created;
            });
        } catch (ProfessionalModuleException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Failed to create professional rates.', [
                'professional_id' => $professional->id,
                'exception' => $exception,
            ]);
            throw new ProfessionalModuleException('An error occurred while adding the rates. Please try again.', 500);
        }
    }

    public function update(Request $request, Professional $professional, int $id): Rate
    {
        $rate = $this->findOwned($professional, $id);
        $validated = $request->validate([
            'session_type' => 'required|string|max:64',
            'num_sessions' => 'nullable|integer|min:1|max:10000',
            'rate_per_session' => 'nullable|numeric|min:0|max:999999.99',
            'final_rate' => 'nullable|numeric|min:0|max:999999.99',
            'is_active' => 'nullable|boolean',
            'features' => 'nullable|array',
            'features.*' => 'nullable|string|max:255',
        ]);

        try {
            $normalized = YuktiOneSessionPlans::normalizeWrite($validated, (int) $professional->id, $rate->sub_service_id, $rate);
        } catch (InvalidArgumentException $exception) {
            throw new ProfessionalModuleException($exception->getMessage(), 422);
        }

        if ($normalized['final_rate'] > 999999.99) {
            throw new ProfessionalModuleException('The final rate cannot exceed ₹999,999.99.', 422);
        }

        $duplicate = Rate::where('professional_id', $rate->professional_id)
            ->where(function ($query) use ($rate) {
                $query->where('professional_service_id', $rate->professional_service_id)
                    ->orWhereNull('professional_service_id');
            })
            ->where('session_type', $normalized['session_type'])
            ->where('sub_service_id', $rate->sub_service_id)
            ->where('id', '!=', $rate->id)
            ->exists();
        if ($duplicate) {
            throw new ProfessionalModuleException('A rate already exists for this session type and service.', 422);
        }

        $rate->update(array_merge(
            YuktiOneSessionPlans::attributesForSave($normalized),
            ['features' => array_key_exists('features', $validated) ? $this->cleanFeatures($validated['features']) : $rate->features]
        ));

        return $rate->fresh(['professionalService.service', 'subService']);
    }

    public function destroy(Professional $professional, int $id): void
    {
        $this->findOwned($professional, $id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Rate $rate): array
    {
        $rate->loadMissing('professionalService.professional.profile', 'professionalService.service');
        $catalog = app(CategoryCatalog::class);
        $categoryLabel = $catalog->displayCategoryLabelForProfessionalService(
            $rate->professionalService?->professional,
            $rate->professionalService,
        );

        return [
            'id' => $rate->id,
            'professional_service_id' => $rate->professional_service_id,
            'service_id' => $rate->service_id,
            'catalogue_category' => $categoryLabel,
            'service_name' => $categoryLabel !== CategoryCatalog::MAPPING_REQUIRED_LABEL
                ? $categoryLabel
                : ($rate->subService?->name ?? CategoryCatalog::MAPPING_REQUIRED_LABEL),
            'sub_service_id' => $rate->sub_service_id,
            'sub_service_name' => $rate->subService?->name,
            'session_type' => $rate->session_type,
            'num_sessions' => (int) $rate->num_sessions,
            'rate_per_session' => YuktiOneSessionPlans::perSessionPrice($rate->final_rate, (int) $rate->num_sessions),
            'final_rate' => (float) $rate->final_rate,
            'features' => is_array($rate->features) ? array_values($rate->features) : [],
            'legacy_unlinked' => $rate->professional_service_id === null,
            'duration' => $rate->duration,
        ] + YuktiOneSessionPlans::present($rate);
    }

    /**
     * @return array<string, mixed>
     */
    public function mutationMeta(Professional $professional): array
    {
        $fresh = $professional->fresh(['profile', 'professionalServices.service']);

        return [
            'setup' => $this->dashboard->for($fresh)['setup'],
            'eligibility' => $this->eligibilitySlice($fresh),
        ];
    }

    private function ownedRatesQuery(Professional $professional)
    {
        return Rate::query()
            ->where('professional_id', $professional->id)
            ->where(function ($query) use ($professional) {
                $query->whereNull('professional_service_id')
                    ->orWhereHas('professionalService', fn ($inner) => $inner->where('professional_id', $professional->id));
            });
    }

    private function combinationExists(int $professionalId, int $professionalServiceId, string $sessionType, mixed $subServiceId): bool
    {
        return Rate::where('professional_id', $professionalId)
            ->where(function ($query) use ($professionalServiceId) {
                $query->where('professional_service_id', $professionalServiceId)
                    ->orWhereNull('professional_service_id');
            })
            ->where('session_type', $sessionType)
            ->where('sub_service_id', $subServiceId)
            ->exists();
    }

    /**
     * @param  list<mixed>|null  $features
     * @return list<string>|null
     */
    private function cleanFeatures(mixed $features): ?array
    {
        if (! is_array($features)) {
            return null;
        }
        $clean = array_values(array_filter($features, fn ($feature) => is_string($feature) && ! empty(trim($feature))));

        return $clean === [] ? null : $clean;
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
