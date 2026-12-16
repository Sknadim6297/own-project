<?php

namespace App\Services;

use App\Mail\OtpVerificationMail;
use App\Models\OtpVerification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class OtpService
{
    public function issueChallenge(string $email): OtpVerification
    {
        try {
            $now = now();
            OtpVerification::where('email', $email)->update(['expires_at' => $now->copy()->subMinute()]);

            return OtpVerification::create([
                'email' => $email,
                'otp' => str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                'expires_at' => $now->addMinutes(10),
                'verified_at' => null,
            ]);
        } catch (Throwable $error) {
            Log::error('Unable to issue OTP.', ['exception_type' => $error::class]);

            // A database exception can contain the raw code in its SQL bindings.
            throw new RuntimeException('Unable to issue a verification code.');
        }
    }

    public function deliverChallenge(OtpVerification $challenge): void
    {
        Mail::to($challenge->email)->send(new OtpVerificationMail($challenge->otp));
    }

    public function canDeliverVerificationEmail(?string $mailer = null, array $parents = []): bool
    {
        $mailer ??= config('mail.default');
        $config = config('mail.mailers.'.$mailer);
        if (in_array($mailer, $parents, true) || ! isset($config['transport']) || in_array($config['transport'], ['log', 'array'], true)) {
            return false;
        }

        foreach ($config['mailers'] ?? [] as $fallback) {
            if (! $this->canDeliverVerificationEmail($fallback, [...$parents, $mailer])) {
                return false;
            }
        }

        return true;
    }

    // The existing API callers retain their OTP delivery and response contract.
    public function generate(string $email): string
    {
        $challenge = $this->issueChallenge($email);
        try {
            $this->deliverChallenge($challenge);
        } catch (Throwable $error) {
            Log::error('Unable to deliver OTP email.', ['exception_type' => $error::class]);
        }

        return $challenge->otp;
    }

    public function verify(string $email, string $otp): array
    {
        try {
            $record = OtpVerification::where('email', $email)->latest('id')->first();
            if ($record === null) {
                return $this->failure('no_record', 'No OTP was generated for this email. Please request a new code.');
            }
            if (! hash_equals($record->otp, $otp)) {
                return $this->failure('invalid', 'Invalid OTP. Please check and try again.');
            }
            if ($record->isExpired()) {
                return $this->failure('expired', 'OTP has expired. Please request a new code.');
            }

            if ($record->verified_at !== null) {
                if ($record->verified_at->diffInMinutes(now()) < 1) {
                    return ['success' => true, 'message' => 'OTP verified successfully.', 'recently_verified' => true];
                }

                return $this->failure('already_verified', 'This OTP has already been used. Please request a new code if needed.');
            }

            $record->update(['verified_at' => now()]);

            return ['success' => true, 'message' => 'OTP verified successfully.'];
        } catch (Throwable $error) {
            Log::error('Unable to verify OTP.', ['exception_type' => $error::class]);

            return $this->failure('system_error', 'An error occurred while verifying the OTP. Please try again.');
        }
    }

    public function isVerified(string $email): bool
    {
        try {
            return OtpVerification::where('email', $email)->latest('id')->first()?->verified_at !== null;
        } catch (Throwable $error) {
            Log::error('Unable to check OTP verification status.', ['exception_type' => $error::class]);

            return false;
        }
    }

    public function getOtpDiagnostics(string $email): ?array
    {
        $record = OtpVerification::where('email', $email)->latest('id')->first();
        if ($record === null) {
            return null;
        }

        return [
            'email' => $record->email,
            'created_at' => $record->created_at->format('Y-m-d H:i:s'),
            'expires_at' => $record->expires_at->format('Y-m-d H:i:s'),
            'is_expired' => $record->expires_at <= now(),
            'is_verified' => $record->verified_at !== null,
            'verified_at' => $record->verified_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function failure(string $type, string $message): array
    {
        return ['success' => false, 'message' => $message, 'error_type' => $type];
    }
}
