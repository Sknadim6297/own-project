<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\Profile;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProfessionalDocumentAccess
{
    public const SENSITIVE_FIELDS = [
        'id_proof_document',
        'qualification_document',
        'gst_certificate',
        'bank_document',
    ];

    public const DOWNLOAD_KINDS = [
        'id_proof' => 'id_proof_document',
        'qualification' => 'qualification_document',
        'gst_certificate' => 'gst_certificate',
        'photo' => 'photo',
        'bank_document' => 'bank_document',
    ];

    /**
     * @return list<array{kind: string, label: string, present: bool, file_name: string|null, mime: string|null}>
     */
    public function metadataFor(Professional $professional): array
    {
        $profile = $professional->profile ?? Profile::query()->where('professional_id', $professional->id)->first();
        $documents = [];

        foreach ([
            'id_proof' => 'Identity proof',
            'qualification' => 'Qualification document',
            'gst_certificate' => 'GST certificate',
            'bank_document' => 'Bank account proof',
            'photo' => 'Profile photo',
        ] as $kind => $label) {
            $path = $profile?->{self::DOWNLOAD_KINDS[$kind]} ?? null;
            $located = is_string($path) && $path !== '' ? $this->locate($path) : null;
            $documents[] = [
                'kind' => $kind,
                'label' => $label,
                'present' => $located !== null,
                'file_name' => $located ? basename($located['path']) : (is_string($path) && $path !== '' ? basename($path) : null),
                'mime' => $located['mime'] ?? null,
            ];
        }

        $gallery = $this->galleryPaths($profile);
        foreach ($gallery as $index => $path) {
            $located = is_string($path) ? $this->locate($path) : null;
            $documents[] = [
                'kind' => 'gallery',
                'index' => $index,
                'label' => 'Gallery image '.($index + 1),
                'present' => $located !== null,
                'file_name' => $located ? basename($located['path']) : (is_string($path) ? basename($path) : null),
                'mime' => $located['mime'] ?? null,
            ];
        }

        return $documents;
    }

    public function downloadForOwner(Professional $professional, string $kind, ?int $galleryIndex = null): BinaryFileResponse|Response
    {
        $profile = Profile::query()->where('professional_id', $professional->id)->first();
        if (! $profile) {
            throw new NotFoundHttpException('Document not found.');
        }

        return $this->stream($this->pathFor($profile, $kind, $galleryIndex));
    }

    public function downloadForAdmin(Professional $professional, string $kind, ?int $galleryIndex = null): BinaryFileResponse|Response
    {
        return $this->downloadForOwner($professional, $kind, $galleryIndex);
    }

    public function privatizeProfile(Profile $profile): void
    {
        $updates = [];

        foreach (self::SENSITIVE_FIELDS as $field) {
            $path = $profile->{$field} ?? null;
            if (! is_string($path) || $path === '' || str_starts_with($path, 'private/professionals/')) {
                continue;
            }

            $located = $this->locate($path);
            if (! $located) {
                continue;
            }

            $destination = 'private/professionals/'.$profile->professional_id.'/'.$field.'/'.basename($path);
            Storage::disk('local')->put($destination, file_get_contents($located['absolute']));
            $this->deleteLocated($located);
            $updates[$field] = $destination;
        }

        if ($updates !== []) {
            $profile->forceFill($updates)->save();
        }
    }

    public function deleteStored(?string $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        $located = $this->locate($path);
        if ($located) {
            $this->deleteLocated($located);
        }
    }

    public function locate(string $path): ?array
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');

        if (str_starts_with($normalized, 'private/')) {
            if (Storage::disk('local')->exists($normalized)) {
                return $this->located('local', $normalized, Storage::disk('local')->path($normalized));
            }

            return null;
        }

        if (Storage::disk('public')->exists($normalized)) {
            return $this->located('public', $normalized, Storage::disk('public')->path($normalized));
        }

        $publicFile = public_path($normalized);
        if (is_file($publicFile)) {
            return $this->located('public_path', $normalized, $publicFile);
        }

        $storagePublic = public_path('storage/'.$normalized);
        if (is_file($storagePublic)) {
            return $this->located('storage_link', $normalized, $storagePublic);
        }

        return null;
    }

    private function pathFor(Profile $profile, string $kind, ?int $galleryIndex): string
    {
        if ($kind === 'gallery') {
            $gallery = $this->galleryPaths($profile);
            $path = $gallery[$galleryIndex ?? -1] ?? null;
            if (! is_string($path) || $path === '') {
                throw new NotFoundHttpException('Document not found.');
            }

            return $path;
        }

        $field = self::DOWNLOAD_KINDS[$kind] ?? null;
        if (! $field) {
            throw new NotFoundHttpException('Document not found.');
        }

        $path = $profile->{$field} ?? null;
        if (! is_string($path) || $path === '') {
            throw new NotFoundHttpException('Document not found.');
        }

        return $path;
    }

    /**
     * @return list<string>
     */
    private function galleryPaths(?Profile $profile): array
    {
        if (! $profile) {
            return [];
        }

        $raw = $profile->gallery;
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $paths = [];
        foreach (array_values($decoded) as $path) {
            if (is_string($path) && $path !== '' && $this->locate($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private function stream(string $path): BinaryFileResponse|Response
    {
        $located = $this->locate($path);
        if (! $located) {
            throw new NotFoundHttpException('Document not found.');
        }

        return response()->file($located['absolute'], [
            'Content-Type' => $located['mime'],
            'Content-Disposition' => 'inline; filename="'.basename($located['path']).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * @return array{disk: string, path: string, absolute: string, mime: string}
     */
    private function located(string $disk, string $path, string $absolute): array
    {
        $mime = mime_content_type($absolute) ?: 'application/octet-stream';

        return [
            'disk' => $disk,
            'path' => $path,
            'absolute' => $absolute,
            'mime' => $mime,
        ];
    }

    private function deleteLocated(array $located): void
    {
        if ($located['disk'] === 'local' || $located['disk'] === 'public') {
            Storage::disk($located['disk'])->delete($located['path']);

            return;
        }

        if (is_file($located['absolute'])) {
            @unlink($located['absolute']);
        }
    }
}
