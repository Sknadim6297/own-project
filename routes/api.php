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
use App\Http\Controllers\Api\V1\ProgrammeEventController;
use App\Http\Controllers\Api\V1\MyBillingController;
use App\Http\Controllers\Api\V1\MyReferAndEarnController;
use App\Http\Controllers\Api\V1\MySavedToolsController;
use App\Http\Controllers\Api\V1\MySupportChatController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReferralInviteApiController;
use App\Http\Controllers\Api\V1\SiteContentController;
use App\Http\Controllers\Api\V1\ProfessionalApplicationController;
use App\Http\Controllers\Api\V1\ProfessionalAuthController;
use App\Http\Controllers\Api\V1\ProfessionalDashboardController;
use App\Http\Controllers\Api\V1\ProfessionalAdditionalServicesController;
use App\Http\Controllers\Api\V1\ProfessionalEventsController;
use App\Http\Controllers\Api\V1\ProfessionalReviewsController;
use App\Http\Controllers\Api\V1\ProfessionalBillingController;
use App\Http\Controllers\Api\V1\ProfessionalPlansController;
use App\Http\Controllers\Api\V1\ProfessionalBookingsController;
use App\Http\Controllers\Api\V1\ProfessionalChatsController;
use App\Http\Controllers\Api\V1\ProfessionalRatesController;
use App\Http\Controllers\Api\V1\ProfessionalServicesController;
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
            Route::get('/activity/summary', [MyActivityController::class, 'summary']);
            Route::get('/saved-tools', [MySavedToolsController::class, 'index']);
            Route::delete('/saved-tools/{source}/{id}', [MySavedToolsController::class, 'destroy'])
                ->whereIn('source', ['pfm', 'ps', 'cit'])
                ->whereNumber('id');
            Route::get('/refer-and-earn', [MyReferAndEarnController::class, 'show']);
            Route::get('/refer-and-earn/credit-history', [MyReferAndEarnController::class, 'creditHistory']);
            Route::get('/billing', [MyBillingController::class, 'index']);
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
        Route::prefix('bookings')->middleware('throttle:30,1')->group(function () {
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
    Route::get('/programme-events', [ProgrammeEventController::class, 'index']);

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
            Route::post('/forgot-password', [ProfessionalAuthController::class, 'forgotPassword']);
            Route::post('/reset-password', [ProfessionalAuthController::class, 'resetPassword']);

            Route::prefix('register')->group(function () {
                Route::get('/options', [ProfessionalRegistrationController::class, 'options']);
                Route::get('/consultation-offerings', [ProfessionalRegistrationController::class, 'consultationOfferings']);
                Route::post('/send-otp', [ProfessionalRegistrationController::class, 'sendOtp']);
                Route::post('/verify-otp', [ProfessionalRegistrationController::class, 'verifyOtp']);
                Route::post('/', [ProfessionalRegistrationController::class, 'register'])->middleware('throttle:10,1');
            });

            Route::middleware(['auth:sanctum', 'api.token.professional', 'api.active.session'])->group(function () {
                Route::post('/logout', [ProfessionalAuthController::class, 'logout']);
            });
        });

        Route::middleware(['auth:sanctum', 'api.token.professional', 'api.active.session'])->group(function () {
            Route::get('/me', [ProfessionalAuthController::class, 'me']);
            Route::get('/application-status', [ProfessionalDashboardController::class, 'applicationStatus']);
            Route::get('/application', [ProfessionalApplicationController::class, 'show']);
            Route::post('/application/resubmit', [ProfessionalApplicationController::class, 'resubmit'])
                ->middleware('throttle:10,1');
            Route::get('/documents/{kind}', [ProfessionalApplicationController::class, 'download'])
                ->where('kind', 'id_proof|qualification|gst_certificate|photo|bank_document');
            Route::get('/documents/gallery/{index}', [ProfessionalApplicationController::class, 'download'])
                ->whereNumber('index')
                ->defaults('kind', 'gallery');
        });

        Route::middleware(['auth:sanctum', 'api.token.professional', 'api.active.session', 'api.professional.accepted'])->group(function () {
            Route::get('/dashboard/summary', [ProfessionalDashboardController::class, 'summary']);
            Route::get('/profile', [ProfessionalDashboardController::class, 'showProfile']);
            Route::get('/profile/preview', [ProfessionalDashboardController::class, 'previewProfile']);
            Route::post('/profile', [ProfessionalDashboardController::class, 'updateProfile'])
                ->middleware('throttle:20,1');
            Route::put('/profile', [ProfessionalDashboardController::class, 'updateProfile']);
            Route::patch('/profile', [ProfessionalDashboardController::class, 'updateProfile']);
            Route::get('/services', [ProfessionalServicesController::class, 'index']);
            Route::get('/services/options', [ProfessionalServicesController::class, 'options']);
            Route::get('/services/offerings/{serviceId}/sub-services', [ProfessionalServicesController::class, 'subServices'])
                ->whereNumber('serviceId');
            Route::post('/services', [ProfessionalServicesController::class, 'store'])
                ->middleware('throttle:20,1');
            Route::get('/services/{service}', [ProfessionalServicesController::class, 'show'])
                ->whereNumber('service');
            Route::put('/services/{service}', [ProfessionalServicesController::class, 'update'])
                ->whereNumber('service');
            Route::patch('/services/{service}', [ProfessionalServicesController::class, 'update'])
                ->whereNumber('service');
            Route::delete('/services/{service}', [ProfessionalServicesController::class, 'destroy'])
                ->whereNumber('service');
            Route::get('/other-information', [ProfessionalServicesController::class, 'otherIndex']);
            Route::post('/other-information', [ProfessionalServicesController::class, 'otherStore'])
                ->middleware('throttle:20,1');
            Route::get('/other-information/{informationId}', [ProfessionalServicesController::class, 'otherShow'])
                ->whereNumber('informationId');
            Route::put('/other-information/{informationId}', [ProfessionalServicesController::class, 'otherUpdate'])
                ->whereNumber('informationId');
            Route::patch('/other-information/{informationId}', [ProfessionalServicesController::class, 'otherUpdate'])
                ->whereNumber('informationId');
            Route::delete('/other-information/{informationId}', [ProfessionalServicesController::class, 'otherDestroy'])
                ->whereNumber('informationId');
            Route::get('/rates', [ProfessionalRatesController::class, 'index']);
            Route::get('/rates/session-types', [ProfessionalRatesController::class, 'sessionTypes']);
            Route::post('/rates', [ProfessionalRatesController::class, 'store'])
                ->middleware('throttle:20,1');
            Route::get('/rates/{rate}', [ProfessionalRatesController::class, 'show'])
                ->whereNumber('rate');
            Route::put('/rates/{rate}', [ProfessionalRatesController::class, 'update'])
                ->whereNumber('rate');
            Route::patch('/rates/{rate}', [ProfessionalRatesController::class, 'update'])
                ->whereNumber('rate');
            Route::delete('/rates/{rate}', [ProfessionalRatesController::class, 'destroy'])
                ->whereNumber('rate');
            Route::get('/availability', [ProfessionalRatesController::class, 'availabilityIndex']);
            Route::post('/availability', [ProfessionalRatesController::class, 'availabilityStore'])
                ->middleware('throttle:20,1');
            Route::get('/availability/{availabilityId}', [ProfessionalRatesController::class, 'availabilityShow'])
                ->whereNumber('availabilityId');
            Route::put('/availability/{availabilityId}', [ProfessionalRatesController::class, 'availabilityUpdate'])
                ->whereNumber('availabilityId');
            Route::patch('/availability/{availabilityId}', [ProfessionalRatesController::class, 'availabilityUpdate'])
                ->whereNumber('availabilityId');
            Route::delete('/availability/{availabilityId}', [ProfessionalRatesController::class, 'availabilityDestroy'])
                ->whereNumber('availabilityId');
            Route::get('/appointments', [ProfessionalDashboardController::class, 'appointmentsIndex']);
            Route::get('/appointments/{booking}', [ProfessionalDashboardController::class, 'appointmentsShow'])
                ->whereNumber('booking');
            Route::post('/appointments/update-status', [ProfessionalDashboardController::class, 'updateAppointmentStatus'])
                ->middleware('throttle:30,1');
            Route::get('/bookings', [ProfessionalBookingsController::class, 'index']);
            Route::post('/bookings/update-status', [ProfessionalBookingsController::class, 'updateStatus'])
                ->middleware('throttle:30,1');
            Route::get('/bookings/{booking}', [ProfessionalBookingsController::class, 'show'])
                ->whereNumber('booking');
            Route::get('/bookings/{booking}/questionnaire', [ProfessionalBookingsController::class, 'questionnaire'])
                ->whereNumber('booking');
            Route::post('/bookings/{booking}/documents', [ProfessionalBookingsController::class, 'uploadDocument'])
                ->whereNumber('booking')
                ->middleware('throttle:20,1');
            Route::get('/bookings/{booking}/documents/professional', [ProfessionalBookingsController::class, 'downloadProfessionalDocument'])
                ->whereNumber('booking');
            Route::get('/bookings/{booking}/documents/customer/{index}', [ProfessionalBookingsController::class, 'downloadCustomerDocument'])
                ->whereNumber('booking')
                ->whereNumber('index');
            Route::get('/additional-services', [ProfessionalAdditionalServicesController::class, 'index']);
            Route::get('/additional-services/create-options', [ProfessionalAdditionalServicesController::class, 'createOptions']);
            Route::get('/additional-services/quote', [ProfessionalAdditionalServicesController::class, 'quote']);
            Route::get('/additional-services/bookings', [ProfessionalAdditionalServicesController::class, 'bookings']);
            Route::post('/additional-services', [ProfessionalAdditionalServicesController::class, 'store'])
                ->middleware('throttle:20,1');
            Route::get('/additional-services/{service}', [ProfessionalAdditionalServicesController::class, 'show'])
                ->whereNumber('service');
            Route::post('/additional-services/{service}/respond-negotiation', [ProfessionalAdditionalServicesController::class, 'respondNegotiation'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::post('/additional-services/{service}/update-price', [ProfessionalAdditionalServicesController::class, 'updatePrice'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::post('/additional-services/{service}/set-delivery-date', [ProfessionalAdditionalServicesController::class, 'setDeliveryDate'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::post('/additional-services/{service}/update-delivery-date', [ProfessionalAdditionalServicesController::class, 'updateDeliveryDate'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::post('/additional-services/{service}/start-consultation', [ProfessionalAdditionalServicesController::class, 'startConsultation'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::post('/additional-services/{service}/mark-completed', [ProfessionalAdditionalServicesController::class, 'markCompleted'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::post('/additional-services/{service}/complete-consultation', [ProfessionalAdditionalServicesController::class, 'completeConsultation'])
                ->whereNumber('service')
                ->middleware('throttle:20,1');
            Route::get('/additional-services/{service}/invoice/pdf', [ProfessionalAdditionalServicesController::class, 'invoicePdf'])
                ->whereNumber('service');
            Route::get('/events', [ProfessionalEventsController::class, 'index']);
            Route::post('/events', [ProfessionalEventsController::class, 'store'])
                ->middleware('throttle:20,1');
            Route::get('/events/details', [ProfessionalEventsController::class, 'detailsIndex']);
            Route::get('/events/details/options', [ProfessionalEventsController::class, 'detailsOptions']);
            Route::post('/events/details', [ProfessionalEventsController::class, 'detailsStore'])
                ->middleware('throttle:20,1');
            Route::get('/events/details/{detail}', [ProfessionalEventsController::class, 'detailsShow'])
                ->whereNumber('detail');
            Route::post('/events/details/{detail}', [ProfessionalEventsController::class, 'detailsUpdate'])
                ->whereNumber('detail')
                ->middleware('throttle:20,1');
            Route::put('/events/details/{detail}', [ProfessionalEventsController::class, 'detailsUpdate'])
                ->whereNumber('detail')
                ->middleware('throttle:20,1');
            Route::delete('/events/details/{detail}', [ProfessionalEventsController::class, 'detailsDestroy'])
                ->whereNumber('detail');
            Route::get('/event-bookings', [ProfessionalEventsController::class, 'bookingsIndex']);
            Route::get('/event-bookings/{booking}', [ProfessionalEventsController::class, 'bookingsShow'])
                ->whereNumber('booking');
            Route::post('/event-bookings/{booking}/status', [ProfessionalEventsController::class, 'bookingsUpdate'])
                ->whereNumber('booking')
                ->middleware('throttle:20,1');
            Route::get('/events/{event}', [ProfessionalEventsController::class, 'show'])
                ->whereNumber('event');
            Route::post('/events/{event}', [ProfessionalEventsController::class, 'update'])
                ->whereNumber('event')
                ->middleware('throttle:20,1');
            Route::put('/events/{event}', [ProfessionalEventsController::class, 'update'])
                ->whereNumber('event')
                ->middleware('throttle:20,1');
            Route::delete('/events/{event}', [ProfessionalEventsController::class, 'destroy'])
                ->whereNumber('event');
            Route::get('/reviews', [ProfessionalReviewsController::class, 'index']);
            Route::get('/reviews/{review}', [ProfessionalReviewsController::class, 'show'])
                ->whereNumber('review');
            Route::get('/earnings', [ProfessionalBillingController::class, 'earnings']);
            Route::get('/billing', [ProfessionalBillingController::class, 'index']);
            Route::get('/billing/{booking}', [ProfessionalBillingController::class, 'show'])
                ->whereNumber('booking');
            Route::get('/billing/{booking}/invoice', [ProfessionalBillingController::class, 'invoicePdf'])
                ->whereNumber('booking')
                ->middleware('throttle:20,1');
            Route::get('/billing/{booking}/customer-invoice', [ProfessionalBillingController::class, 'customerInvoicePdf'])
                ->whereNumber('booking')
                ->middleware('throttle:20,1');
            Route::get('/plans', [ProfessionalPlansController::class, 'index']);
            Route::get('/plans/current', [ProfessionalPlansController::class, 'current']);
            Route::post('/plans/verify', [ProfessionalPlansController::class, 'verify'])
                ->middleware('throttle:20,1');
            Route::get('/plans/purchases/{purchase}', [ProfessionalPlansController::class, 'purchase'])
                ->whereNumber('purchase');
            Route::post('/plans/purchases/{purchase}/failed', [ProfessionalPlansController::class, 'fail'])
                ->whereNumber('purchase')
                ->middleware('throttle:20,1');
            Route::get('/plans/{plan}', [ProfessionalPlansController::class, 'show'])
                ->whereNumber('plan');
            Route::post('/plans/{plan}/orders', [ProfessionalPlansController::class, 'createOrder'])
                ->whereNumber('plan')
                ->middleware('throttle:10,1');
            Route::post('/plans/{plan}/manual', [ProfessionalPlansController::class, 'manual'])
                ->whereNumber('plan')
                ->middleware('throttle:10,1');
            Route::get('/chats/unread', [ProfessionalChatsController::class, 'unread']);
            Route::get('/chats/bookings', [ProfessionalChatsController::class, 'bookingIndex']);
            Route::get('/chats/bookings/{booking}', [ProfessionalChatsController::class, 'bookingMessages'])
                ->whereNumber('booking');
            Route::post('/chats/bookings/{booking}', [ProfessionalChatsController::class, 'bookingSend'])
                ->whereNumber('booking')
                ->middleware('throttle:30,1');
            Route::get('/chats/bookings/{booking}/messages/{message}/attachment', [ProfessionalChatsController::class, 'bookingDownload'])
                ->whereNumber('booking')
                ->whereNumber('message');
            Route::get('/chats/admin', [ProfessionalChatsController::class, 'adminShow']);
            Route::post('/chats/admin', [ProfessionalChatsController::class, 'adminSend'])
                ->middleware('throttle:30,1');
            Route::get('/chats/admin/attachments/{attachment}', [ProfessionalChatsController::class, 'adminDownload'])
                ->whereNumber('attachment');
            Route::get('/notifications', [ProfessionalDashboardController::class, 'notificationsIndex']);
            Route::post('/notifications/{notificationId}/read', [ProfessionalDashboardController::class, 'markNotificationRead'])
                ->where('notificationId', '[0-9a-fA-F-]{36}');
        });
    });
});
