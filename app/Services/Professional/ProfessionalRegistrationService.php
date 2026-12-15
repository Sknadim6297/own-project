<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\Profile;
use App\Models\Service;
use App\Services\AccountRecovery;
use App\Traits\ImageUploadTraits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfessionalRegistrationService
{
    use ImageUploadTraits;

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
            'consultation_service_id' => 'required|integer|exists:services,id',
            'display_title' => 'nullable|string|max:255',
            'experience' => 'required|string|in:0-2,2-4,4-6,6-8,8-10,10+',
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
        $verifiedEmail = AccountRecovery::normalizeEmail($verifiedEmail);
        $requestEmail = AccountRecovery::normalizeEmail((string) $request->input('email'));

        if ($verifiedEmail === '' || $verifiedEmail !== $requestEmail) {
            throw ValidationException::withMessages([
                'email' => ['Email address does not match the verified email.'],
            ]);
        }

        if (app(AccountRecovery::class)->professionalEmailTaken($verifiedEmail)) {
            throw ValidationException::withMessages([
                'email' => ['This email address is already registered. Please login instead.'],
            ]);
        }

        [$validationRules, $customMessages] = $this->validationRulesAndMessages($request);
        $request->validate($validationRules, $customMessages);

        $consultationService = Service::query()
            ->bookableActive()
            ->whereKey((int) $request->consultation_service_id)
            ->where('expert_category_id', (int) $request->expert_category_id)
            ->first();
        if (! $consultationService) {
            throw ValidationException::withMessages([
                'consultation_service_id' => ['Select a consultation type that belongs to the selected category.'],
            ]);
        }

        $displayTitle = trim((string) $request->input('display_title', ''));
        if ($displayTitle === '') {
            $displayTitle = $consultationService->name;
        }

        $professional = Professional::create([
            'name' => $request->first_name.' '.$request->last_name,
            'email' => $verifiedEmail,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'status' => 'pending',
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

        Profile::create([
            'professional_id' => $professional->id,
            'name' => $request->first_name.' '.$request->last_name,
            'phone' => $request->phone,
            'email' => $verifiedEmail,
            'specialization' => $displayTitle,
            'expert_category_id' => $consultationService->expert_category_id,
            'consultation_service_id' => $consultationService->id,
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
        ]);

        return $professional->fresh('profile');
    }
}