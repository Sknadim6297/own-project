<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExpertCategory;
use App\Models\Service;
use App\Services\AccountRecovery;
use App\Services\OtpService;
use App\Services\Professional\ProfessionalRegistrationCatalog;
use App\Services\Professional\ProfessionalRegistrationService;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProfessionalRegistrationController extends Controller
{
    public function options(): JsonResponse
    {
        $categories = ExpertCategory::query()
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug']);

        return response()->json([
            'status' => 'success',
            'expert_categories' => $categories,
            'experience_options' => ProfessionalRegistrationCatalog::EXPERIENCE_OPTIONS,
            'cities' => ProfessionalRegistrationCatalog::CITIES,
            'gst_states' => ProfessionalRegistrationCatalog::gstStateOptions(),
            'file_rules' => [
                'documents' => [
                    'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'txt', 'bmp', 'gif', 'tiff', 'webp'],
                    'max_kb' => 10240,
                ],
                'images' => [
                    'mimes' => ['jpg', 'jpeg', 'png', 'bmp', 'gif', 'tiff', 'webp'],
                    'max_kb' => 5120,
                ],
            ],
        ]);
    }

    public function consultationOfferings(Request $request, ExpertConsultationCatalogue $catalogue): JsonResponse
    {
        $categoryId = (int) $request->query('category_id', 0);
        if ($categoryId <= 0) {
            return response()->json([
                'status' => 'success',
                'services' => [],
            ]);
        }

        $category = ExpertCategory::query()->active()->find($categoryId);
        if (! $category) {
            return response()->json([
                'status' => 'error',
                'message' => 'Select a valid expert category.',
                'services' => [],
            ], 404);
        }

        $services = Service::query()
            ->bookableActive()
            ->where('expert_category_id', $category->id)
            ->ordered()
            ->get(['id', 'name', 'slug'])
            ->filter(fn (Service $service) => $catalogue->classifyService($service)['role'] === 'consultation_offering')
            ->values()
            ->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'slug' => $service->slug,
            ]);

        return response()->json([
            'status' => 'success',
            'services' => $services,
        ]);
    }

    public function sendOtp(Request $request, OtpService $otpService, AccountRecovery $recovery): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = AccountRecovery::normalizeEmail($request->input('email'));

        if ($recovery->professionalEmailTaken($email)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already registered. Please login instead.',
            ], 422);
        }

        try {
            $otpService->generate($email);

            return response()->json([
                'status' => 'success',
                'message' => 'Verification code sent to your email address.',
            ]);
        } catch (Throwable $exception) {
            Log::error('Professional registration OTP send failed.', [
                'email' => $email,
                'exception' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send verification code. Please try again.',
            ], 500);
        }
    }

    public function verifyOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
        ]);

        $email = AccountRecovery::normalizeEmail($request->input('email'));
        $result = $otpService->verify($email, $request->input('otp'));

        if (! $result['success']) {
            return response()->json([
                'status' => 'error',
                'message' => $result['message'],
                'error_type' => $result['error_type'] ?? null,
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['message'],
        ]);
    }

    public function register(Request $request, OtpService $otpService, ProfessionalRegistrationService $registration): JsonResponse
    {
        $email = AccountRecovery::normalizeEmail((string) $request->input('email'));

        if (! $otpService->isVerified($email)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please verify your email address before proceeding.',
            ], 403);
        }

        try {
            $professional = $registration->registerFromRequest($request, $email);
            $deviceName = $request->input('device_name', 'YuktiOne Professional');
            $token = $professional->createToken($deviceName, ['professional']);

            return response()->json([
                'status' => 'success',
                'message' => 'Registration successful! Your application is now under admin review.',
                'application_status' => 'pending',
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'professional' => [
                    'id' => $professional->id,
                    'email' => $professional->email,
                    'status' => $professional->status,
                ],
            ], 201);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Professional API registration failed.', [
                'email' => $email,
                'exception' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Registration failed due to a technical issue. Please try again or contact support if the problem persists.',
            ], 500);
        }
    }
}
