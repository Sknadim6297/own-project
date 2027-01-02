<?php

use App\Http\Controllers\Api\ProfessionalAvailabilityController;
use App\Http\Controllers\Api\V1\AppVersionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerCareController;
use App\Http\Controllers\Api\V1\ExpertBookingController;
use App\Http\Controllers\Api\V1\ExpertController;
use App\Http\Controllers\Api\V1\MyActivityController;
use App\Http\Controllers\Api\V1\MyBmiBmrController;
use App\Http\Controllers\Api\V1\MyBookingsController;
use App\Http\Controllers\Api\V1\MyNotificationsController;
use App\Http\Controllers\Api\V1\MyPsychologyController;
use App\Http\Controllers\Api\V1\MyCareerInterestController;
use App\Http\Controllers\Api\V1\MySkillsStrengthsController;
use App\Http\Controllers\Api\V1\MyTarotReflectionController;
use App\Http\Controllers\Api\V1\MyNutritionController;
use App\Http\Controllers\Api\V1\MyWaterIntakeController;
use App\Http\Controllers\Api\V1\MyWeightJourneyController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\CustomerProgrammeEventController;
use App\Http\Controllers\Api\V1\ProgrammeEventController;
use App\Http\Controllers\Api\V1\CustomerPaymentRecoveryController;
use App\Http\Controllers\Api\V1\MyBillingController;
use App\Http\Controllers\Api\V1\MyReferAndEarnController;
use App\Http\Controllers\Api\V1\MySavedToolsController;
use App\Http\Controllers\Api\V1\MySupportChatController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReferralInviteApiController;
use App\Http\Controllers\Api\V1\SiteContentController;
use App\Http\Controllers\Api\V1\ProfessionalAuthController;
use App\Http\Controllers\Api\V1\ProfessionalCatalogApiController;
use App\Http\Controllers\Api\V1\ProfessionalChatApiController;
use App\Http\Controllers\Api\V1\ProfessionalDashboardController;
use App\Http\Controllers\Api\V1\ProfessionalWorkspaceApiController;
use App\Http\Controllers\Api\V1\ProfessionalRegistrationController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\DebtEmiController;
use App\Http\Controllers\Api\V1\PfmToolApiController;
use App\Http\Controllers\Api\V1\PsToolApiController;
use App\Http\Controllers\Api\V1\TarotReflectionController;
use App\Http\Controllers\Api\V1\ToolController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Professional Availability API routes for frontend booking
Route::prefix('professional/{professionalId}')->group(function () {
    Route::get('/availability', [ProfessionalAvailabilityController::class, 'getAvailability']);
    Route::get('/available-dates', [ProfessionalAvailabilityController::class, 'getAvailableDates']);
    Route::get('/available-slots', [ProfessionalAvailabilityController::class, 'getAvailableSlots']);
});

/*
|--------------------------------------------------------------------------
| Mobile Sanctum API (v1) — same users DB as website session auth
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    Route::prefix('auth')->middleware('throttle:30,1')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink']);

        Route::prefix('register')->group(function () {
            Route::post('/save-lead', [RegistrationController::class, 'saveLead']);
            Route::post('/send-otp', [RegistrationController::class, 'sendOtp']);
            Route::post('/verify-otp', [RegistrationController::class, 'verifyOtp']);
            Route::post('/create-incomplete', [RegistrationController::class, 'createIncomplete']);
            Route::post('/complete', [RegistrationController::class, 'complete']);
        });

        Route::middleware(['auth:sanctum', 'api.token.user', 'api.active.session'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    Route::post('/referrals/preview', [ReferralInviteApiController::class, 'preview'])
        ->middleware('throttle:30,1');

    Route::prefix('content')->middleware('throttle:60,1')->group(function () {
        Route::get('/faq', [SiteContentController::class, 'faq']);
        Route::get('/terms', [SiteContentController::class, 'terms']);
        Route::get('/privacy', [SiteContentController::class, 'privacy']);
        Route::get('/professional-terms', [SiteContentController::class, 'professionalTerms']);
        Route::post('/contact', [SiteContentController::class, 'contact'])->middleware('throttle:10,1');
    });

    // Public native app update check (no auth). Safe defaults when config is missing/disabled.
    Route::get('/app/version', [AppVersionController::class, 'show'])
        ->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'api.token.user', 'api.active.session'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::post('/profile/image', [ProfileController::class, 'uploadImage'])
            ->middleware('throttle:20,1');

        // My Space — the signed-in customer's own website records. The only writes are new
        // mood/journal/gratitude entries, saved through the same recorders as the website.
        Route::prefix('my')->group(function () {
            Route::get('/bookings', [MyBookingsController::class, 'index']);
            Route::get('/event-bookings', [CustomerProgrammeEventController::class, 'myBookings']);
            Route::get('/event-bookings/{id}', [CustomerProgrammeEventController::class, 'showBooking'])->whereNumber('id');
            Route::get('/activity/summary', [MyActivityController::class, 'summary']);
            Route::get('/saved-tools', [MySavedToolsController::class, 'index']);
            Route::delete('/saved-tools/{source}/{id}', [MySavedToolsController::class, 'destroy'])
                ->whereIn('source', ['pfm', 'ps', 'cit'])
                ->whereNumber('id');
            Route::get('/refer-and-earn', [MyReferAndEarnController::class, 'show']);
            Route::get('/refer-and-earn/credit-history', [MyReferAndEarnController::class, 'creditHistory']);
            Route::get('/payment-recovery/{order}', [CustomerPaymentRecoveryController::class, 'show'])
                ->where('order', '[A-Za-z0-9_-]+');
            Route::post('/payment-recovery/{order}/approve-slot', [CustomerPaymentRecoveryController::class, 'approveSlot'])
                ->where('order', '[A-Za-z0-9_-]+')
                ->middleware('throttle:20,1');
            Route::post('/payment-recovery/{order}/decline-slot', [CustomerPaymentRecoveryController::class, 'declineSlot'])
                ->where('order', '[A-Za-z0-9_-]+')
                ->middleware('throttle:20,1');

            Route::get('/billing', [MyBillingController::class, 'index']);
            Route::get('/billing/{kind}/{id}', [MyBillingController::class, 'showKind'])
                ->whereIn('kind', ['consultation', 'additional_service', 'programme'])
                ->whereNumber('id');
            Route::get('/billing/{kind}/{id}/invoice', [MyBillingController::class, 'invoicePdfKind'])
                ->whereIn('kind', ['consultation', 'additional_service', 'programme'])
                ->whereNumber('id');
            Route::get('/billing/{id}', [MyBillingController::class, 'show'])->whereNumber('id');
            Route::get('/billing/{id}/invoice', [MyBillingController::class, 'invoicePdf'])->whereNumber('id');
            Route::get('/support-chat', [MySupportChatController::class, 'show']);
            Route::post('/support-chat', [MySupportChatController::class, 'send'])
                ->middleware('throttle:30,1');
            Route::get('/mood-checkins', [MyActivityController::class, 'moods']);
            Route::get('/journal-entries', [MyActivityController::class, 'journal']);
            Route::get('/journal-entries/{entry}', [MyActivityController::class, 'showJournal'])
                ->whereNumber('entry');
            Route::get('/gratitude-entries', [MyActivityController::class, 'gratitude']);
            Route::get('/notifications', [MyNotificationsController::class, 'index']);
            Route::post('/notifications/{notificationId}/read', [MyNotificationsController::class, 'markRead'])
                ->where('notificationId', '[0-9a-fA-F-]{36}');
            Route::get('/psychology/options', [MyPsychologyController::class, 'options']);
            Route::get('/water-intake/dashboard', [MyWaterIntakeController::class, 'dashboard']);
            Route::get('/water-intake/week', [MyWaterIntakeController::class, 'week']);
            Route::get('/weight-journey/summary', [MyWeightJourneyController::class, 'summary']);
            Route::get('/weight-journey/chart', [MyWeightJourneyController::class, 'chart']);
            Route::get('/weight-journey/measurements', [MyWeightJourneyController::class, 'measurements']);
            Route::get('/nutrition/dashboard', [MyNutritionController::class, 'dashboard']);
            Route::get('/nutrition/insights', [MyNutritionController::class, 'insights']);
            Route::get('/nutrition/search', [MyNutritionController::class, 'search']);
            Route::get('/nutrition/foods/{food}/portion', [MyNutritionController::class, 'portion'])
                ->whereNumber('food');
            Route::get('/career-interest/history', [MyCareerInterestController::class, 'history']);
            Route::get('/career-interest/attempts/{attempt}', [MyCareerInterestController::class, 'show'])
                ->whereNumber('attempt');
            Route::get('/skills-strengths/history', [MySkillsStrengthsController::class, 'history']);
            Route::get('/skills-strengths/attempts/{attempt}', [MySkillsStrengthsController::class, 'show'])
                ->whereNumber('attempt');
            Route::get('/tarot/history', [MyTarotReflectionController::class, 'history']);
            Route::get('/tarot/readings/{reading}', [MyTarotReflectionController::class, 'show'])
                ->whereNumber('reading');
            Route::get('/bmi-bmr/history', [MyBmiBmrController::class, 'history']);
            Route::get('/bmi-bmr/calculations/{calculation}', [MyBmiBmrController::class, 'show'])
                ->whereNumber('calculation');
            Route::middleware('throttle:30,1')->group(function () {
                Route::post('/mood-checkins', [MyPsychologyController::class, 'storeMood']);
                Route::post('/journal-entries', [MyPsychologyController::class, 'storeJournal']);
                Route::post('/gratitude-entries', [MyPsychologyController::class, 'storeGratitude']);
                Route::post('/water-intake/entries', [MyWaterIntakeController::class, 'storeEntry']);
                Route::patch('/water-intake/settings', [MyWaterIntakeController::class, 'updateSettings']);
                Route::delete('/water-intake/entries/{entry}', [MyWaterIntakeController::class, 'destroyEntry'])
                    ->whereNumber('entry');
                Route::post('/weight-journey/measurements', [MyWeightJourneyController::class, 'storeMeasurement']);
                Route::delete('/weight-journey/measurements/{measurement}', [MyWeightJourneyController::class, 'destroyMeasurement'])
                    ->whereNumber('measurement');
                Route::post('/weight-journey/goal', [MyWeightJourneyController::class, 'saveGoal']);
                Route::post('/weight-journey/goal/archive', [MyWeightJourneyController::class, 'archiveGoal']);
                Route::post('/nutrition/entries', [MyNutritionController::class, 'storeEntry']);
                Route::put('/nutrition/entries/{entry}', [MyNutritionController::class, 'updateEntry'])
                    ->whereNumber('entry');
                Route::delete('/nutrition/entries/{entry}', [MyNutritionController::class, 'destroyEntry'])
                    ->whereNumber('entry');
                Route::post('/nutrition/goals', [MyNutritionController::class, 'updateGoals']);
                Route::post('/career-interest/complete', [MyCareerInterestController::class, 'complete']);
                Route::delete('/career-interest/attempts/{attempt}', [MyCareerInterestController::class, 'destroy'])
                    ->whereNumber('attempt');
                Route::post('/skills-strengths/complete', [MySkillsStrengthsController::class, 'complete']);
                Route::delete('/skills-strengths/attempts/{attempt}', [MySkillsStrengthsController::class, 'destroy'])
                    ->whereNumber('attempt');
                Route::post('/tarot/start', [MyTarotReflectionController::class, 'start']);
                Route::post('/tarot/category', [MyTarotReflectionController::class, 'storeCategory']);
                Route::post('/tarot/question', [MyTarotReflectionController::class, 'storeQuestion']);
                Route::post('/tarot/spread', [MyTarotReflectionController::class, 'storeSpread']);
                Route::post('/tarot/fan', [MyTarotReflectionController::class, 'fan']);
                Route::post('/tarot/pick', [MyTarotReflectionController::class, 'pick']);
                Route::post('/tarot/reveal', [MyTarotReflectionController::class, 'reveal']);
                Route::post('/tarot/save', [MyTarotReflectionController::class, 'save']);
                Route::post('/bmi-bmr/save', [MyBmiBmrController::class, 'save']);
                Route::delete('/bmi-bmr/calculations/{calculation}', [MyBmiBmrController::class, 'destroy'])
                    ->whereNumber('calculation');
            });

            // Debt & EMI — save/history/delete (calculate is public below).
            Route::prefix('pfm/debt-emi')->middleware('throttle:60,1')->group(function () {
                Route::post('/save', [DebtEmiController::class, 'save']);
                Route::get('/history', [DebtEmiController::class, 'history']);
                Route::get('/calculations/{id}', [DebtEmiController::class, 'show'])->whereNumber('id');
                Route::delete('/calculations/{id}', [DebtEmiController::class, 'destroy'])->whereNumber('id');
            });

            // Remaining PFM tools — same store (pfm_calculations) as the website.
            Route::prefix('pfm/{slug}')
                ->whereIn('slug', [
                    'money-planner',
                    'net-worth',
                    'emergency-fund',
                    'financial-goal',
                    'retirement',
                    'inflation',
                    'savings-investment',
                ])
                ->middleware('throttle:60,1')
                ->group(function () {
                    Route::post('/save', [PfmToolApiController::class, 'save']);
                    Route::get('/history', [PfmToolApiController::class, 'history']);
                    Route::get('/calculations/{id}', [PfmToolApiController::class, 'show'])->whereNumber('id');
                    Route::delete('/calculations/{id}', [PfmToolApiController::class, 'destroy'])->whereNumber('id');
                });

            Route::post('/ps/mindfulness/session-progress', [PsToolApiController::class, 'sessionProgress'])
                ->middleware('throttle:60,1');
            Route::post('/ps/values-finder/plans', [PsToolApiController::class, 'updatePlans'])
                ->middleware('throttle:60,1');

            Route::prefix('ps/{slug}')
                ->whereIn('slug', [
                    'stress-check',
                    'routine-planner',
                    'conversation-guide',
                    'mindfulness',
                    'values-finder',
                ])
                ->middleware('throttle:60,1')
                ->group(function () {
                    Route::post('/save', [PsToolApiController::class, 'save']);
                    Route::get('/history', [PsToolApiController::class, 'history']);
                    Route::get('/results/{id}', [PsToolApiController::class, 'show'])->whereNumber('id');
                    Route::delete('/results/{id}', [PsToolApiController::class, 'destroy'])->whereNumber('id');
                });
        });

        // Expert consultation booking — website flow, priced and verified on the server.
        if (config('yuktione.programmes_enabled')) {
            Route::prefix('programme-events')->middleware('throttle:30,1')->group(function () {
                Route::post('/verify', [CustomerProgrammeEventController::class, 'verify']);
                Route::post('/payment-failed', [CustomerProgrammeEventController::class, 'paymentFailed']);
                Route::post('/{id}/checkout', [CustomerProgrammeEventController::class, 'checkout'])->whereNumber('id');
                Route::post('/{id}/order', [CustomerProgrammeEventController::class, 'order'])->whereNumber('id');
            });
        }

        Route::prefix('bookings')->middleware('throttle:30,1')->group(function () {
            Route::get('/plan-purchases', [\App\Http\Controllers\Api\V1\SessionPlanPurchaseApiController::class, 'index']);
            Route::post('/plan-purchases/{purchase}/sessions', [\App\Http\Controllers\Api\V1\SessionPlanPurchaseApiController::class, 'schedule'])->whereNumber('purchase');
            Route::post('/checkout', [ExpertBookingController::class, 'checkout']);
            Route::post('/order', [ExpertBookingController::class, 'order']);
            Route::post('/verify', [ExpertBookingController::class, 'verify']);
            Route::post('/payment-failed', [ExpertBookingController::class, 'paymentFailed']);
            Route::post('/{booking}/cancel', [ExpertBookingController::class, 'cancel'])->whereNumber('booking');
            Route::get('/{booking}/questions', [ExpertBookingController::class, 'questions'])->whereNumber('booking');
            Route::get('/{booking}/saved-answers', [ExpertBookingController::class, 'savedAnswers'])->whereNumber('booking');
            Route::post('/{booking}/answers', [ExpertBookingController::class, 'answers'])->whereNumber('booking');
            Route::post('/{booking}/reschedule', [CustomerCareController::class, 'reschedule'])->whereNumber('booking');
        });

        Route::prefix('additional-services')->middleware('throttle:30,1')->group(function () {
            Route::get('/', [CustomerCareController::class, 'additionalServices']);
            Route::get('/{id}', [CustomerCareController::class, 'additionalService'])->whereNumber('id');
            Route::post('/{id}/negotiate', [CustomerCareController::class, 'negotiate'])->whereNumber('id');
            Route::post('/{id}/confirm', [CustomerCareController::class, 'confirmConsultation'])->whereNumber('id');
            Route::post('/{id}/payment-order', [CustomerCareController::class, 'paymentOrder'])->whereNumber('id');
            Route::post('/{id}/payment-success', [CustomerCareController::class, 'paymentSuccess'])->whereNumber('id');
            Route::post('/{id}/payment-failed', [CustomerCareController::class, 'paymentFailed'])->whereNumber('id');
        });

        Route::prefix('booking-chats')->middleware('throttle:60,1')->group(function () {
            Route::get('/', [CustomerCareController::class, 'conversations']);
            Route::get('/{booking}', [CustomerCareController::class, 'messages'])->whereNumber('booking');
            Route::post('/{booking}', [CustomerCareController::class, 'sendMessage'])->whereNumber('booking');
        });
    });

    // Public catalogue (same DB rows as website); write actions stay authenticated above.
    Route::get('/tools', [ToolController::class, 'index']);
    Route::get('/tools/{identifier}', [ToolController::class, 'show']);
    Route::get('/tool-categories', [ToolController::class, 'categories']);
    Route::get('/experts', [ExpertController::class, 'index']);
    Route::get('/experts/{id}', [ExpertController::class, 'show'])->whereNumber('id');
    Route::get('/experts/{id}/availability', [ExpertController::class, 'availability'])->whereNumber('id');
    if (config('yuktione.programmes_enabled')) {
        Route::get('/programme-events', [ProgrammeEventController::class, 'index']);
        Route::get('/programme-events/{id}', [ProgrammeEventController::class, 'show'])->whereNumber('id');
    }

    // Public Tarot catalogue — always 200 with open flag (login still required to draw / save).
    Route::get('/tarot/options', [TarotReflectionController::class, 'options']);

    // Debt & EMI — guests may calculate; save needs auth (website parity).
    Route::get('/pfm/debt-emi/options', [DebtEmiController::class, 'options']);
    Route::post('/pfm/debt-emi/calculate', [DebtEmiController::class, 'calculate'])
        ->middleware('throttle:60,1');

    // Other PFM tools — guests may calculate; save needs auth (website parity).
    Route::prefix('pfm/{slug}')
        ->whereIn('slug', [
            'money-planner',
            'net-worth',
            'emergency-fund',
            'financial-goal',
            'retirement',
            'inflation',
            'savings-investment',
        ])
        ->group(function () {
            Route::get('/options', [PfmToolApiController::class, 'options']);
            Route::post('/calculate', [PfmToolApiController::class, 'calculate'])
                ->middleware('throttle:60,1');
        });

    Route::prefix('ps/{slug}')
        ->whereIn('slug', [
            'stress-check',
            'routine-planner',
            'conversation-guide',
            'mindfulness',
            'values-finder',
        ])
        ->group(function () {
            Route::get('/options', [PsToolApiController::class, 'options']);
            Route::post('/calculate', [PsToolApiController::class, 'calculate'])
                ->middleware('throttle:60,1');
        });

    // Routine schedule edit — guests may recalculate; save still requires auth.
    Route::post('/ps/routine-planner/update-schedule', [PsToolApiController::class, 'updateSchedule'])
        ->middleware('throttle:60,1');

    // Career Interest + Skills guest-try catalogue + preview (scoring stays server-side).
    Route::get('/career-interest/options', [MyCareerInterestController::class, 'options']);
    Route::get('/skills-strengths/options', [MySkillsStrengthsController::class, 'options']);
    Route::get('/bmi-bmr/options', [MyBmiBmrController::class, 'options']);
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/career-interest/preview', [MyCareerInterestController::class, 'preview']);
        Route::post('/skills-strengths/preview', [MySkillsStrengthsController::class, 'preview']);
        Route::post('/bmi-bmr/preview', [MyBmiBmrController::class, 'preview']);
    });

    /*
    |--------------------------------------------------------------------------
    | Professional mobile Sanctum API (v1)
    |--------------------------------------------------------------------------
    */
    Route::prefix('professional')->group(function () {
        Route::prefix('auth')->middleware('throttle:30,1')->group(function () {
            Route::post('/login', [ProfessionalAuthController::class, 'login']);
            Route::post('/terms-status', [ProfessionalAuthController::class, 'termsStatus']);
            Route::post('/forgot-password', [ProfessionalAuthController::class, 'forgotPassword']);

            Route::prefix('register')->group(function () {
                Route::get('/options', [ProfessionalRegistrationController::class, 'options']);
                Route::get('/catalogue-subcategories', [ProfessionalRegistrationController::class, 'catalogueSubcategories']);
                Route::get('/consultation-offerings', [ProfessionalRegistrationController::class, 'consultationOfferings']);
                Route::get('/draft', [ProfessionalRegistrationController::class, 'draft']);
                Route::post('/send-otp', [ProfessionalRegistrationController::class, 'sendOtp']);
                Route::post('/verify-otp', [ProfessionalRegistrationController::class, 'verifyOtp']);
                Route::post('/save-draft', [ProfessionalRegistrationController::class, 'saveDraft']);
                Route::post('/', [ProfessionalRegistrationController::class, 'register']);
            });

            Route::middleware(['auth:sanctum', 'api.token.professional', 'api.active.session'])->group(function () {
                Route::post('/logout', [ProfessionalAuthController::class, 'logout']);
            });
        });

        Route::middleware(['auth:sanctum', 'api.token.professional', 'api.active.session'])->group(function () {
            Route::get('/me', [ProfessionalAuthController::class, 'me']);
            Route::get('/application-status', [ProfessionalDashboardController::class, 'applicationStatus']);
        });

        Route::middleware(['auth:sanctum', 'api.token.professional', 'api.active.session', 'api.professional.accepted'])->group(function () {
            Route::get('/dashboard/summary', [ProfessionalDashboardController::class, 'summary']);
            Route::get('/chats/unread', [ProfessionalChatApiController::class, 'unread']);
            Route::get('/chats/bookings', [ProfessionalChatApiController::class, 'bookings']);
            Route::get('/chats/bookings/{booking}/attachments/{message}', [ProfessionalChatApiController::class, 'downloadBookingAttachment'])
                ->whereNumber('booking')
                ->whereNumber('message');
            Route::get('/chats/bookings/{booking}', [ProfessionalChatApiController::class, 'bookingThread'])->whereNumber('booking');
            Route::post('/chats/bookings/{booking}', [ProfessionalChatApiController::class, 'sendBookingMessage'])->whereNumber('booking');
            Route::get('/chats/admin', [ProfessionalChatApiController::class, 'adminThread']);
            Route::post('/chats/admin', [ProfessionalChatApiController::class, 'sendAdminMessage']);
            Route::get('/chats/admin/attachments/{attachment}', [ProfessionalChatApiController::class, 'downloadAdminAttachment'])->whereNumber('attachment');
            Route::get('/bookings', [ProfessionalWorkspaceApiController::class, 'bookings']);
            Route::post('/bookings/update-status', [ProfessionalWorkspaceApiController::class, 'updateBookingStatus']);
            Route::get('/bookings/{booking}', [ProfessionalWorkspaceApiController::class, 'bookingShow'])->whereNumber('booking');
            Route::get('/bookings/{booking}/questionnaire', [ProfessionalWorkspaceApiController::class, 'questionnaire'])->whereNumber('booking');
            Route::post('/bookings/{booking}/documents', [ProfessionalWorkspaceApiController::class, 'uploadDocument'])->whereNumber('booking');
            Route::get('/bookings/{booking}/documents/professional', [ProfessionalWorkspaceApiController::class, 'downloadProfessionalDocument'])->whereNumber('booking');
            Route::get('/bookings/{booking}/documents/customer/{index}', [ProfessionalWorkspaceApiController::class, 'downloadCustomerDocument'])
                ->whereNumber('booking')
                ->whereNumber('index');
            Route::get('/earnings', [ProfessionalWorkspaceApiController::class, 'earnings']);
            Route::get('/billing', [ProfessionalWorkspaceApiController::class, 'billing']);
            Route::get('/billing/{booking}', [ProfessionalWorkspaceApiController::class, 'invoiceShow'])->whereNumber('booking');
            Route::get('/billing/{booking}/invoice', [ProfessionalCatalogApiController::class, 'consultationInvoicePdf'])->whereNumber('booking');
            Route::get('/billing/{booking}/customer-invoice', [ProfessionalCatalogApiController::class, 'customerInvoicePdf'])->whereNumber('booking');
            Route::get('/additional-services', [ProfessionalCatalogApiController::class, 'additionalServicesIndex']);
            Route::get('/additional-services/create-options', [ProfessionalCatalogApiController::class, 'additionalServiceCreateOptions']);
            Route::get('/additional-services/quote', [ProfessionalCatalogApiController::class, 'additionalServiceQuote']);
            Route::post('/additional-services', [ProfessionalCatalogApiController::class, 'additionalServiceStore']);
            Route::post('/additional-services/{id}/remove', [ProfessionalCatalogApiController::class, 'additionalServiceRemove'])->whereNumber('id');
            Route::get('/additional-services/{id}', [ProfessionalCatalogApiController::class, 'additionalServiceShow'])->whereNumber('id');
            Route::post('/additional-services/{id}/respond-negotiation', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'respond-negotiation');
            Route::post('/additional-services/{id}/update-price', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'update-price');
            Route::post('/additional-services/{id}/set-delivery-date', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'set-delivery-date');
            Route::post('/additional-services/{id}/update-delivery-date', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'update-delivery-date');
            Route::post('/additional-services/{id}/start-consultation', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'start-consultation');
            Route::post('/additional-services/{id}/mark-completed', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'mark-completed');
            Route::post('/additional-services/{id}/complete-consultation', [ProfessionalCatalogApiController::class, 'additionalServiceAction'])->whereNumber('id')->defaults('action', 'complete-consultation');
            Route::get('/additional-services/{id}/invoice/pdf', [ProfessionalCatalogApiController::class, 'additionalServiceInvoicePdf'])->whereNumber('id');
            Route::get('/reviews', [ProfessionalCatalogApiController::class, 'reviewsIndex']);
            Route::get('/reviews/{id}', [ProfessionalCatalogApiController::class, 'reviewShow'])->whereNumber('id');
            Route::get('/events', [ProfessionalCatalogApiController::class, 'eventsIndex']);
            Route::post('/events', [ProfessionalCatalogApiController::class, 'eventStore']);
            Route::get('/events/details', [ProfessionalCatalogApiController::class, 'eventDetailsIndex']);
            Route::post('/events/details', [ProfessionalCatalogApiController::class, 'eventDetailStore']);
            Route::get('/events/details/options', [ProfessionalCatalogApiController::class, 'eventDetailOptions']);
            Route::get('/events/details/{id}', [ProfessionalCatalogApiController::class, 'eventDetailShow'])->whereNumber('id');
            Route::post('/events/details/{id}', [ProfessionalCatalogApiController::class, 'eventDetailUpdate'])->whereNumber('id');
            Route::delete('/events/details/{id}', [ProfessionalCatalogApiController::class, 'eventDetailDestroy'])->whereNumber('id');
            Route::get('/events/{id}', [ProfessionalCatalogApiController::class, 'eventShow'])->whereNumber('id');
            Route::post('/events/{id}', [ProfessionalCatalogApiController::class, 'eventUpdate'])->whereNumber('id');
            Route::delete('/events/{id}', [ProfessionalCatalogApiController::class, 'eventDestroy'])->whereNumber('id');
            Route::get('/event-bookings', [ProfessionalCatalogApiController::class, 'eventBookingsIndex']);
            Route::get('/event-bookings/{id}', [ProfessionalCatalogApiController::class, 'eventBookingShow'])->whereNumber('id');
            Route::get('/plans', [ProfessionalCatalogApiController::class, 'plansIndex']);
            Route::get('/plans/current', [ProfessionalCatalogApiController::class, 'plansCurrent']);
            Route::post('/plans/verify', [ProfessionalCatalogApiController::class, 'planVerify']);
            Route::get('/plans/purchases/{id}', [ProfessionalCatalogApiController::class, 'planPurchaseShow'])->whereNumber('id');
            Route::post('/plans/purchases/{id}/failed', [ProfessionalCatalogApiController::class, 'planPurchaseFailed'])->whereNumber('id');
            Route::get('/plans/{id}', [ProfessionalCatalogApiController::class, 'planShow'])->whereNumber('id');
            Route::post('/plans/{id}/orders', [ProfessionalCatalogApiController::class, 'planOrder'])->whereNumber('id');
            Route::post('/plans/{id}/manual', [ProfessionalCatalogApiController::class, 'planManual'])->whereNumber('id');
            Route::get('/profile', [ProfessionalDashboardController::class, 'showProfile']);
            Route::get('/profile/preview', [ProfessionalDashboardController::class, 'profilePreview']);
            Route::put('/profile', [ProfessionalDashboardController::class, 'updateProfile']);
            Route::patch('/profile', [ProfessionalDashboardController::class, 'updateProfile']);
            Route::get('/services', [ProfessionalDashboardController::class, 'servicesIndex']);
            Route::get('/services/options', [ProfessionalCatalogApiController::class, 'serviceOptions']);
            Route::get('/services/offerings/{serviceId}/sub-services', [ProfessionalCatalogApiController::class, 'serviceSubServices'])->whereNumber('serviceId');
            Route::post('/services', [ProfessionalCatalogApiController::class, 'serviceStore']);
            Route::get('/services/{id}', [ProfessionalDashboardController::class, 'serviceShow'])->whereNumber('id');
            Route::put('/services/{id}', [ProfessionalCatalogApiController::class, 'serviceUpdate'])->whereNumber('id');
            Route::delete('/services/{id}', [ProfessionalCatalogApiController::class, 'serviceDestroy'])->whereNumber('id');
            Route::get('/rates', [ProfessionalDashboardController::class, 'ratesIndex']);
            Route::get('/rates/session-types', [ProfessionalCatalogApiController::class, 'rateSessionTypes']);
            Route::post('/rates', [ProfessionalCatalogApiController::class, 'rateStore']);
            Route::get('/rates/{id}', [ProfessionalDashboardController::class, 'rateShow'])->whereNumber('id');
            Route::put('/rates/{id}', [ProfessionalCatalogApiController::class, 'rateUpdate'])->whereNumber('id');
            Route::delete('/rates/{id}', [ProfessionalCatalogApiController::class, 'rateDestroy'])->whereNumber('id');
            Route::get('/availability', [ProfessionalDashboardController::class, 'availabilityIndex']);
            Route::post('/availability', [ProfessionalCatalogApiController::class, 'availabilityStore']);
            Route::get('/availability/{id}', [ProfessionalDashboardController::class, 'availabilityShow'])->whereNumber('id');
            Route::put('/availability/{id}', [ProfessionalCatalogApiController::class, 'availabilityUpdate'])->whereNumber('id');
            Route::delete('/availability/{id}', [ProfessionalCatalogApiController::class, 'availabilityDestroy'])->whereNumber('id');
            Route::get('/other-information', [ProfessionalDashboardController::class, 'otherInformationIndex']);
            Route::post('/other-information', [ProfessionalDashboardController::class, 'otherInformationStore']);
            Route::get('/other-information/{id}', [ProfessionalDashboardController::class, 'otherInformationShow'])->whereNumber('id');
            Route::put('/other-information/{id}', [ProfessionalDashboardController::class, 'otherInformationUpdate'])->whereNumber('id');
            Route::delete('/other-information/{id}', [ProfessionalDashboardController::class, 'otherInformationDestroy'])->whereNumber('id');
            Route::get('/appointments', [ProfessionalDashboardController::class, 'appointmentsIndex']);
            Route::get('/appointments/{booking}', [ProfessionalDashboardController::class, 'appointmentsShow'])
                ->whereNumber('booking');
            Route::post('/appointments/update-status', [ProfessionalDashboardController::class, 'updateAppointmentStatus'])
                ->middleware('throttle:30,1');
            Route::get('/notifications', [ProfessionalDashboardController::class, 'notificationsIndex']);
            Route::post('/notifications/{notificationId}/read', [ProfessionalDashboardController::class, 'markNotificationRead'])
                ->where('notificationId', '[0-9a-fA-F-]{36}');
        });
    });
});
