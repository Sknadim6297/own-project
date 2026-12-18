<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Mail\OtpVerificationMail;
use App\Models\Professional;
use App\Models\ProfessionalRejection;
use App\Models\Profile;
use App\Models\Service;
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

            if ($professional->status === 'accepted' && $professional->active) {
                return redirect(IntendedUrl::resolve('professional'));
            }

            if ($professional->status === 'rejected') {
                return redirect()->route('professional.rejected.view');
            }

            return redirect()->route('professional.pending.view');
        }

        AuthIntent::remember(AuthIntent::PROFESSIONAL);

        $expertCategories = \App\Models\ExpertCategory::query()
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug']);
        $catalogue = app(ExpertConsultationCatalogue::class);
        $bookableServices = Service::query()
            ->bookableActive()
            ->whereNotNull('expert_category_id')
            ->ordered()
            ->get(['id', 'name', 'slug', 'expert_category_id'])
            ->filter(fn (Service $service) => $catalogue->classifyService($service)['role'] === 'consultation_offering')
            ->values();

        return view('professional.login.register', compact('expertCategories', 'bookableServices'));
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

public function register(Request $request)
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
        
        $validationRules = [
            'first_name'            => 'required|string|max:255',
            'last_name'             => 'required|string|max:255',
            'email'                 => 'required|email', // Removed unique check since we already verified it above
            'password'              => 'required|min:6|confirmed',
            'phone'                 => 'required|string|max:20',
            'expert_category_id'    => 'required|integer|exists:expert_categories,id',
            'consultation_service_id' => 'required|integer|exists:services,id',
            'display_title'         => 'nullable|string|max:255',
            'experience'            => 'required|string|in:0-2,2-4,4-6,6-8,8-10,10+',
            'address'               => 'required|string|max:500',
            'education'             => 'required|string|max:255',
            'education2'            => 'nullable|string|max:255',
            'comments'              => 'nullable|string',
            'id_proof_document'     => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
            'qualification_document' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
            'profile_photo'         => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
            'gallery.*'             => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
        ];
        $customMessages = [
            'id_proof_document.required' => 'ID proof document (Aadhaar Card or PAN Card) is required.',
            'id_proof_document.max' => 'ID proof document file size should not exceed 10MB.',
            'profile_photo.mimes' => 'Profile photo must be an image file (JPG, PNG, GIF, WebP).',
            'qualification_document.required' => 'Qualification document is required.',
            'qualification_document.max' => 'Qualification document file size should not exceed 10MB.',
        ];
        if ($request->filled('gst_number')) {
            $validationRules['gst_number'] = 'required|string|max:15';
            $validationRules['gst_address'] = 'required|string|max:1000';
            $validationRules['state_code'] = 'required|string|max:10';
            $validationRules['state_name'] = 'required|string|max:100';
            $validationRules['gst_certificate'] = 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240';
        } else {
            $validationRules['gst_number'] = 'nullable|string|max:15';
            $validationRules['gst_address'] = 'nullable|string|max:1000';
            $validationRules['state_code'] = 'nullable|string|max:10';
            $validationRules['state_name'] = 'nullable|string|max:100';
            $validationRules['gst_certificate'] = 'nullable|file|mimes:pdf,jpg,jpeg,png';
        }

        $request->validate($validationRules, $customMessages);

        $consultationService = Service::query()
            ->bookableActive()
            ->whereKey((int) $request->consultation_service_id)
            ->where('expert_category_id', (int) $request->expert_category_id)
            ->first();
        if (! $consultationService
            || app(ExpertConsultationCatalogue::class)->classifyService($consultationService)['role'] !== 'consultation_offering') {
            return response()->json([
                'status' => 'error',
                'message' => 'Selected professional type is not valid for the chosen category.',
                'errors' => [
                    'consultation_service_id' => ['Select a consultation type that belongs to the selected category.'],
                ],
            ], 422);
        }

        $displayTitle = trim((string) $request->input('display_title', ''));
        if ($displayTitle === '') {
            $displayTitle = $consultationService->name;
        }

        try {
            $professional = Professional::create([
                'name'     => $request->first_name . ' ' . $request->last_name,
                'email'    => $verifiedEmail,
                'phone'    => $request->phone,
                'password' => Hash::make($request->password),
                'status'   => 'pending',
            ]);

        $qualificationPath = $this->uploadImage($request, 'qualification_document', 'uploads/professionals/documents');
        $idProofPath = $request->hasFile('id_proof_document') 
            ? $this->uploadImage($request, 'id_proof_document', 'uploads/professionals/identity')
            : null;            // Profile photo is optional
            $photoPath = $request->hasFile('profile_photo') 
                ? $this->uploadImage($request, 'profile_photo', 'uploads/professionals/photo')
                : null;
            $galleryPath = $request->hasFile('gallery') 
                ? $this->uploadMultipleImage($request, 'gallery', 'uploads/professionals/gallery')
                : null;
            $gstCertificatePath = $request->hasFile('gst_certificate') 
                ? $this->uploadImage($request, 'gst_certificate', 'uploads/professionals/documents')
                : null;

            Profile::create([
                'professional_id'       => $professional->id,
                'name'                  => $request->first_name . ' ' . $request->last_name,
                'phone'                 => $request->phone,
                'email'                 => $verifiedEmail,
                'specialization'        => $displayTitle,
                'expert_category_id'    => $consultationService->expert_category_id,
                'consultation_service_id' => $consultationService->id,
                'experience'            => $request->experience,
                // Pricing is set later via professional rates/profile — not collected during onboarding.
                'starting_price'        => null,
                'address'               => $request->address,
                'education'             => $request->education,
                'education2'            => $request->education2,
                'comments'              => $request->comments,
                'gst_number'            => $request->gst_number ?? null,
                'gst_address'           => $request->gst_address ?? null,
                'state_code'            => $request->state_code ?? null,
                'state_name'            => $request->state_name ?? null,
                'gst_certificate'       => $gstCertificatePath,
                'qualification_document' => $qualificationPath,
                'id_proof_document'     => $idProofPath,
                'photo'                 => $photoPath,
                'gallery'               => $galleryPath ? json_encode($galleryPath) : null,
            ]);
            Session::forget(['registration_otp', 'otp_expiry', 'email_verified', 'registration_email']);

            Auth::guard('professional')->login($professional);

            return response()->json([
                'status'  => 'success',
                'message' => 'Registration successful! Your application is now under admin review. You will be notified once approved.',
                'redirect_url' => route('professional.pending.view'),
            ]);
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
        $services = Service::where('status', 'active')->get();
        $experiences = ['0-2', '2-4', '4-6', '6-8', '8-10', '10+'];
        $cities = ['Mumbai', 'Kolkata', 'Delhi', 'Bangalore', 'Chennai', 'Hyderabad', 'Pune', 'Ahmedabad', 'Surat', 'Jaipur'];
        
        return view('professional.login.rejected', compact('RejectedUser', 'reason', 'services', 'experiences', 'cities'));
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
    public function reSubmit(Request $request)
    {
        $validationRules = [
            'name'                   => 'nullable|string|max:255',
            'phone'                  => 'nullable|string|min:6|max:15|regex:/^\d+$/',
            'specialization'         => 'nullable|string|max:255',
            'experience'             => 'nullable|string|max:255',
            'address'                => 'nullable|string|max:500',
            'education'              => 'nullable|string|max:255',
            'education2'             => 'nullable|string|max:255',
            'qualification_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
            'id_proof_document'      => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240',
            'profile_photo'          => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
            'gallery.*'              => 'nullable|file|mimes:jpg,jpeg,png,bmp,gif,tiff,webp|max:5120',
        ];

        $customMessages = [
            'phone.min' => 'Phone number must be at least 6 digits.',
            'phone.max' => 'Phone number cannot exceed 15 digits.',
            'phone.regex' => 'Phone number can only contain digits.',
            'qualification_document.max' => 'Qualification document file size should not exceed 10MB.',
            'id_proof_document.max' => 'ID proof document file size should not exceed 10MB.',
            'profile_photo.max' => 'Profile photo file size should not exceed 5MB.',
            'gallery.*.max' => 'Gallery images should not exceed 5MB each.',
        ];
        if ($request->filled('gst_number')) {
            $validationRules['gst_number'] = 'required|string|min:10|max:15';
            $validationRules['gst_address'] = 'required|string|max:1000';
            $validationRules['state_code'] = 'required|string|max:10';
            $validationRules['state_name'] = 'required|string|max:100';
            $validationRules['gst_certificate'] = 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240';
            
            $customMessages['gst_number.required'] = 'GST number is required when providing GST details.';
            $customMessages['gst_number.min'] = 'GST number must be at least 10 characters.';
            $customMessages['gst_number.max'] = 'GST number cannot exceed 15 characters.';
            $customMessages['gst_address.required'] = 'GST address is required when providing GST details.';
            $customMessages['state_code.required'] = 'GST state code is required when providing GST details.';
            $customMessages['state_name.required'] = 'GST state name is required when providing GST details.';
            $customMessages['gst_certificate.max'] = 'GST certificate file size should not exceed 10MB.';
        } else {
            $validationRules['gst_number'] = 'nullable|string|min:10|max:15';
            $validationRules['gst_address'] = 'nullable|string|max:1000';
            $validationRules['state_code'] = 'nullable|string|max:10';
            $validationRules['state_name'] = 'nullable|string|max:100';
            $validationRules['gst_certificate'] = 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,txt,bmp,gif,tiff,webp|max:10240';
            
            $customMessages['gst_number.min'] = 'GST number must be at least 10 characters.';
            $customMessages['gst_number.max'] = 'GST number cannot exceed 15 characters.';
            $customMessages['gst_certificate.max'] = 'GST certificate file size should not exceed 5MB.';
        }

        $validator = Validator::make($request->all(), $validationRules, $customMessages);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please fix the validation errors.',
                'errors' => $validator->errors()
            ], 422);
        }

        $professional = Professional::findOrFail(Auth::guard('professional')->id());
        $profile = Profile::where('professional_id', $professional->id)->first();
        if (!$profile) {
            $profile = new Profile();
            $profile->professional_id = $professional->id;
            $profile->name = $professional->name;
            $profile->email = $professional->email;
            $profile->phone = $professional->phone;
            $profile->save();
        }
        $professionalUpdates = [];
        if ($request->filled('name')) {
            $professionalUpdates['name'] = $request->name;
        }
        if ($request->filled('phone')) {
            $professionalUpdates['phone'] = $request->phone;
        }
        $professionalUpdates['status'] = 'pending';
        
        $professional->update($professionalUpdates);
        $qualificationPath = $request->hasFile('qualification_document')
            ? $this->uploadImage($request, 'qualification_document', 'uploads/professionals/documents')
            : ($profile->qualification_document ?? null);

        $idProofPath = $request->hasFile('id_proof_document')
            ? $this->uploadImage($request, 'id_proof_document', 'uploads/professionals/identity')
            : ($profile->id_proof_document ?? null);

        $photoPath = $request->hasFile('profile_photo')
            ? $this->uploadImage($request, 'profile_photo', 'uploads/professionals/photo')
            : ($profile->photo ?? null);

        $galleryPath = $request->hasFile('gallery')
            ? json_encode($this->uploadMultipleImage($request, 'gallery', 'uploads/professionals/gallery'))
            : ($profile->gallery ?? null);
        $gstCertificatePath = $request->hasFile('gst_certificate')
            ? $this->uploadImage($request, 'gst_certificate', 'uploads/professionals/documents')
            : ($profile->gst_certificate ?? null);
        $profileUpdates = [
            'qualification_document' => $qualificationPath,
            'id_proof_document'      => $idProofPath,
            'photo'                  => $photoPath,
            'gallery'                => $galleryPath,
            'gst_certificate'        => $gstCertificatePath,
        ];
        // starting_price intentionally omitted — resubmit must not clear existing pricing.
        $textFields = ['name', 'specialization', 'experience', 'address', 'education', 'education2', 'gst_number', 'gst_address', 'state_code', 'state_name'];
        
        foreach ($textFields as $field) {
            if ($request->filled($field)) {
                $profileUpdates[$field] = $request->$field;
            }
        }

        $profile->update($profileUpdates);

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully. It is now under admin review.',
        ]);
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
        if (app(\App\Services\AccountRecovery::class)->professionalEmailTaken($email)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This email address is already registered. Please login instead.'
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
    public function verifyOTP(Request $request)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $storedOTP = Session::get('registration_otp');
        $otpExpiry = Session::get('otp_expiry');
        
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
            
            return response()->json([
                'status' => 'success',
                'message' => 'Email verified successfully!'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid verification code. Please try again.'
        ], 400);
    }
}
