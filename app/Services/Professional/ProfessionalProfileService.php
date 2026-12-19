<?php

namespace App\Services\Professional;

use App\Http\Controllers\Api\V1\ExpertController;
use App\Models\Professional;
use App\Models\Profile;
use App\Support\Experts\ExpertEligibility;
use App\Traits\ImageUploadTraits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfessionalProfileService
{
    use ImageUploadTraits;

    public function __construct(
        private readonly ProfessionalDocumentAccess $documents,
        private readonly ExpertEligibility $eligibility,
        private readonly ExpertController $experts,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function ownerPayload(Professional $professional, ?string $origin = null): array
    {
        $professional->loadMissing('profile');
        $profile = $professional->profile ?? Profile::query()->where('professional_id', $professional->id)->first();

        return [
            'professional' => [
                'id' => $professional->id,
                'name' => $professional->name,
                'email' => $professional->email,
                'phone' => $professional->phone,
                'status' => $professional->status,
                'active' => (bool) $professional->active,
            ],
            'profile' => $profile ? $this->ownerProfilePayload($profile, $origin) : null,
            'documents' => $this->documents->metadataFor($professional),
            'eligibility' => $this->eligibilityPayload($professional),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function previewPayload(Professional $professional): array
    {
        $professional->loadMissing(['profile', 'professionalServices.service', 'professionalServices.subServices', 'rates']);
        $expert = $this->experts->presentExpert($professional, true);
        if (! $expert) {
            throw ValidationException::withMessages([
                'profile' => 'Complete your professional profile before previewing it.',
            ]);
        }

        $public = $this->eligibility->isPubliclyVisible($professional);
        $banner = $public ? null : $this->eligibility->previewBanner($professional);
        $bookingBlockReason = $this->eligibility->bookingBlockReason($professional);
        if (! $public) {
            $bookingBlockReason ??= 'This profile is not available for public booking.';
        }

        return [
            'expert' => $expert,
            'publicly_visible' => $public,
            'booking_enabled' => $public && $bookingBlockReason === null,
            'booking_block_reason' => $bookingBlockReason,
            'preview_banner' => $banner,
        ];
    }

    public function update(Request $request, Professional $professional): Profile
    {
        $profile = Profile::query()->where('professional_id', $professional->id)->firstOrFail();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('professionals', 'email')->ignore($professional->id)],
            'phone' => 'nullable|string|max:30',
            'specialization' => 'nullable|string|max:255',
            'experience' => 'nullable|string|max:255',
            'startingPrice' => 'nullable|string|regex:/^(\d+(\.\d{1,2})?(-\d+(\.\d{1,2})?)?)$/',
            'starting_price' => 'nullable|string|regex:/^(\d+(\.\d{1,2})?(-\d+(\.\d{1,2})?)?)$/',
            'address' => 'nullable|string|max:1000',
            'education' => 'nullable|string|max:5000',
            'comments' => 'nullable|string|max:5000',
            'bio' => 'nullable|string|max:5000',
            'gst_number' => 'nullable|string|max:15',
            'gst_address' => 'nullable|string|max:1000',
            'state_code' => 'nullable|string|max:10',
            'state_name' => 'nullable|string|max:100',
            'gst_certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'photo' => 'nullable|image|max:5120',
            'cropped_photo' => 'nullable|string|max:12000000',
            'gallery' => 'nullable|array|max:20',
            'gallery.*' => 'nullable|image|max:5120',
            'deleted_images' => 'nullable',
            'qualificationDocument' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:10240',
            'qualification_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:10240',
            'idProofDocument' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'id_proof_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'account_holder_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:50',
            'ifsc_code' => 'nullable|string|max:11',
            'account_type' => 'nullable|in:savings,current',
            'bank_branch' => 'nullable|string|max:255',
            'bank_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $filesToDelete = [];

        if ($request->hasFile('photo')) {
            $oldPhoto = $profile->photo;
            $newPhoto = $this->uploadImage($request, 'photo', 'uploads/profiles/photo');
            if ($newPhoto) {
                $profile->photo = $newPhoto;
                if ($oldPhoto) {
                    $filesToDelete[] = $oldPhoto;
                }
            }
        } elseif ($request->filled('cropped_photo')) {
            try {
                $oldPhoto = $profile->photo;
                $profile->photo = $this->uploadBase64Image($request->cropped_photo, 'uploads/profiles/photo');
                if ($oldPhoto) {
                    $filesToDelete[] = $oldPhoto;
                }
            } catch (\Exception $e) {
                Log::error('Base64 image upload failed: '.$e->getMessage());
                throw ValidationException::withMessages([
                    'photo' => 'Photo upload failed. Please try again.',
                ]);
            }
        }

        $currentGallery = $profile->gallery ? json_decode($profile->gallery, true) : [];
        if (! is_array($currentGallery)) {
            $currentGallery = [];
        }

        $deletedImages = $request->input('deleted_images');
        if (is_string($deletedImages)) {
            $deletedImages = json_decode($deletedImages, true);
        }
        if (is_array($deletedImages)) {
            foreach ($deletedImages as $imagePath) {
                $key = array_search($imagePath, $currentGallery, true);
                if ($key !== false) {
                    $filesToDelete[] = $imagePath;
                    unset($currentGallery[$key]);
                }
            }
            $currentGallery = array_values($currentGallery);
        }

        if ($request->hasFile('gallery')) {
            $newImages = $this->uploadMultipleImage($request, 'gallery', 'uploads/profiles/gallery');
            if (is_array($newImages)) {
                $currentGallery = array_merge($currentGallery, $newImages);
            }
        }

        $encodedGallery = json_encode(array_values($currentGallery));
        if ($encodedGallery === false) {
            throw ValidationException::withMessages([
                'gallery' => 'The gallery could not be saved. Please try again.',
            ]);
        }
        $profile->gallery = $encodedGallery;

        $this->replaceUploadedFile($request, $profile, $filesToDelete, 'qualificationDocument', 'qualification_document', 'uploads/profiles/documents');
        $this->replaceUploadedFile($request, $profile, $filesToDelete, 'idProofDocument', 'id_proof_document', 'uploads/profiles/identity');
        $this->replaceUploadedFile($request, $profile, $filesToDelete, 'gst_certificate', 'gst_certificate', 'uploads/profiles/gst');
        $this->replaceUploadedFile($request, $profile, $filesToDelete, 'bank_document', 'bank_document', 'uploads/profiles/bank');

        $profile->professional_id = $professional->id;
        $profile->name = $data['name'];
        $profile->email = $data['email'];
        $profile->phone = $data['phone'] ?? null;
        $profile->specialization = $data['specialization'] ?? null;
        $profile->experience = $data['experience'] ?? null;
        $profile->starting_price = $data['startingPrice'] ?? $data['starting_price'] ?? null;
        $profile->address = $data['address'] ?? null;
        $profile->education = $data['education'] ?? null;
        $profile->comments = $data['comments'] ?? null;
        $profile->bio = $data['bio'] ?? null;
        $profile->gst_number = $data['gst_number'] ?? null;
        $profile->gst_address = $data['gst_address'] ?? null;
        if (array_key_exists('state_code', $data)) {
            $profile->state_code = $data['state_code'] ?? null;
        }
        if (array_key_exists('state_name', $data)) {
            $profile->state_name = $data['state_name'] ?? null;
        }
        $profile->account_holder_name = $data['account_holder_name'] ?? null;
        $profile->bank_name = $data['bank_name'] ?? null;
        $profile->account_number = $data['account_number'] ?? null;
        $profile->ifsc_code = $data['ifsc_code'] ?? null;
        $profile->account_type = $data['account_type'] ?? null;
        $profile->bank_branch = $data['bank_branch'] ?? null;
        $profile->save();

        $professional->name = $data['name'];
        $professional->email = $data['email'];
        $professional->save();

        foreach (array_unique($filesToDelete) as $path) {
            $this->documents->deleteStored(is_string($path) ? $path : null);
            if (is_string($path) && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            } elseif (is_string($path) && file_exists(public_path($path))) {
                unlink(public_path($path));
            }
        }

        $this->documents->privatizeProfile($profile->fresh());

        return $profile->fresh();
    }

    /**
     * @param  list<string>  $filesToDelete
     */
    private function replaceUploadedFile(
        Request $request,
        Profile $profile,
        array &$filesToDelete,
        string $websiteField,
        string $column,
        string $directory,
    ): void {
        $input = $request->hasFile($websiteField) ? $websiteField : ($request->hasFile($column) ? $column : null);
        if (! $input) {
            return;
        }

        $old = $profile->{$column};
        $stored = $this->uploadImage($request, $input, $directory);
        if ($stored) {
            $profile->{$column} = $stored;
            if (is_string($old) && $old !== '') {
                $filesToDelete[] = $old;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function ownerProfilePayload(Profile $profile, ?string $origin): array
    {
        $gallery = [];
        foreach ($this->galleryPaths($profile) as $index => $path) {
            $gallery[] = [
                'index' => $index,
                'path' => $path,
                'url' => $this->publicMediaUrl($path, $origin),
            ];
        }

        return [
            'id' => $profile->id,
            'name' => $profile->name,
            'email' => $profile->email,
            'phone' => $profile->phone,
            'specialization' => $profile->specialization,
            'experience' => $profile->experience,
            'starting_price' => $profile->starting_price,
            'address' => $profile->address,
            'education' => $profile->education,
            'education2' => $profile->education2,
            'comments' => $profile->comments,
            'bio' => $profile->bio,
            'photo' => $profile->photo,
            'photo_url' => $this->publicMediaUrl($profile->photo, $origin),
            'gallery' => $gallery,
            'gst_number' => $profile->gst_number,
            'gst_address' => $profile->gst_address,
            'state_code' => $profile->state_code,
            'state_name' => $profile->state_name,
            'account_holder_name' => $profile->account_holder_name,
            'bank_name' => $profile->bank_name,
            'account_number' => $profile->account_number,
            'ifsc_code' => $profile->ifsc_code,
            'account_type' => $profile->account_type,
            'bank_branch' => $profile->bank_branch,
            'updated_at' => optional($profile->updated_at)?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function eligibilityPayload(Professional $professional): array
    {
        $public = $this->eligibility->isPubliclyVisible($professional);
        $banner = $public ? null : $this->eligibility->previewBanner($professional);

        return [
            'publicly_visible' => $public,
            'booking_eligible' => $public && $this->eligibility->bookingBlockReason($professional) === null,
            'booking_block_reason' => $this->eligibility->bookingBlockReason($professional),
            'preview_label' => $banner['label'] ?? null,
            'preview_detail' => $banner['detail'] ?? null,
        ];
    }

    /**
     * @return list<string>
     */
    private function galleryPaths(Profile $profile): array
    {
        $raw = $profile->gallery;
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $paths = [];
        foreach (array_values($decoded) as $path) {
            if (is_string($path) && $path !== '' && $this->documents->locate($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private function publicMediaUrl(?string $path, ?string $origin): ?string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '' || str_starts_with($path, 'private/')) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $located = $this->documents->locate($path);
        if (! $located) {
            return null;
        }

        if (str_starts_with($path, 'uploads/') && is_file(public_path($path))) {
            $assetPath = $path;
        } else {
            $relative = str_starts_with($path, 'storage/') ? substr($path, strlen('storage/')) : $path;
            $assetPath = 'storage/'.$relative;
        }

        return $origin ? rtrim($origin, '/').'/'.$assetPath : asset($assetPath);
    }
}
