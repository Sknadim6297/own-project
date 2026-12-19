<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\ProfessionalOtherInformation;
use App\Services\Dashboard\ProfessionalDashboardStats;
use App\Support\Experts\ExpertEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProfessionalOtherInformationManager
{
    public function __construct(
        private readonly ProfessionalDashboardStats $dashboard,
        private readonly ExpertEligibility $eligibility,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Professional $professional): array
    {
        $rows = ProfessionalOtherInformation::query()
            ->where('professional_id', $professional->id)
            ->orderBy('id')
            ->get();

        return [
            'records' => $rows->map(fn (ProfessionalOtherInformation $info) => $this->present($info))->values()->all(),
            'can_create' => $rows->isEmpty(),
            'setup' => $this->dashboard->for($professional)['setup'],
            'eligibility' => $this->eligibilitySlice($professional),
        ];
    }

    public function findOwned(Professional $professional, int $id): ProfessionalOtherInformation
    {
        $info = ProfessionalOtherInformation::query()
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();

        if (! $info) {
            throw new ProfessionalModuleException('Other Information not found.', 404);
        }

        return $info;
    }

    public function store(Request $request, Professional $professional): ProfessionalOtherInformation
    {
        if (ProfessionalOtherInformation::where('professional_id', $professional->id)->exists()) {
            throw new ProfessionalModuleException('Other Information already exists. Edit the existing entry instead.', 409);
        }

        $validated = $this->validateInformation($request);
        $created = DB::transaction(function () use ($professional, $validated) {
            Professional::whereKey($professional->id)->lockForUpdate()->firstOrFail();
            if (ProfessionalOtherInformation::where('professional_id', $professional->id)->exists()) {
                return null;
            }

            return $this->saveInformation(new ProfessionalOtherInformation(), $validated, $professional->id);
        });

        if (! $created) {
            throw new ProfessionalModuleException('Other Information already exists. Edit the existing entry instead.', 409);
        }

        return $created;
    }

    public function update(Request $request, Professional $professional, int $id): ProfessionalOtherInformation
    {
        $info = $this->findOwned($professional, $id);
        $validated = $this->validateInformation($request);

        return $this->saveInformation($info, $validated, $professional->id);
    }

    public function destroy(Professional $professional, int $id): void
    {
        $this->findOwned($professional, $id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(ProfessionalOtherInformation $info): array
    {
        $services = $this->decodeList($info->requested_service);
        $prices = $this->decodeList($info->price);
        $education = $info->education;
        if (is_string($education)) {
            $education = json_decode($education, true);
        }
        $education = is_array($education) ? $education : [];
        $colleges = is_array($education['college_name'] ?? null) ? array_values($education['college_name']) : [];
        $degrees = is_array($education['degree'] ?? null) ? array_values($education['degree']) : [];

        return [
            'id' => $info->id,
            'sub_heading' => $info->sub_heading,
            'requested_service' => $services,
            'price' => $prices,
            'education_statement' => $info->education_statement,
            'college_name' => $colleges,
            'degree' => $degrees,
            'specializations' => $this->decodeList($info->specializations),
        ];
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

    /**
     * @return array<string, mixed>
     */
    public function validateInformation(Request $request): array
    {
        $validated = $request->validate([
            'sub_heading' => 'required|string|max:255',
            'requested_service' => 'required|array|min:1|max:20',
            'requested_service.*' => 'required|string|max:255',
            'price' => 'required|array|min:1|max:20',
            'price.*' => 'required|numeric|min:0|max:999999999.99',
            'education_statement' => 'nullable|string|max:5000',
            'college_name' => 'nullable|array|max:20',
            'college_name.*' => 'nullable|string|max:255',
            'degree' => 'nullable|array|max:20',
            'degree.*' => 'nullable|string|max:255',
        ]);

        $serviceKeys = array_keys($validated['requested_service']);
        $priceKeys = array_keys($validated['price']);
        sort($serviceKeys);
        sort($priceKeys);
        if ($serviceKeys !== $priceKeys) {
            throw ValidationException::withMessages([
                'price' => 'Each requested service must have exactly one price.',
            ]);
        }

        $collegeNames = $validated['college_name'] ?? [];
        $degrees = $validated['degree'] ?? [];
        $collegeKeys = array_keys($collegeNames);
        $degreeKeys = array_keys($degrees);
        sort($collegeKeys);
        sort($degreeKeys);
        if ($collegeKeys !== $degreeKeys) {
            throw ValidationException::withMessages([
                'education' => 'Each education entry must include both a college and a degree.',
            ]);
        }

        ksort($validated['requested_service']);
        ksort($validated['price']);
        ksort($collegeNames);
        ksort($degrees);
        $validated['college_name'] = array_values($collegeNames);
        $validated['degree'] = array_values($degrees);
        $validated['requested_service'] = array_values($validated['requested_service']);
        $validated['price'] = array_values($validated['price']);

        return $validated;
    }

    public function saveInformation(
        ProfessionalOtherInformation $info,
        array $validated,
        int $professionalId
    ): ProfessionalOtherInformation {
        $info->professional_id = $professionalId;
        $info->sub_heading = $validated['sub_heading'];
        $info->requested_service = json_encode(array_values($validated['requested_service']));
        $info->price = json_encode(array_values($validated['price']));
        $info->education_statement = $validated['education_statement'] ?? null;
        $info->education = json_encode([
            'college_name' => $validated['college_name'],
            'degree' => $validated['degree'],
        ]);
        $info->save();

        return $info->fresh();
    }

    /**
     * @return list<mixed>
     */
    private function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? array_values($decoded) : [];
        }

        return [];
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
            'preview_banner' => $this->eligibility->previewBanner($professional),
        ];
    }
}
