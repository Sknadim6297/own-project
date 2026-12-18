<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\ImageHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Customer profile for mobile — same User + CustomerProfile rows as the website.
 * Image uploads use the same public/uploads/profiles path as Customer\ProfileController.
 */
class ProfileController extends Controller
{
    private const ALLOWED_MIME = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/jpg',
    ];

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCustomerProfile($user);
        $user->load('customerProfile');

        return response()->json([
            'status' => 'success',
            'user' => $this->payload($user),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'notes' => 'nullable|string',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'zip_code' => 'required|string|max:20',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $email = \App\Services\AccountRecovery::normalizeEmail($validated['email']);

        if (app(\App\Services\AccountRecovery::class)->customerEmailTaken($email, $user->id)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already in use.',
            ], 422);
        }

        $this->ensureCustomerProfile($user);
        $profile = $user->customerProfile;

        // ConvertEmptyStringsToNull turns "" into null before validation. Use exists()
        // so an explicit clear is applied to both users + customer_profiles (website parity).
        $phone = $request->exists('phone')
            ? ($validated['phone'] ?? null)
            : ($profile->phone ?? $user->phone);
        $address = $request->exists('address')
            ? ($validated['address'] ?? null)
            : $profile->address;
        $notes = $request->exists('notes')
            ? ($validated['notes'] ?? null)
            : $profile->notes;

        $data = [
            'name' => $validated['name'],
            'email' => $email,
            'phone' => $phone,
            'address' => $address,
            'notes' => $notes,
            'city' => $validated['city'],
            'state' => $validated['state'],
            'zip_code' => $validated['zip_code'],
        ];

        if ($request->hasFile('profile_image')) {
            $data['profile_image'] = $this->storeProfileImage($request, $profile->profile_image);
        }

        $profile->update($data);

        $user->update([
            'name' => $validated['name'],
            'email' => $email,
            'phone' => $phone,
        ]);

        $user->refresh()->load('customerProfile');

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully',
            'user' => $this->payload($user),
        ]);
    }

    /**
     * Dedicated multipart upload — same storage rules as website profile edit.
     */
    public function uploadImage(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'profile_image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $this->ensureCustomerProfile($user);
        $profile = $user->customerProfile;
        $path = $this->storeProfileImage($request, $profile->profile_image);
        $profile->update(['profile_image' => $path]);

        $user->refresh()->load('customerProfile');

        return response()->json([
            'status' => 'success',
            'message' => 'Profile image updated successfully',
            'user' => $this->payload($user),
        ]);
    }

    private function storeProfileImage(Request $request, ?string $existingPath): string
    {
        $file = $request->file('profile_image');
        if (! $file || ! $file->isValid()) {
            throw ValidationException::withMessages([
                'profile_image' => 'The profile image could not be uploaded.',
            ]);
        }

        $mime = (string) ($file->getMimeType() ?: '');
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            throw ValidationException::withMessages([
                'profile_image' => 'The profile image must be a JPEG, PNG, or GIF file.',
            ]);
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            $extension = match ($mime) {
                'image/png' => 'png',
                'image/gif' => 'gif',
                default => 'jpg',
            };
        }

        $directory = public_path('uploads/profiles');
        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        if (is_string($existingPath) && $existingPath !== '') {
            $relative = ltrim(str_replace('\\', '/', $existingPath), '/');
            if (str_starts_with($relative, 'uploads/profiles/') && File::isFile(public_path($relative))) {
                File::delete(public_path($relative));
            }
        }

        $filename = time().'_'.Str::lower(Str::random(12)).'.'.$extension;
        $file->move($directory, $filename);

        return 'uploads/profiles/'.$filename;
    }

    private function ensureCustomerProfile(User $user): void
    {
        if ($user->customerProfile) {
            return;
        }

        $user->customerProfile()->create([
            'name' => $user->name ?? '',
            'email' => $user->email ?? '',
            'phone' => $user->phone ?? '',
            'address' => '',
            'notes' => '',
            'city' => '',
            'state' => '',
            'zip_code' => '',
            'profile_image' => null,
        ]);

        $user->unsetRelation('customerProfile');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        $profile = $user->customerProfile;
        $relative = $profile?->profile_image;
        $absolute = null;
        if (is_string($relative) && $relative !== '' && File::isFile(public_path(ltrim($relative, '/')))) {
            $absolute = url(ltrim(str_replace('\\', '/', $relative), '/'));
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_verified' => (bool) $user->email_verified,
            'registration_completed' => (bool) $user->registration_completed,
            'registration_status' => $user->registration_status,
            'customer_profile' => $profile ? [
                'id' => $profile->id,
                'user_id' => $profile->user_id,
                'name' => $profile->name,
                'email' => $profile->email,
                'phone' => $profile->phone,
                'address' => $profile->address,
                'notes' => $profile->notes,
                'city' => $profile->city,
                'state' => $profile->state,
                'zip_code' => $profile->zip_code,
                'profile_image' => $profile->profile_image,
                'profile_image_url' => $absolute ?? ImageHelper::customerAvatarUrl($user, $profile),
            ] : null,
        ];
    }
}
