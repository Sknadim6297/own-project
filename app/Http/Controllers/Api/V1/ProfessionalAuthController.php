<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\AccountRecovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class ProfessionalAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
            'force_login' => 'sometimes|boolean',
            'device_name' => 'sometimes|string|max:120',
        ]);

        try {
            $email = AccountRecovery::normalizeEmail($validated['email']);
            $credentials = [
                'email' => $email,
                'password' => $validated['password'],
            ];

            /** @var Professional|null $professional */
            $professional = Professional::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            $credentials['email'] = $professional?->email ?? $email;

            if (! $professional || ! Auth::guard('professional')->validate($credentials)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Incorrect email or password. Please check your details and try again.',
                ], 401);
            }

            if (! $professional->active) {
                return response()->json([
                    'status' => 'deactivated',
                    'message' => 'Your account has been deactivated. Please contact support for assistance.',
                ], 403);
            }

            $forceLogin = (bool) ($validated['force_login'] ?? false);
            if ($this->hasLiveTokens($professional) && ! $forceLogin) {
                return response()->json([
                    'status' => 'confirm_logout',
                    'message' => 'You are currently logged in on another device. Would you like to log out from all other devices?',
                ], 409);
            }

            if ($forceLogin) {
                $professional->tokens()->delete();
            }

            $deviceName = $validated['device_name'] ?? 'YuktiOne Professional';
            $newToken = $professional->createToken($deviceName, ['professional']);
            $plainTextToken = $newToken->plainTextToken;

            $applicationStatus = $professional->status;
            $payload = [
                'status' => 'success',
                'message' => 'You are successfully logged in!',
                'token' => $plainTextToken,
                'token_type' => 'Bearer',
                'application_status' => $applicationStatus,
                'professional' => $this->professionalPayload($professional->fresh('profile')),
            ];

            if ($professional->status === 'rejected') {
                $payload['status'] = 'rejected';
                $payload['message'] = 'Your profile has been rejected. Please review and resubmit your details.';
            } elseif ($professional->status === 'pending') {
                $payload['message'] = 'Login successful. Your application is under admin review.';
            }

            return response()->json($payload);
        } catch (Throwable $exception) {
            Log::error('Mobile professional login failed.', [
                'exception_class' => get_class($exception),
                'exception_message' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => "We couldn't complete your request right now. Please try again later.",
            ], 500);
        }
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Professional $professional */
        $professional = $request->user();
        $professional->loadMissing('profile');

        return response()->json([
            'status' => 'success',
            'professional' => $this->professionalPayload($professional),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $professional = $request->user();

        if ($professional instanceof Professional) {
            $accessToken = $professional->currentAccessToken();

            if ($accessToken instanceof PersonalAccessToken) {
                $accessToken->delete();
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out.',
        ]);
    }

    public function forgotPassword(Request $request, AccountRecovery $recovery): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Please enter your registered email address.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $email = AccountRecovery::normalizeEmail($request->input('email'));

        try {
            $professional = $recovery->registeredProfessionalByEmail($email);

            if ($professional && ! $recovery->sendProfessionalReset($professional)) {
                return response()->json([
                    'status' => 'error',
                    'message' => AccountRecovery::SEND_FAILED,
                ], 500);
            }
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => AccountRecovery::SEND_FAILED,
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => AccountRecovery::PROFESSIONAL_SENT_MESSAGE,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function professionalPayload(Professional $professional): array
    {
        $profile = $professional->profile;

        return [
            'id' => $professional->id,
            'name' => $professional->name,
            'email' => $professional->email,
            'phone' => $professional->phone,
            'status' => $professional->status,
            'active' => (bool) $professional->active,
            'profile' => $profile ? [
                'id' => $profile->id,
                'specialization' => $profile->specialization,
                'experience' => $profile->experience,
                'address' => $profile->address,
                'education' => $profile->education,
                'education2' => $profile->education2,
                'photo' => $profile->photo,
            ] : null,
        ];
    }

    private function hasLiveTokens(Professional $professional): bool
    {
        $expiration = (int) config('sanctum.expiration', 0);
        $hasLiveToken = false;

        foreach ($professional->tokens()->get() as $token) {
            $isExpired = ($token->expires_at && $token->expires_at->isPast())
                || ($expiration && ! $token->created_at->gt(now()->subMinutes($expiration)));

            if ($isExpired) {
                $token->delete();
                continue;
            }

            $hasLiveToken = true;
        }

        return $hasLiveToken;
    }
}