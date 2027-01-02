<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\ProfessionalRejection;
use App\Models\Profile;
use App\Services\Professional\ProfessionalDocumentAccess;
use App\Services\Professional\ProfessionalRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalApplicationController extends Controller
{
    public function show(Request $request, ProfessionalDocumentAccess $documents): JsonResponse
    {
        $professional = $this->professional($request);
        $profile = Profile::query()->where('professional_id', $professional->id)->first();

        return response()->json([
            'status' => 'success',
            'application' => $this->applicationPayload($professional, $profile),
            'documents' => $documents->metadataFor($professional),
        ]);
    }

    public function download(
        Request $request,
        ProfessionalDocumentAccess $documents,
    ): BinaryFileResponse|Response {
        $professional = $this->professional($request);
        $kind = (string) $request->route('kind', 'gallery');
        $index = $request->route('index');

        return $documents->downloadForOwner(
            $professional,
            $kind,
            is_numeric($index) ? (int) $index : null,
        );
    }

    public function resubmit(Request $request, ProfessionalRegistrationService $registration): JsonResponse
    {
        $professional = $this->professional($request);

        try {
            $updated = $registration->resubmitFromRequest($request, $professional);

            return response()->json([
                'status' => 'success',
                'message' => 'Profile updated successfully. It is now under admin review.',
                'application_status' => $updated->status,
            ]);
        } catch (ValidationException $exception) {
            throw $exception;
        }
    }

    public function applicationPayload(Professional $professional, ?Profile $profile): array
    {
        $rejectionReason = null;
        if ($professional->status === 'rejected') {
            $rejectionReason = ProfessionalRejection::query()
                ->where('professional_id', $professional->id)
                ->latest('created_at')
                ->value('reason');
        }

        $name = trim((string) ($profile?->name ?: $professional->name));
        $parts = preg_split('/\s+/', $name, 2) ?: [];

        $catalog = app(\App\Services\CategoryCatalog::class);
        $catalogueLabel = $catalog->legacyCompatibleSpecializationLabel($professional);
        $hub = $catalog->resolveCatalogueHubForProfessional($professional);
        $subcategories = $catalog->catalogueSubcategoryNamesForProfessional($professional);

        return [
            'application_status' => $professional->status,
            'active' => (bool) $professional->active,
            'rejection_reason' => $rejectionReason,
            'name' => $name,
            'first_name' => $parts[0] ?? '',
            'last_name' => $parts[1] ?? '',
            'email' => $professional->email,
            'phone' => $profile?->phone ?: $professional->phone,
            'specialization' => $catalogueLabel ?? $profile?->specialization,
            'display_title' => $catalogueLabel ?? $profile?->specialization,
            'expert_category_id' => $profile?->expert_category_id,
            'consultation_service_id' => $profile?->consultation_service_id,
            'catalogue_subcategory_id' => $profile?->catalogue_subcategory_id,
            'category_label' => $hub ? $catalog->categoryLabelForHub($hub) : null,
            'subcategory_label' => $subcategories[0] ?? null,
            'subcategory_labels' => $subcategories,
            'catalogue_service_offered' => $catalog->catalogueServiceOfferedLabel($professional),
            'experience' => $profile?->experience,
            'address' => $profile?->address,
            'education' => $profile?->education,
            'education2' => $profile?->education2,
            'comments' => $profile?->comments,
            'gst_number' => $profile?->gst_number,
            'gst_address' => $profile?->gst_address,
            'state_code' => $profile?->state_code,
            'state_name' => $profile?->state_name,
            'has_gst' => filled($profile?->gst_number) || filled($profile?->gst_certificate),
        ];
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();

        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }

        $professional->loadMissing('profile');

        return $professional;
    }
}
