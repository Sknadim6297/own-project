<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\ProfessionalRejection;
use App\Support\Professional\ProfessionalLifecycle;
use App\Models\Profile;
use App\Models\Service;
use App\Services\AccountRecovery;
use App\Support\Experts\ExpertConsultationCatalogue;
use App\Traits\ImageUploadTraits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProfessionalRegistrationService
{
    use ImageUploadTraits;

    public function __construct(
        private readonly ProfessionalDocumentAccess $documents,
        private readonly ExpertConsultationCatalogue $catalogue,
    ) {}

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public function validationRulesAndMessages(Request $request): array
    {
        $validationRules = [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email',
            'password' => 'required|min:6|confirmed',
            'phone' => 'required|string|max:20',
            'expert_category_id' => 'required|integer|exists:expert_categories,id',
            'consultation_service_id' => 'required|integer',
            'display_title' => 'nullable|string|max:255',
            'experience' => 'required|string|in:'.implode(',', ProfessionalRegistrationCatalog::EXPERIENCE_OPTIONS),
            'address' => 'required|string|max:500',
            'education' => 'required|string|max:255',
            'education2' => 'nullable|string|max:255',
            'comments' => 'nullable|string',
            'id_proof_document' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
            'qualification_document' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
            'profile_photo' => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
            'gallery.*' => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
        ];

        $customMessages = [
            'id_proof_document.required' => 'ID proof document (Aadhaar Card or PAN Card) is required.',
            'id_proof_document.max' => 'ID proof document file size should not exceed 10MB.',
            'profile_photo.mimes' => 'Profile photo must be an image file (JPG, PNG, GIF, WebP).',
            'qualification_document.required' => 'Qualification document is required.',
            'qualification_document.max' => 'Qualification document file size should not exceed 10MB.',
        ];

        if ($request->filled('gst_number')) {
            $validationRules['gst_number'] = 'required|string|max:15';
            $validationRules['gst_address'] = 'required|string|max:1000';
            $validationRules['state_code'] = 'required|string|max:10';
            $validationRules['state_name'] = 'required|string|max:100';
            $validationRules['gst_certificate'] = 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240';
        } else {
            $validationRules['gst_number'] = 'nullable|string|max:15';
            $validationRules['gst_address'] = 'nullable|string|max:1000';
            $validationRules['state_code'] = 'nullable|string|max:10';
            $validationRules['state_name'] = 'nullable|string|max:100';
            $validationRules['gst_certificate'] = 'nullable|file|mimes:pdf,jpg,jpeg,png';
        }

        return [$validationRules, $customMessages];
    }

    public function registerFromRequest(Request $request, string $verifiedEmail): Professional
    {
        $request->request->remove('status');
        $request->request->remove('active');

        $verifiedEmail = AccountRecovery::normalizeEmail($verifiedEmail);
        $requestEmail = AccountRecovery::normalizeEmail((string) $request->input('email'));

        if ($verifiedEmail === '' || $verifiedEmail !== $requestEmail) {
            throw ValidationException::withMessages([
                'email' => ['Email address does not match the verified email.'],
            ]);
        }

        $lock = Cache::lock('professional-register:'.$verifiedEmail, 30);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'email' => ['This application is already being submitted. Please wait.'],
            ]);
        }

        try {
            if (app(AccountRecovery::class)->professionalEmailTaken($verifiedEmail)) {
                throw ValidationException::withMessages([
                    'email' => ['This email address is already registered. Please login instead.'],
                ]);
            }

            [$validationRules, $customMessages] = $this->validationRulesAndMessages($request);
            $request->validate($validationRules, $customMessages);

            $resolved = $this->resolveRegistrationConsultation(
                (int) $request->consultation_service_id,
                (int) $request->expert_category_id,
            );
            $consultationService = $resolved['service'];

            $displayTitle = trim((string) $request->input('display_title', ''));
            if ($displayTitle === '') {
                $displayTitle = $resolved['label'] ?: $consultationService->name;
            }

            $resolvedCity = ProfessionalRegistrationCatalog::resolveCityFromRequest($request);
            $request->merge(['address' => $resolvedCity]);

            $professional = Professional::create([
                'name' => $request->first_name.' '.$request->last_name,
                'email' => $verifiedEmail,
                'phone' => $request->phone,
                'password' => Hash::make($request->password),
                'status' => 'pending',
                'active' => false,
            ]);

            $qualificationPath = $this->uploadImage($request, 'qualification_document', 'uploads/professionals/documents');
            $idProofPath = $request->hasFile('id_proof_document')
                ? $this->uploadImage($request, 'id_proof_document', 'uploads/professionals/identity')
                : null;
            $photoPath = $request->hasFile('profile_photo')
                ? $this->uploadImage($request, 'profile_photo', 'uploads/professionals/photo')
                : null;
            $galleryPath = $request->hasFile('gallery')
                ? $this->uploadMultipleImage($request, 'gallery', 'uploads/professionals/gallery')
                : null;
            $gstCertificatePath = $request->hasFile('gst_certificate')
                ? $this->uploadImage($request, 'gst_certificate', 'uploads/professionals/documents')
                : null;

            $profile = Profile::create(array_filter([
                'professional_id' => $professional->id,
                'name' => $request->first_name.' '.$request->last_name,
                'phone' => $request->phone,
                'email' => $verifiedEmail,
                'specialization' => $displayTitle,
                'expert_category_id' => (int) $request->expert_category_id,
                'consultation_service_id' => $consultationService->id,
                ...(Schema::hasColumn('profiles', 'catalogue_subcategory_id')
                    ? ['catalogue_subcategory_id' => $resolved['subcategory_id']]
                    : []),
                ...(Schema::hasColumn('profiles', 'catalogue_mapping_locked')
                    ? ['catalogue_mapping_locked' => true]
                    : (Schema::hasColumn('profiles', 'catalogue_assignment_locked')
                        ? ['catalogue_assignment_locked' => true]
                        : [])),
                'experience' => $request->experience,
                'starting_price' => null,
                'address' => $request->address,
                'education' => $request->education,
                'education2' => $request->education2,
                'comments' => $request->comments,
                'gst_number' => $request->gst_number ?? null,
                'gst_address' => $request->gst_address ?? null,
                'state_code' => $request->state_code ?? null,
                'state_name' => $request->state_name ?? null,
                'gst_certificate' => $gstCertificatePath,
                'qualification_document' => $qualificationPath,
                'id_proof_document' => $idProofPath,
                'photo' => $photoPath,
                'gallery' => $galleryPath ? json_encode($galleryPath) : null,
            ], fn ($v) => $v !== null));

            $this->documents->privatizeProfile($profile);

            app(ProfessionalRegistrationDraftService::class)->deleteForEmail($verifiedEmail);

            $professional = $professional->fresh(['profile.expertCategory']);
            app(ProfessionalApplicationPendingReviewNotifier::class)->notifySubmission($professional, false);

            return $professional;
        } finally {
            $lock->release();
        }
    }

    public function resubmitFromRequest(Request $request, Professional $professional): Professional
    {
        $request->request->remove('status');
        $request->request->remove('active');

        if ($professional->status !== 'rejected') {
            throw ValidationException::withMessages([
                'status' => ['Only a rejected application can be resubmitted.'],
            ]);
        }

        $lock = Cache::lock('professional-resubmit:'.$professional->id, 30);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'status' => ['This application is already being resubmitted. Please wait.'],
            ]);
        }

        try {
            $validationRules = [
                'name' => 'nullable|string|max:255',
                'phone' => 'nullable|string|min:6|max:15|regex:/^\d+$/',
                'specialization' => 'nullable|string|max:255',
                'display_title' => 'nullable|string|max:255',
                'expert_category_id' => 'nullable|integer|exists:expert_categories,id',
                'consultation_service_id' => 'nullable|integer',
                'experience' => 'nullable|string|in:'.implode(',', ProfessionalRegistrationCatalog::EXPERIENCE_OPTIONS),
                'address' => 'nullable|string|max:500',
                'education' => 'nullable|string|max:255',
                'education2' => 'nullable|string|max:255',
                'comments' => 'nullable|string',
                'qualification_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
                'id_proof_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
                'profile_photo' => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
                'gallery.*' => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
            ];

            $customMessages = [
                'phone.min' => 'Phone number must be at least 6 digits.',
                'phone.max' => 'Phone number cannot exceed 15 digits.',
                'phone.regex' => 'Phone number can only contain digits.',
                'qualification_document.max' => 'Qualification document file size should not exceed 10MB.',
                'id_proof_document.max' => 'ID proof document file size should not exceed 10MB.',
                'profile_photo.max' => 'Profile photo file size should not exceed 5MB.',
                'gallery.*.max' => 'Gallery images should not exceed 5MB each.',
            ];

            $profile = Profile::query()->where('professional_id', $professional->id)->first();
            if (! $profile) {
                $profile = new Profile();
                $profile->professional_id = $professional->id;
                $profile->name = $professional->name;
                $profile->email = $professional->email;
                $profile->phone = $professional->phone;
                $profile->save();
            }

            if ($request->filled('gst_number')) {
                $validationRules['gst_number'] = 'required|string|min:10|max:15';
                $validationRules['gst_address'] = 'required|string|max:1000';
                $validationRules['state_code'] = 'required|string|max:10';
                $validationRules['state_name'] = 'required|string|max:100';
                $validationRules['gst_certificate'] = empty($profile->gst_certificate)
                    ? 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240'
                    : 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240';

                $customMessages['gst_number.required'] = 'GST number is required when providing GST details.';
                $customMessages['gst_number.min'] = 'GST number must be at least 10 characters.';
                $customMessages['gst_number.max'] = 'GST number cannot exceed 15 characters.';
                $customMessages['gst_address.required'] = 'GST address is required when providing GST details.';
                $customMessages['state_code.required'] = 'GST state code is required when providing GST details.';
                $customMessages['state_name.required'] = 'GST state name is required when providing GST details.';
                $customMessages['gst_certificate.required'] = 'GST certificate is required when providing GST details.';
                $customMessages['gst_certificate.max'] = 'GST certificate file size should not exceed 10MB.';
            } else {
                $validationRules['gst_number'] = 'nullable|string|min:10|max:15';
                $validationRules['gst_address'] = 'nullable|string|max:1000';
                $validationRules['state_code'] = 'nullable|string|max:10';
                $validationRules['state_name'] = 'nullable|string|max:100';
                $validationRules['gst_certificate'] = 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240';
                $customMessages['gst_number.min'] = 'GST number must be at least 10 characters.';
                $customMessages['gst_number.max'] = 'GST number cannot exceed 15 characters.';
                $customMessages['gst_certificate.max'] = 'GST certificate file size should not exceed 5MB.';
            }

            $request->validate($validationRules, $customMessages);

            $consultationService = null;
            $resolved = null;
            if ($request->filled('consultation_service_id') || $request->filled('expert_category_id')) {
                $categoryId = (int) ($request->input('expert_category_id') ?: $profile->expert_category_id);
                $storedSubcategoryId = Schema::hasColumn('profiles', 'catalogue_subcategory_id')
                    ? $profile->catalogue_subcategory_id
                    : null;
                $serviceId = (int) ($request->input('consultation_service_id')
                    ?: $storedSubcategoryId
                    ?: $profile->consultation_service_id);
                $resolved = $this->resolveRegistrationConsultation($serviceId, $categoryId);
                $consultationService = $resolved['service'];
                if ($request->filled('consultation_service_id') && ($resolved['label'] ?? '') !== '' && ! $request->filled('display_title') && ! $request->filled('specialization')) {
                    $request->merge(['specialization' => $resolved['label']]);
                }
            }

            $qualificationPath = $request->hasFile('qualification_document')
                ? $this->uploadImage($request, 'qualification_document', 'uploads/professionals/documents')
                : ($profile->qualification_document ?? null);

            $idProofPath = $request->hasFile('id_proof_document')
                ? $this->uploadImage($request, 'id_proof_document', 'uploads/professionals/identity')
                : ($profile->id_proof_document ?? null);

            $photoPath = $request->hasFile('profile_photo')
                ? $this->uploadImage($request, 'profile_photo', 'uploads/professionals/photo')
                : ($profile->photo ?? null);

            $galleryPath = $request->hasFile('gallery')
                ? json_encode($this->uploadMultipleImage($request, 'gallery', 'uploads/professionals/gallery'))
                : ($profile->gallery ?? null);

            $gstCertificatePath = $request->hasFile('gst_certificate')
                ? $this->uploadImage($request, 'gst_certificate', 'uploads/professionals/documents')
                : ($profile->gst_certificate ?? null);

            ProfessionalLifecycle::applyPendingState($professional);
            if ($request->filled('name')) {
                $professional->name = $request->name;
            }
            if ($request->filled('phone')) {
                $professional->phone = $request->phone;
            }
            $professional->save();
            ProfessionalRejection::query()->where('professional_id', $professional->id)->delete();

            $profileUpdates = [
                'qualification_document' => $qualificationPath,
                'id_proof_document' => $idProofPath,
                'photo' => $photoPath,
                'gallery' => $galleryPath,
                'gst_certificate' => $gstCertificatePath,
            ];

            $displayTitle = trim((string) $request->input('display_title', $request->input('specialization', '')));
            if ($consultationService) {
                $profileUpdates['expert_category_id'] = (int) ($request->input('expert_category_id') ?: $profile->expert_category_id);
                $profileUpdates['consultation_service_id'] = $consultationService->id;
                if (Schema::hasColumn('profiles', 'catalogue_subcategory_id')) {
                    $profileUpdates['catalogue_subcategory_id'] = $resolved['subcategory_id'] ?? null;
                }
                if ($displayTitle === '') {
                    $displayTitle = (string) ($request->input('specialization') ?: $consultationService->name);
                }
            }
            if ($displayTitle !== '') {
                $profileUpdates['specialization'] = $displayTitle;
            }

            if ($request->filled('address') || $request->filled('custom_city')) {
                $profileUpdates['address'] = ProfessionalRegistrationCatalog::resolveCityFromRequest($request);
            }

            foreach (['name', 'experience', 'education', 'education2', 'comments', 'gst_number', 'gst_address', 'state_code', 'state_name'] as $field) {
                if ($request->filled($field)) {
                    $profileUpdates[$field] = $request->$field;
                }
            }

            $profile->update($profileUpdates);
            $this->documents->privatizeProfile($profile->fresh());

            $professional = $professional->fresh(['profile.expertCategory']);
            app(ProfessionalApplicationPendingReviewNotifier::class)->notifySubmission($professional, true);

            return $professional;
        } finally {
            $lock->release();
        }
    }

    public function validConsultationOffering(int $serviceId, int $categoryId): Service
    {
        return $this->resolveRegistrationConsultation($serviceId, $categoryId)['service'];
    }

    /**
     * @return array{service: Service, label: string, subcategory_id: ?int}
     */
    public function resolveRegistrationConsultation(int $serviceId, int $categoryId): array
    {
        $catalog = app(\App\Services\CategoryCatalog::class);
        $hub = $catalog->registrationHubs()->firstWhere('id', $categoryId);
        if (! $hub) {
            throw ValidationException::withMessages([
                'expert_category_id' => ['Select a valid area of expertise.'],
            ]);
        }

        $sub = $catalog->catalogueSubcategoryForHub($serviceId, $hub->slug);
        if ($sub) {
            $offering = $catalog->primaryBookableOfferingForHub($hub->slug);
            if (! $offering) {
                throw ValidationException::withMessages([
                    'expert_category_id' => ['Registration is temporarily unavailable for this area of expertise. Please contact support.'],
                ]);
            }

            return [
                'service' => $offering,
                'label' => (string) $sub->name,
                'subcategory_id' => (int) $sub->id,
            ];
        }

        $consultationService = Service::query()
            ->bookableActive()
            ->whereKey($serviceId)
            ->first();

        $allowedIds = $catalog->bookableServiceIdsForHub($hub->slug);
        $belongs = $consultationService
            && $this->catalogue->classifyService($consultationService)['role'] === 'consultation_offering'
            && (
                (int) $consultationService->expert_category_id === $categoryId
                || in_array((int) $consultationService->id, $allowedIds, true)
            );

        if (! $belongs) {
            throw ValidationException::withMessages([
                'consultation_service_id' => ['Select a specialization that belongs to your area of expertise.'],
            ]);
        }

        return [
            'service' => $consultationService,
            'label' => $catalog->categoryLabelForHub($hub),
            'subcategory_id' => null,
        ];
    }
}
