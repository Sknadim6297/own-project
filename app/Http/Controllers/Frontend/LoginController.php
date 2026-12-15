<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ActiveSession;
use App\Models\OtpVerification;
use App\Services\OtpService;
use App\Services\YuktiRewards\ReferralAttributionService;
use App\Services\Terms\TermsAcceptanceService;
use App\Support\Auth\AuthIntent;
use App\Support\Auth\IntendedUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Jenssegers\Agent\Agent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class LoginController extends Controller
{
    protected $otpService;

    protected ReferralAttributionService $referralAttributions;

    protected TermsAcceptanceService $termsAcceptance;
    
    public function __construct(
        OtpService $otpService,
        ReferralAttributionService $referralAttributions,
        TermsAcceptanceService $termsAcceptance
    ) {
        $this->otpService = $otpService;
        $this->referralAttributions = $referralAttributions;
        $this->termsAcceptance = $termsAcceptance;
    }
    
    // Show login form
    public function showLoginForm()
    {
        if (Auth::guard('user')->check()) {
            $user = Auth::guard('user')->user();

            if ($this->termsAcceptance->shouldEnforceAfterLogin()
                && ! $this->termsAcceptance->hasAcceptedCurrent($user)
            ) {
                return redirect()->route('terms.accept.show');
            }

            // Phase 12 / Excel Row 16: logged-in customers must see a clear message,
            // with Join as a Professional still available.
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

        $requestedRole = AuthIntent::normalize(request()->query('role'))
            ?? AuthIntent::normalize(request()->query('as'));

        if ($requestedRole === AuthIntent::PROFESSIONAL) {
            AuthIntent::remember(AuthIntent::PROFESSIONAL);

            return redirect()->route('professional.login');
        }

        AuthIntent::remember(AuthIntent::CUSTOMER);

        return view('frontend.login.login', [
            'authRole' => AuthIntent::CUSTOMER,
        ]);
    }

    // Handle login request with device check
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
        ]);

        try {
            $email = \App\Services\AccountRecovery::normalizeEmail($request->email);
            $credentials = [
                'email' => $email,
                'password' => $request->input('password'),
            ];
            $remember = $request->filled('remember');

            AuthIntent::remember(AuthIntent::CUSTOMER);

            if (Auth::guard('user')->validate($credentials)) {
                $user = User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->first();

                if (! $user) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Incorrect email or password. Please check your details and try again.',
                    ], 401);
                }

                if (!$user->registration_completed && $user->password) {
                    $user->update([
                        'registration_completed' => true,
                        'password_set_at' => $user->password_set_at ?? now(),
                    ]);
                }

                if (!$user->password) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Please complete your registration by setting a password first.',
                    ], 401);
                }

                $forceLogin = $request->boolean('force_login');
                $activeSessions = ActiveSession::where('user_id', $user->id)->count();
                if ($activeSessions > 0 && ! $forceLogin) {
                    return response()->json([
                        'status' => 'confirm_logout',
                        'message' => 'You are currently logged in on another device. Would you like to log out from all other devices?',
                    ]);
                }

                $bookingData = session('booking_data');
                $selectedServiceName = session('selected_service_name');

                // Clear other web sessions + mobile Sanctum tokens before regenerating.
                if ($forceLogin) {
                    $this->invalidateAllCustomerSessionsAndTokens($user);
                }

                Auth::guard('user')->login($user, $remember);
                $request->session()->regenerate();

                if ($bookingData) {
                    session(['booking_data' => $bookingData]);
                }
                if ($selectedServiceName) {
                    session(['selected_service_name' => $selectedServiceName]);
                }

                $this->registerUserSession($user->id, $request);

                // Persist login-page Terms checkbox acceptance when provided.
                if ($request->boolean('terms_accepted') && $this->termsAcceptance->isTrackingAvailable()) {
                    $this->termsAcceptance->accept($user);
                }

                $redirectUrl = $this->resolvePostLoginRedirect($request);

                if ($this->termsAcceptance->shouldEnforceAfterLogin()
                    && ! $this->termsAcceptance->hasAcceptedCurrent($user->fresh())
                ) {
                    // Preserve the intended protected destination for after acceptance.
                    session([IntendedUrl::USER_KEY => $redirectUrl]);
                    $redirectUrl = route('terms.accept.show');
                }

                session()->flash('success', 'Login successful — Welcome back to Yuktione!');

                return response()->json([
                    'status' => 'success',
                    'message' => 'You are successfully logged in!',
                    'redirect_url' => $redirectUrl,
                ]);
            }

            // Credentials match a professional account — guide without logging them into customer.
            $professionalMatch = \App\Models\Professional::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            if (
                $professionalMatch
                && is_string($professionalMatch->password)
                && $professionalMatch->password !== ''
                && Hash::check($credentials['password'], $professionalMatch->password)
            ) {
                return response()->json([
                    'status' => 'role_mismatch',
                    'message' => 'Those details belong to a Professional account. Please use Professional Sign In.',
                    'redirect_url' => AuthIntent::loginUrl(AuthIntent::PROFESSIONAL),
                ], 403);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Incorrect email or password. Please check your details and try again.',
            ], 401);
        } catch (Throwable $exception) {
            Log::error('Customer login failed unexpectedly.', [
                'exception_class' => get_class($exception),
                'exception_message' => $exception->getMessage(),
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
    
    /**
     * Resolve where a customer should land after a successful login.
     * Prefer a guard-safe intended destination, then booking resume, else home (`/`).
     * Query/body `redirect` values are ignored (open-redirect risk).
     */
    private function resolvePostLoginRedirect(Request $request): string
    {
        $intended = IntendedUrl::pull('user');
        if ($intended !== null) {
            return $intended;
        }

        if (session()->has('booking_data')) {
            return route('user.booking');
        }

        return IntendedUrl::defaultFor('user');
    }

    /**
     * Register the user's current session
     */
    private function registerUserSession($userId, Request $request)
    {
        // Get current session ID
        $sessionId = Session::getId();
        
        // Get device information
        $agent = new Agent();
        $browser = $agent->browser();
        $platform = $agent->platform();
        $deviceInfo = "$browser on $platform";
        
        // Create a new session record (don't use updateOrCreate here)
        $session = ActiveSession::create([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'device_info' => $deviceInfo,
            'ip_address' => $request->ip(),
            'last_active_at' => now(),
        ]);
        return $session;
    }

    /**
     * Clear website ActiveSession rows, Laravel session store rows, and Sanctum tokens.
     * Mirrors mobile AuthController force-login so web and app share one device policy.
     */
    private function invalidateAllCustomerSessionsAndTokens(User $user): void
    {
        DB::beginTransaction();
        try {
            $sessions = ActiveSession::query()->where('user_id', $user->id)->get();
            foreach ($sessions as $session) {
                $sessionId = (string) $session->session_id;
                if ($sessionId !== '' && ! str_starts_with($sessionId, 'sanctum:')) {
                    DB::table('sessions')->where('id', $sessionId)->delete();
                }
                $session->delete();
            }

            $user->tokens()->delete();
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }
    
    /**
     * Force login endpoint - handles the confirmation from SweetAlert
     */
    public function forceLogin(Request $request)
    {
        $request->merge(['force_login' => true]);
        return $this->login($request);
    }

    public function showRegisterForm()
    {
        if (Auth::guard('user')->check()) {
            return view('frontend.login.already-logged-in', [
                'context' => 'register',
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

        $requestedRole = AuthIntent::normalize(request()->query('as'))
            ?? AuthIntent::normalize(request()->query('role'));

        if ($requestedRole === AuthIntent::PROFESSIONAL) {
            AuthIntent::remember(AuthIntent::PROFESSIONAL);

            return redirect()->route('professional.register');
        }

        $startAsCustomer = $requestedRole === AuthIntent::CUSTOMER;
        if ($startAsCustomer) {
            AuthIntent::remember(AuthIntent::CUSTOMER);
        }

        return view('frontend.login.register', [
            'startAsCustomer' => $startAsCustomer,
            'authRole' => $startAsCustomer ? AuthIntent::CUSTOMER : null,
        ]);
    }

    /**
     * Save customer lead immediately when they click "Continue"
     * This captures all potential customers even if they don't complete registration
     */
    public function saveCustomerLead(Request $request)
    {
        $request->validate([
            'first_name' => 'required|string|max:255',  
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
        ]);

        try {
            $email = \App\Services\AccountRecovery::normalizeEmail($request->email);

            // Check if email already exists with completed registration (case-insensitive)
            $existingUser = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            if ($existingUser && $existingUser->registration_completed) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This email address is already registered.'
                ], 422);
            }
            
            // If user exists but registration is incomplete, update the existing record
            if ($existingUser && !$existingUser->registration_completed) {
                $existingUser->update([
                    'name' => $request->first_name . ' ' . $request->last_name,
                    'phone' => $request->phone,
                    'registration_status' => 'started',
                    'updated_at' => now(),
                ]);
                
                $user = $existingUser;
            } else {
                // Create new user record with "started" status
                $user = User::create([
                    'name' => $request->first_name . ' ' . $request->last_name,
                    'email' => $email,
                    'phone' => $request->phone,
                    'password' => null, // No password yet
                    'email_verified' => false,
                    'registration_completed' => false,
                    'registration_status' => 'started',
                ]);
            }

            // Log this lead capture for admin tracking
            Log::info('Customer lead captured', [
                'user_id' => $user->id,
                'email' => $user->email,
                'name' => $user->name,
                'phone' => $user->phone,
                'status' => 'started'
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Information saved. Proceeding to verification.',
                'user_id' => $user->id
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to save customer lead: ' . $e->getMessage(), [
                'email' => $request->email,
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'phone' => $request->phone
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to save information. Please try again.'
            ], 500);
        }
    }

    /**
     * Send OTP verification code
     */
    public function sendOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = \App\Services\AccountRecovery::normalizeEmail($request->email);

        // Find the user that should have been created in saveCustomerLead
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User record not found. Please try again.'
            ], 422);
        }

        // Check if email already exists with completed registration
        if ($user->registration_completed) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already registered.'
            ], 422);
        }

        try {
            // Update status to pending_otp
            $user->update(['registration_status' => 'pending_otp']);
            
            // Generate and send OTP (normalized email key)
            $otp = $this->otpService->generate($email);

            $payload = [
                'status' => 'success',
                'message' => 'OTP has been sent to your email address.',
            ];
            // Local log mailer records the message and does not deliver it.
            // Return the code only in that case so registration can be tested.
            if (app()->environment('local') && config('mail.default') === 'log') {
                $payload['message'] = 'This local server is not delivering email. Use the code shown in the app.';
                $payload['dev_otp'] = $otp;
            }

            return response()->json($payload);
        } catch (\Exception $e) {
            Log::error('Failed to send OTP: ' . $e->getMessage(), [
                'email' => $request->email
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send verification code. Please try again later.'
            ], 500);
        }
    }

    /**
     * Verify OTP code
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6', // Changed to string|size:6 to handle leading zeros
        ]);

        $email = \App\Services\AccountRecovery::normalizeEmail($request->email);
        $result = $this->otpService->verify($email, $request->otp);

        if ($result['success']) {
            // Update user status to otp_verified
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            if ($user) {
                $user->update([
                    'email_verified' => true,
                    'registration_status' => 'otp_verified'
                ]);
            }
            
            return response()->json([
                'status' => 'success',
                'message' => $result['message']
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => $result['message'],
            'error_type' => $result['error_type'] ?? 'unknown'
        ], 422);
    }
    
    /**
     * Register a new user after OTP verification
     */
    public function register(Request $request)
    {
        // Validation - allow email to exist if registration is incomplete
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name'  => 'required|string|max:255',
            'phone'      => 'required|string|min:10|max:15',
            'email'      => 'required|email',
            'password'   => 'required|min:6|confirmed',
            'otp'        => 'required|string|size:6', // Changed to string|size:6
        ]);
        
        $email = \App\Services\AccountRecovery::normalizeEmail($request->email);

        // Check if email already exists with completed registration
        $existingUser = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();
        if ($existingUser && $existingUser->registration_completed) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already registered.'
            ], 422);
        }

        // Verify OTP code
        $verification = $this->otpService->verify($email, $request->otp);
        if (!$verification['success']) {
            return response()->json([
                'status' => 'error',
                'message' => $verification['message'],
                'error_type' => $verification['error_type'] ?? 'unknown'
            ], 422);
        }

        try {
            // If incomplete user exists, delete it first
            if ($existingUser && !$existingUser->registration_completed) {
                $existingUser->delete();
            }
            
            // Create user
            $user = User::create([
                'name'                   => $request->first_name . ' ' . $request->last_name,
                'email'                  => $email,
                'phone'                  => $request->phone,
                'password'               => $request->password, // Will be hashed by the mutator
                'email_verified'         => true,
                'registration_completed' => true,
                'registration_status'    => 'completed',
                'password_set_at'        => now(),
                'email_verified_at'      => now(),
            ]);

            // Bind first-touch referral capture after completed signup (no points granted).
            $this->referralAttributions->bindCompletedRegistration($user);

            AuthIntent::remember(AuthIntent::CUSTOMER);

            // Return success response with redirect to customer login
            return response()->json([
                'status'  => 'success',
                'message' => 'Your account has been created successfully. Please login.',
                'redirect_url' => AuthIntent::loginUrl(AuthIntent::CUSTOMER),
                'registered_email' => $request->email
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create user: ' . $e->getMessage(), [
                'email' => $request->email
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create your account. Please try again later.'
            ], 500);
        }
    }

    public function logout(Request $request)
    {
        $user = Auth::guard('user')->user();
        
        // Remove this session from active_sessions if the user is logged in
        if ($user) {
            ActiveSession::where('user_id', $user->id)
                ->where('session_id', Session::getId())
                ->delete();
        }
        
        Auth::guard('user')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
    
    /**
     * Create user after email verification but before password setup
     */
    public function createIncompleteUser(Request $request)
    {
        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name'  => 'required|string|max:255',
            'phone'      => 'required|string|min:10|max:15',
            'email'      => 'required|email',
            'otp'        => 'required|string|size:6',
        ]);
        
        $email = \App\Services\AccountRecovery::normalizeEmail($request->email);

        // Check if email already exists with completed registration
        $existingUser = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();
        if ($existingUser && $existingUser->registration_completed) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already registered.'
            ], 422);
        }

        // Verify OTP code
        $verification = $this->otpService->verify($email, $request->otp);
        if (!$verification['success']) {
            return response()->json([
                'status' => 'error',
                'message' => $verification['message'],
                'error_type' => $verification['error_type'] ?? 'unknown'
            ], 422);
        }

        try {
            // If user already exists, update their status instead of creating new one
            if ($existingUser) {
                $existingUser->update([
                    'name'                   => $request->first_name . ' ' . $request->last_name,
                    'phone'                  => $request->phone,
                    'email_verified'         => true,
                    'registration_status'    => 'otp_verified',
                    'registration_completed' => false,
                    'email_verified_at'      => now(),
                ]);
                $user = $existingUser;
            } else {
                // Create new user (should not happen with new flow, but keeping as fallback)
                $user = User::create([
                    'name'                   => $request->first_name . ' ' . $request->last_name,
                    'email'                  => $email,
                    'phone'                  => $request->phone,
                    'email_verified'         => true,
                    'registration_status'    => 'otp_verified',
                    'registration_completed' => false,
                    'email_verified_at'      => now(),
                ]);
            }

            return response()->json([
                'status'  => 'success',
                'message' => 'Email verified successfully. Please set your password.',
                'user_id' => $user->id
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create incomplete user: ' . $e->getMessage(), [
                'email' => $request->email
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to verify email. Please try again later.'
            ], 500);
        }
    }

    /**
     * Complete registration by setting password
     */
    public function completeRegistration(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'password' => 'required|min:6|confirmed',
        ]);

        try {
            $user = User::findOrFail($request->user_id);

            if ($user->registration_completed) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This account is already registered. Please login.',
                ], 422);
            }
            
            // Update user with password
            $user->update([
                'password'               => $request->password, // Will be hashed by the mutator
                'registration_status'    => 'completed',
                'registration_completed' => true,
                'password_set_at'        => now(),
            ]);

            $user->refresh();

            // Bind first-touch referral capture only after verified completed signup (no points).
            $this->referralAttributions->bindCompletedRegistration($user);

            AuthIntent::remember(AuthIntent::CUSTOMER);

            return response()->json([
                'status'  => 'success',
                'message' => 'Registration completed successfully. Please login.',
                'redirect_url' => AuthIntent::loginUrl(AuthIntent::CUSTOMER),
                'registered_email' => $user->email
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to complete registration: ' . $e->getMessage(), [
                'user_id' => $request->user_id
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to complete registration. Please try again later.'
            ], 500);
        }
    }
}
