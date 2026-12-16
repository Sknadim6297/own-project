<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\AccountRecovery;
use App\Services\OtpService;
use App\Services\YuktiRewards\ReferralAttributionService;
use App\Services\YuktiRewards\ReferralCaptureStore;
use App\Support\Auth\AuthIntent;
use App\Support\ReferAndEarn\InvitationPreview;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Website-only protection for the existing customer signup steps. */
class CustomerSignupController extends Controller
{
    public const ATTEMPT_KEY = 'customer.signup_attempt';

    public function __construct(
        private readonly OtpService $otp,
        private readonly ReferralAttributionService $attributions,
        private readonly ReferralCaptureStore $captures,
    ) {
    }

    public function sendOtp(Request $request): JsonResponse
    {
        $email = $this->email($request);
        if (! $this->otp->canDeliverVerificationEmail()) {
            return response()->json(['status' => 'error', 'message' => 'This server is not configured to deliver verification email.'], 503);
        }

        return $this->respond(function () use ($request, $email) {
            [$userId, $challenge] = DB::transaction(function () use ($email) {
                $user = $this->pendingUser($email);
                $user->update(['registration_status' => 'pending_otp']);

                return [$user->id, $this->otp->issueChallenge($email)];
            }, 3);

            // Do not expose an undelivered code or mark this browser as ready to verify it.
            $this->otp->deliverChallenge($challenge);
            $request->session()->put(self::ATTEMPT_KEY, [
                'user_id' => $userId,
                'email' => $email,
                'challenge_id' => $challenge->id,
            ]);

            return response()->json(['status' => 'success', 'message' => 'OTP has been sent to your email address.']);
        });
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $otp = $request->validate(['otp' => 'required|string|regex:/\A[0-9]{6}\z/'])['otp'];

        return $this->respond(function () use ($request, $email, $otp) {
            $this->verifyAttempt($request, $email, $otp);

            return response()->json(['status' => 'success', 'message' => 'OTP verified successfully.']);
        });
    }

    public function createIncompleteUser(Request $request): JsonResponse
    {
        $profile = $this->profile($request);

        return $this->respond(function () use ($request, $profile) {
            $attempt = $this->attempt($request, $this->email($request));
            DB::transaction(function () use ($attempt, $profile) {
                $user = $this->pendingUser($attempt['email'], $attempt['user_id']);
                $this->verifiedChallenge($attempt);
                $user->update($profile + ['email_verified' => true, 'registration_status' => 'otp_verified', 'email_verified_at' => now()]);
            }, 3);

            $attempt['profile'] = $profile;
            $request->session()->put(self::ATTEMPT_KEY, $attempt);

            return response()->json([
                'status' => 'success',
                'message' => 'Email verified successfully. Please set your password.',
                'user_id' => $attempt['user_id'],
            ]);
        });
    }

    public function completeRegistration(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => 'required|integer', 'password' => 'required|string|min:6|confirmed']);

        return $this->respond(function () use ($request, $data) {
            $attempt = $this->attempt($request);
            if ((int) $data['user_id'] !== $attempt['user_id'] || ! isset($attempt['profile'])) {
                $this->requireVerification();
            }

            return $this->finish($request, $attempt, $attempt['profile'], $data['password']);
        });
    }

    public function register(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $profile = $this->profile($request);
        $data = $request->validate(['otp' => 'required|string|regex:/\A[0-9]{6}\z/', 'password' => 'required|string|min:6|confirmed']);

        return $this->respond(function () use ($request, $email, $profile, $data) {
            $attempt = $this->verifyAttempt($request, $email, $data['otp']);

            return $this->finish($request, $attempt, $profile, $data['password']);
        });
    }

    private function verifyAttempt(Request $request, string $email, string $otp): array
    {
        $attempt = $this->attempt($request, $email);
        $firstVerification = DB::transaction(function () use ($attempt, $otp) {
            $this->pendingUser($attempt['email'], $attempt['user_id']);
            $challenge = $this->challenge($attempt);
            if (! hash_equals($challenge->otp, $otp)) {
                throw ValidationException::withMessages(['otp' => 'Invalid OTP. Please check and try again.']);
            }

            if ($challenge->verified_at !== null) {
                $this->verifiedChallenge($attempt, $challenge);

                return false;
            }

            $challenge->update(['verified_at' => now()]);

            return true;
        }, 3);

        if ($firstVerification) {
            $attempt['verified'] = true;
            $attempt['referral'] = $this->captures->get();
            $request->session()->put(self::ATTEMPT_KEY, $attempt);
        }

        return $attempt;
    }

    private function finish(Request $request, array $attempt, array $profile, #[\SensitiveParameter] string $password): JsonResponse
    {
        $pinCampaign = InvitationPreview::enabled($request);
        $user = DB::transaction(function () use ($attempt, $profile, $password, $pinCampaign) {
            $user = $this->pendingUser($attempt['email'], $attempt['user_id']);
            $challenge = $this->verifiedChallenge($attempt);
            $user->update($profile + [
                'password' => $password,
                'registration_status' => 'completed',
                'registration_completed' => true,
                'password_set_at' => now(),
                'email_verified' => true,
                'email_verified_at' => $challenge->verified_at,
            ]);

            if (is_array($attempt['referral'] ?? null)) {
                $this->attributions->bindVerifiedCapture($user, $attempt['referral'], $pinCampaign);
            }
            $challenge->update(['expires_at' => now()->subSecond()]);

            return $user;
        }, 3);

        $request->session()->forget(self::ATTEMPT_KEY);
        $this->captures->forget();
        $request->session()->regenerate(true);
        AuthIntent::remember(AuthIntent::CUSTOMER);

        return response()->json([
            'status' => 'success',
            'message' => 'Registration completed successfully. Please login.',
            'redirect_url' => AuthIntent::loginUrl(AuthIntent::CUSTOMER),
            'registered_email' => $user->email,
        ]);
    }

    private function attempt(Request $request, ?string $email = null): array
    {
        $attempt = $request->session()->get(self::ATTEMPT_KEY);
        if (! is_array($attempt) || ($email !== null && $attempt['email'] !== $email)) {
            $this->requireVerification();
        }

        return $attempt;
    }

    private function pendingUser(string $email, ?int $id = null): User
    {
        $query = User::query()->whereRaw('LOWER(email) = ?', [$email]);
        if ($id !== null) {
            $query->whereKey($id);
        }
        $user = $query->lockForUpdate()->first();
        if ($user === null) {
            throw ValidationException::withMessages(['email' => 'Save your information before requesting a verification code.']);
        }
        if ($user->registration_completed || filled($user->password)) {
            throw ValidationException::withMessages(['email' => 'This email address is already registered. Please sign in.']);
        }

        return $user;
    }

    private function challenge(array $attempt): OtpVerification
    {
        $challenge = OtpVerification::query()->whereKey($attempt['challenge_id'])
            ->where('email', $attempt['email'])->lockForUpdate()->first();
        if ($challenge === null || $challenge->expires_at->lte(now())) {
            $this->requireVerification();
        }

        return $challenge;
    }

    private function verifiedChallenge(array $attempt, ?OtpVerification $challenge = null): OtpVerification
    {
        $challenge ??= $this->challenge($attempt);
        if (! ($attempt['verified'] ?? false) || $challenge->verified_at === null) {
            $this->requireVerification();
        }

        return $challenge;
    }

    private function requireVerification(): never
    {
        throw ValidationException::withMessages(['otp' => 'Please request a new code and verify your email again.']);
    }

    private function email(Request $request): string
    {
        return AccountRecovery::normalizeEmail($request->validate(['email' => 'required|email|max:255'])['email']);
    }

    private function profile(Request $request): array
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|min:10|max:15',
        ]);

        return ['name' => $data['first_name'].' '.$data['last_name'], 'phone' => $data['phone']];
    }

    private function respond(Closure $action): JsonResponse
    {
        try {
            return $action();
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            Log::error('Website customer signup step failed.', ['exception_type' => $error::class]);

            return response()->json(['status' => 'error', 'message' => 'Unable to continue registration. Please try again.'], 500);
        }
    }
}
