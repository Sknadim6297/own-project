<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\ProfessionalRegistrationDraft;
use App\Services\AccountRecovery;

class ProfessionalRegistrationDraftService
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = ['password', 'password_confirmation'];

    public function findByEmail(string $email): ?ProfessionalRegistrationDraft
    {
        $normalized = AccountRecovery::normalizeEmail($email);
        if ($normalized === '') {
            return null;
        }

        return ProfessionalRegistrationDraft::query()
            ->where('email', $normalized)
            ->first();
    }

    public function findForResume(string $email, ?string $phone = null): ?ProfessionalRegistrationDraft
    {
        $draft = $this->findByEmail($email);
        if ($draft) {
            return $draft;
        }

        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $byPhone = $this->findByPhone($phone);

        return $byPhone && AccountRecovery::normalizeEmail($byPhone->email) === AccountRecovery::normalizeEmail($email)
            ? $byPhone
            : null;
    }

    public function findByPhone(string $phone): ?ProfessionalRegistrationDraft
    {
        $national = app(AccountRecovery::class)->nationalNumber($phone);
        if ($national === '') {
            return null;
        }

        return ProfessionalRegistrationDraft::query()
            ->whereNotNull('phone')
            ->where(function ($query) use ($national, $phone) {
                $digits = preg_replace('/\D+/', '', $phone) ?? '';
                $query->where('phone', 'like', '%'.$national)
                    ->orWhere('phone', $digits);
            })
            ->latest('updated_at')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $formData
     */
    public function save(string $email, int $step, array $formData, ?string $phone = null): ProfessionalRegistrationDraft
    {
        $normalized = AccountRecovery::normalizeEmail($email);
        $sanitized = $this->sanitizeFormData($formData);
        $step = max(1, min(4, $step));

        $phoneValue = $phone !== null ? trim($phone) : null;
        if ($phoneValue === '') {
            $phoneValue = null;
        }

        return ProfessionalRegistrationDraft::query()->updateOrCreate(
            ['email' => $normalized],
            [
                'phone' => $phoneValue ?? ($sanitized['phone'] ?? null),
                'registration_step' => $step,
                'form_data' => $sanitized,
            ],
        );
    }

    public function deleteForEmail(string $email): void
    {
        $normalized = AccountRecovery::normalizeEmail($email);
        if ($normalized === '') {
            return;
        }

        ProfessionalRegistrationDraft::query()->where('email', $normalized)->delete();
    }

    public function canStartRegistration(string $email): bool
    {
        $normalized = AccountRecovery::normalizeEmail($email);
        if ($normalized === '') {
            return false;
        }

        $professional = Professional::query()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->first();

        return $professional === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadForClient(?ProfessionalRegistrationDraft $draft): array
    {
        if (! $draft) {
            return [
                'registration_step' => 1,
                'form_data' => [],
            ];
        }

        return [
            'registration_step' => (int) $draft->registration_step,
            'form_data' => $draft->form_data ?? [],
            'email' => $draft->email,
            'phone' => $draft->phone,
        ];
    }

    /**
     * @param  array<string, mixed>  $formData
     * @return array<string, mixed>
     */
    private function sanitizeFormData(array $formData): array
    {
        foreach (self::SENSITIVE_KEYS as $key) {
            unset($formData[$key]);
        }

        return $formData;
    }
}