<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Mail\OtpVerificationMail;
use App\Services\AccountRecovery;
use App\Models\Professional;
use App\Models\ProfessionalRejection;
use App\Models\Profile;
use App\Models\Service;
use App\Services\Professional\ProfessionalDocumentAccess;
use App\Services\Professional\ProfessionalRegistrationCatalog;
use App\Services\Professional\ProfessionalRegistrationDraftService;
use App\Services\Professional\ProfessionalRegistrationService;
use App\Services\OtpService;
use App\Support\Experts\ExpertConsultationCatalogue;
use App\Support\Auth\AuthIntent;
use App\Support\Auth\IntendedUrl;
use App\Traits\ImageUploadTraits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProfessionalController extends Controller
{
    use ImageUploadTraits;

    public function showLoginForm()
    {
        // Logged-in customers keep access to Join as Professional (Excel Row 16).
        if (Auth::guard('user')->check()) {
            return view('frontend.login.already-logged-in', [
                'context' => 'login',
                'dashboardUrl' => route('user.dashboard'),
                'professionalRegisterUrl' => route('professional.register'),
            ]);
        }

        if (Auth::guard('professional')->check()) {
            $professional = Auth::guard('professional')->user();

            if ($professional->status === 'accepted' && $professional->active) {
                return redirect(IntendedUrl::resolve('professional'));
            }

            if ($professional->status === 'rejected') {
                return redirect()->route('professional.rejected.view');
            }

            return redirect()->route('professional.pending.view');
        }

        AuthIntent::remember(AuthIntent::PROFESSIONAL);
        IntendedUrl::captureFromRequest(request(), 'professional');

        return view('frontend.login.login', [
            'authRole' => AuthIntent::PROFESSIONAL,
        ]);
    }

    public function registerForm()
    {
        // Customer sessions may open professional registration (dual-path Join Us).
        if (Auth::guard('professional')->check()) {
            $professional = Auth::guard('professional')->user();

            if ($professional->status === 'incomplete') {
                Auth::guard('professional')->logout();
            } elseif ($professional->status === 'accepted' && $professional->active) {
                return redirect(IntendedUrl::resolve('professional'));
            } elseif ($professional->status === 'rejected') {
                return redirect()->route('professional.rejected.view');
            } else {
                return redirect()->route('professional.pending.view');
            }
        }

        AuthIntent::remember(AuthIntent::PROFESSIONAL);

        $expertCategories = app(\App\Services\CategoryCatalog::class)->registrationHubs();
        $bookableServices = collect();

        $cities = ProfessionalRegistrationCatalog::cities();
        $cityOther = ProfessionalRegistrationCatalog::CITY_OTHER;

        $registrationResume = null;
        if (Session::get('email_verified')) {
            $verifiedEmail = AccountRecovery::normalizeEmail((string) Session::get('registration_email'));
            if ($verifiedEmail !== '') {
                $drafts = app(ProfessionalRegistrationDraftService::class);
                $draft = $drafts->findForResume($verifiedEmail);
                $registrationResume = array_merge(
                    ['verified_email' => $verifiedEmail],
                    $drafts->payloadForClient($draft),
                );
            }
        }

        return view('professional.login.register', compact(
            'expertCategories',
            'bookableServices',
            'cities',
            'cityOther',
            'registrationResume',
        ));
    }

    public function resetEmailVerification()
    {
        Session::forget(['email_verified', 'registration_otp', 'otp_expiry', 'registration_email']);

        return response()->json([
            'status' => 'success',
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|min:6',
        ], [
            'email.required' => 'Email address is required.',
            'email.email' => 'Please enter a valid email address.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 6 characters.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $email = \App\Services\AccountRecovery::normalizeEmail($request->email);
            $password = (string) $request->input('password');
            $credentials = [
                'email' => $email,
                'password' => $password,
            ];
            $remember = $request->filled('remember');

            AuthIntent::remember(AuthIntent::PROFESSIONAL);

            $professional = Professional::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($professional && Hash::check($password, $professional->password)) {
                Auth::guard('professional')->login($professional, $remember);
                $request->session()->regenerate();

                if (! $professional->active) {
                    Auth::guard('professional')->logout();
                    return response()->json([
                        'status'  => 'deactivated',
                        'message' => 'Your account has been deactivated. Please contact support for assistance.',
                    ], 403);
                }

                if ($professional->status === 'incomplete') {
                    return response()->json([
                        'status' => 'incomplete',
                        'redirect_url' => route('professional.register'),
                        'message' => 'Please complete your professional registration to continue.',
                    ]);
                }

                if ($professional->status === 'accepted') {
                    session()->flash('success', 'Login successful — Welcome back to Yuktione!');

                    return response()->json([
                        'status'  => 'success',
                        'redirect_url' => IntendedUrl::resolve('professional'),
                        'message' => 'You are successfully logged in!',
                    ]);
                }

                if ($professional->status === 'rejected') {
                    return response()->json([
                        'status'  => 'rejected',
                        'redirect_url' => route('professional.rejected.view'),
                        'message' => 'Your profile has been rejected. Please review and resubmit your details.',
                    ]);
                }

                return response()->json([
                    'redirect_url' => route('professional.pending.view'),
                ]);
            }

            // Credentials match a customer account — guide without granting professional access.
            $customerMatch = \App\Models\User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            if (
                $customerMatch
                && is_string($customerMatch->password)
                && $customerMatch->password !== ''
                && Hash::check($password, $customerMatch->password)
            ) {
                return response()->json([
                    'status' => 'role_mismatch',
                    'message' => 'Those details belong to a Customer account. Please use Customer Sign In.',
                    'redirect_url' => AuthIntent::loginUrl(AuthIntent::CUSTOMER),
                ], 403);
            }

            return response()->json([
                'status'  => 'error',
                'message' => 'Incorrect email or password. Please check your details and try again.',
            ], 401);
        } catch (Throwable $exception) {
            Log::error('Professional login failed unexpectedly.', [
                'exception_class' => get_class($exception),
                'exception_code' => $exception->getCode(),
                'exception_file' => $exception->getFile(),
                'exception_line' => $exception->getLine(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => "We couldn't complete your request right now. Please try again later.",
            ], 500);
        }
    }

public function register(Request $request, ProfessionalRegistrationService $registration)
    {
        // Check if email was verified through OTP
        if (!Session::get('email_verified')) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Please verify your email address before proceeding.',
            ], 403);
        }
        
        // Verify that the email being registered matches the verified email from session
        $verifiedEmail = \App\Services\AccountRecovery::normalizeEmail(Session::get('registration_email'));
        $requestEmail = \App\Services\AccountRecovery::normalizeEmail($request->email);
        if ($verifiedEmail === '' || $verifiedEmail !== $requestEmail) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Email address does not match the verified email.',
            ], 403);
        }
        
        // Check if email already exists in database (this should not happen if OTP verification worked correctly)
        if (app(\App\Services\AccountRecovery::class)->professionalEmailTaken($verifiedEmail)) {
            // Clear the session since this email is already registered
            Session::forget(['registration_otp', 'otp_expiry', 'email_verified', 'registration_email']);
            
            return response()->json([
                'status'  => 'error',
                'message' => 'This email address is already registered. Please login instead.',
            ], 422);
        }

        try {
            $professional = $registration->registerFromRequest($request, $verifiedEmail);
            Session::forget(['registration_otp', 'otp_expiry', 'email_verified', 'registration_email']);

            Auth::guard('professional')->login($professional);

            return response()->json([
                'status'  => 'success',
                'message' => 'Registration successful! Your application is now under admin review. You will be notified once approved.',
                'redirect_url' => route('professional.pending.view'),
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => collect($e->errors())->flatten()->first() ?: 'Please fix the validation errors.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Professional registration error: ' . $e->getMessage(), [
                'email' => $request->email,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Registration failed due to a technical issue. Please try again or contact support if the problem persists.',
            ], 500);
        }
    }

public function rejectedPage()
    {
        $RejectedUser = ProfessionalRejection::with('professional', 'profile')
            ->where('professional_id', Auth::guard('professional')->id())
            ->latest('created_at')
            ->first();
        $reason = $RejectedUser ? $RejectedUser->reason : null;
        $expertCategories = app(\App\Services\CategoryCatalog::class)->registrationHubs();
        $experiences = ProfessionalRegistrationCatalog::EXPERIENCE_OPTIONS;
        $cities = ProfessionalRegistrationCatalog::cities();
        $cityOther = ProfessionalRegistrationCatalog::CITY_OTHER;

        return view('professional.login.rejected', compact(
            'RejectedUser',
            'reason',
            'expertCategories',
            'experiences',
            'cities',
            'cityOther',
        ));
    }
    public function pendingPage()
    {
        $professional = Professional::with('profile')->where('id', Auth::guard('professional')->id())->first();
        return view('professional.login.pending', compact('professional'));
    }
    public function logout(Request $request)
    {
        Auth::guard('professional')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
    public function reSubmit(Request $request, ProfessionalRegistrationService $registration)
    {
        $professional = Professional::findOrFail(Auth::guard('professional')->id());

        try {
            $registration->resubmitFromRequest($request, $professional);

            return response()->json([
                'status' => 'success',
                'message' => 'Profile updated successfully. It is now under admin review.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => collect($e->errors())->flatten()->first() ?: 'Please fix the validation errors.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    public function downloadDocument(Request $request, string $kind, ProfessionalDocumentAccess $documents, ?int $index = null)
    {
        $professional = Professional::findOrFail(Auth::guard('professional')->id());

        return $documents->downloadForOwner($professional, $kind, $index);
    }

    /**
     * Generate a 6-digit OTP
     */
    private function generateOTP()
    {
        return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Send OTP for verification
     */
    public function sendOTP(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);
        
        $email = \App\Services\AccountRecovery::normalizeEmail($request->email);

        // Case-insensitive uniqueness within professionals only (cross-role sharing allowed)
        if (! app(ProfessionalRegistrationDraftService::class)->canStartRegistration($email)) {
            return response()->json([
                'status' => 'error',
                'code' => 'email_unavailable',
            ], 422);
        }

        $otp = $this->generateOTP();
        Session::put('registration_otp', $otp);
        Session::put('registration_email', $email);
        Session::put('otp_expiry', now()->addMinutes(10));
        
        try {
            Mail::to($email)->send(new OtpVerificationMail($otp));
            return response()->json([
                'status' => 'success',
                'message' => 'Verification code sent to your email address.'
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send OTP email: ' . $e->getMessage(), [
                'email' => $request->email,
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send verification code. Please try again.'
            ], 500);
        }
    }

    /**
     * Verify OTP entered by user
     */
    public function verifyOTP(Request $request, ProfessionalRegistrationDraftService $drafts)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
            'phone' => 'nullable|string|max:20',
        ]);

        $storedOTP = Session::get('registration_otp');
        $otpExpiry = Session::get('otp_expiry');
        $email = AccountRecovery::normalizeEmail((string) Session::get('registration_email'));
        
        if (!$storedOTP || !$otpExpiry) {
            return response()->json([
                'status' => 'error',
                'message' => 'OTP has expired or was never generated. Please request a new code.'
            ], 400);
        }

        if (now()->isAfter($otpExpiry)) {
            Session::forget(['registration_otp', 'otp_expiry']);
            
            return response()->json([
                'status' => 'error',
                'message' => 'OTP has expired. Please request a new code.'
            ], 400);
        }

        if ($request->otp === $storedOTP) {
            Session::put('email_verified', true);

            $draft = $email !== '' ? $drafts->findForResume($email, $request->input('phone')) : null;
            
            return response()->json([
                'status' => 'success',
                'message' => 'Email verified successfully!',
                ...$drafts->payloadForClient($draft),
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid verification code. Please try again.'
        ], 400);
    }

    public function saveRegistrationDraft(Request $request, OtpService $otpService, ProfessionalRegistrationDraftService $drafts)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'registration_step' => 'required|integer|min:1|max:3',
            'phone' => 'nullable|string|max:20',
            'form_data' => 'nullable|array',
        ]);

        $email = AccountRecovery::normalizeEmail($validated['email']);
        if (! Session::get('email_verified') || Session::get('registration_email') !== $email) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please verify your email address before saving progress.',
            ], 403);
        }

        if (! $drafts->canStartRegistration($email)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already registered. Please login instead.',
            ], 422);
        }

        $draft = $drafts->save(
            $email,
            (int) $validated['registration_step'],
            $validated['form_data'] ?? [],
            $validated['phone'] ?? null,
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Registration progress saved.',
            ...$drafts->payloadForClient($draft),
        ]);
    }
}
