<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

// Admin Controllers
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\HowworksController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\AboutBannerController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\MCQController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\CurrencyController;

// Auth Controllers
use App\Http\Controllers\Auth\AdminLoginController;

// Frontend Controllers
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\LoginController;
use App\Http\Controllers\Frontend\CustomerSignupController;
use App\Http\Controllers\Frontend\ReferralLandingController;
use App\Http\Controllers\Frontend\ReferAndEarnController;
use App\Http\Controllers\Frontend\TermsAcceptanceController;
use App\Http\Controllers\Frontend\EventController;
use App\Http\Controllers\Frontend\ServiceController;
use App\Http\Controllers\Frontend\SearchController;

// Customer & Professional
use App\Http\Controllers\Customer\UpcomingAppointmentController;
use App\Http\Controllers\Customer\CustomerBookingController;
use App\Http\Controllers\Professional\ProfessionalController;
use App\Http\Controllers\Professional\BillingController;
use App\Http\Controllers\OnboardingController;

// Models
use App\Models\AboutUs;
use App\Models\Whychoose;
use App\Models\AboutBanner;
use App\Models\AboutExperience;
use App\Models\AboutHowWeWork;
use App\Models\AboutFAQ;
use App\Models\Contactbanner;
use App\Models\ContactDetail;
use App\Models\BlogBanner;
use App\Models\BlogPost;
use App\Models\Blog;
use App\Models\Professional;
use App\Models\Service;
use App\Models\AllEvent;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\ContactFormController;
use App\Http\Controllers\Customer\BookingController;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Operational seeding is CLI-only: php artisan db:seed --class=PlansSeeder
// The former GET /run-plans-seeder HTTP shortcut was removed (Phase 1 security).

Route::get('/csrf-token', function () {
    return response()->json(['csrf_token' => csrf_token()]);
});

// Legacy Razorpay webhook — retain for historical reconciliation only.
Route::post('/webhooks/razorpay', \App\Http\Controllers\Webhooks\RazorpayWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.razorpay');

Route::post('/webhooks/cashfree', \App\Http\Controllers\Webhooks\CashfreeWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.cashfree');

// Route to check login status (no authentication required)
Route::post('/check-login', [BookingController::class, 'checkLogin'])->name('check.login');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('categories', [\App\Http\Controllers\Frontend\CategoryController::class, 'index'])->name('categories.index');
Route::get('categories/{category}', [\App\Http\Controllers\Frontend\CategoryController::class, 'show'])
    ->where('category', '[a-z0-9\-]+')
    ->name('categories.show');
// Preserve Explore bookmarks: redirect to All Categories / category detail.
Route::get('gridlisting', [\App\Http\Controllers\Frontend\CategoryController::class, 'legacyExploreRedirect'])->name('gridlisting');
// Retired search/discovery page: send old /explore bookmarks to All Categories.
Route::get('explore', fn () => redirect()->route('categories.index', [], 301))->name('explore');
Route::get('tools/mood/history', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'history'])->name('tools.psychology.mood.history');
Route::get('tools/mood/finish', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'finish'])->name('tools.psychology.mood.finish');
Route::get('tools/mood/complete/{checkin}', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'saved'])
    ->whereUuid('checkin')
    ->name('tools.psychology.mood.complete');
Route::get('tools/mood/reflection', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'reflection'])->name('tools.psychology.mood.reflection');
Route::post('tools/mood/reflection', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'storeReflection'])->name('tools.psychology.mood.reflection.store');
Route::get('tools/mood/emotions', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'emotions'])->name('tools.psychology.mood.emotions');
Route::post('tools/mood/emotions', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'storeEmotions'])->name('tools.psychology.mood.emotions.store');
Route::get('tools/mood', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'create'])->name('tools.psychology.mood');
Route::post('tools/mood', [\App\Http\Controllers\Frontend\MoodCheckinController::class, 'store'])->name('tools.psychology.mood.store');
Route::redirect('tools/psychology/mood/history', '/tools/mood/history', 301);
Route::redirect('tools/psychology/mood/finish', '/tools/mood/finish', 301);
Route::redirect('tools/psychology/mood/complete/{checkin}', '/tools/mood/complete/{checkin}', 301);
Route::redirect('tools/psychology/mood/reflection', '/tools/mood/reflection', 301);
Route::redirect('tools/psychology/mood/emotions', '/tools/mood/emotions', 301);
Route::redirect('tools/psychology/mood', '/tools/mood', 301)->name('legacy.tools.psychology.mood');
Route::get('tools/gratitude/finish', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'finish'])->name('tools.psychology.gratitude.finish');
Route::get('tools/gratitude/complete/{entry}', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'saved'])
    ->whereUuid('entry')
    ->name('tools.psychology.gratitude.complete');
Route::get('tools/gratitude/download', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'download'])
    ->name('tools.psychology.gratitude.download');
Route::get('tools/gratitude/history/all', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'historyAll'])
    ->name('tools.psychology.gratitude.history.all');
Route::get('tools/gratitude/history', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'history'])->name('tools.psychology.gratitude.history');
Route::get('tools/gratitude/entries/{entry}/edit', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'edit'])
    ->whereNumber('entry')
    ->name('tools.psychology.gratitude.edit');
Route::put('tools/gratitude/entries/{entry}', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'update'])
    ->whereNumber('entry')
    ->name('tools.psychology.gratitude.update');
Route::delete('tools/gratitude/entries/{entry}', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'destroy'])
    ->whereNumber('entry')
    ->name('tools.psychology.gratitude.destroy');
Route::get('tools/gratitude/entries/{entry}', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'show'])
    ->whereNumber('entry')
    ->name('tools.psychology.gratitude.show');
Route::get('tools/gratitude', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'create'])->name('tools.psychology.gratitude');
Route::post('tools/gratitude', [\App\Http\Controllers\Frontend\GratitudeJournalController::class, 'store'])->name('tools.psychology.gratitude.store');
Route::redirect('tools/psychology/gratitude', '/tools/gratitude', 301)->name('legacy.tools.psychology.gratitude');
Route::get('tools/journal/finish', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'finish'])->name('tools.psychology.journal.finish');
Route::get('tools/journal/history', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'history'])->name('tools.psychology.journal.history');
Route::get('tools/journal/entries/{entry}/edit', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'edit'])
    ->whereNumber('entry')
    ->name('tools.psychology.journal.edit');
Route::put('tools/journal/entries/{entry}', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'update'])
    ->whereNumber('entry')
    ->name('tools.psychology.journal.update');
Route::delete('tools/journal/entries/{entry}', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'destroy'])
    ->whereNumber('entry')
    ->name('tools.psychology.journal.destroy');
Route::get('tools/journal/entries/{entry}', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'show'])
    ->whereNumber('entry')
    ->name('tools.psychology.journal.show');
Route::get('tools/journal', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'create'])->name('tools.psychology.journal');
Route::post('tools/journal', [\App\Http\Controllers\Frontend\DigitalJournalController::class, 'store'])->name('tools.psychology.journal.store');
Route::redirect('tools/psychology/journal/finish', '/tools/journal/finish', 301);
Route::redirect('tools/psychology/journal/history', '/tools/journal/history', 301);
Route::redirect('tools/psychology/journal/entries/{entry}/edit', '/tools/journal/entries/{entry}/edit', 301);
Route::redirect('tools/psychology/journal/entries/{entry}', '/tools/journal/entries/{entry}', 301);
Route::redirect('tools/psychology/journal', '/tools/journal', 301)->name('legacy.tools.psychology.journal');
Route::get('tools/psychology', [HomeController::class, 'psychology'])->name('tools.psychology');
Route::get('tools/guided-meditations', [\App\Http\Controllers\Frontend\GuidedMeditationsController::class, 'create'])->name('tools.guided-meditations');
Route::post('tools/guided-meditations/sessions', [\App\Http\Controllers\Frontend\GuidedMeditationsController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('tools.guided-meditations.sessions.store');
Route::delete('tools/guided-meditations/sessions/{session}', [\App\Http\Controllers\Frontend\GuidedMeditationsController::class, 'destroy'])
    ->whereNumber('session')
    ->name('tools.guided-meditations.sessions.destroy');

Route::get('tools/nutrition/search', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'search'])->name('tools.nutrition.search');
Route::get('tools/nutrition/foods/{food}/portion', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'portion'])->name('tools.nutrition.portion');
Route::post('tools/nutrition/entries', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'storeEntry'])->middleware('throttle:60,1')->name('tools.nutrition.entries.store');
Route::put('tools/nutrition/entries/{entry}', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'updateEntry'])->name('tools.nutrition.entries.update');
Route::delete('tools/nutrition/entries/{entry}', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'destroyEntry'])->name('tools.nutrition.entries.destroy');
Route::get('tools/nutrition/meal', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'meal'])->name('tools.nutrition.meal');
Route::get('tools/nutrition/insights', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'insights'])->name('tools.nutrition.insights');
Route::get('tools/nutrition/goals', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'goalsForm'])->name('tools.nutrition.goals');
Route::post('tools/nutrition/goals', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'updateGoals'])->middleware('throttle:30,1')->name('tools.nutrition.goals.update');
Route::post('tools/nutrition/profile/pending', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'stashPendingProfile'])->middleware('throttle:30,1')->name('tools.nutrition.profile.pending');

Route::prefix('tools/nutrition/api')->name('tools.nutrition.api.')->group(function () {
    Route::get('search', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'search'])->name('search');
    Route::get('ideas', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'ideas'])->name('ideas');
    Route::get('frequent', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'frequent'])->name('frequent');
    Route::get('brands', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'brands'])->name('brands');
    Route::get('foods/{food}', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'showFood'])->name('foods.show');
    Route::post('portion', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'portion'])->middleware('throttle:120,1')->name('portion');
    Route::get('packs', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'packsIndex'])->name('packs.index');
    Route::post('packs', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'packsStore'])->middleware('throttle:30,1')->name('packs.store');
    Route::delete('packs/{pack}', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'packsDestroy'])->name('packs.destroy');
    Route::post('add-food', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'addFood'])->middleware('throttle:60,1')->name('add-food');
    Route::get('day', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'day'])->name('day');
    Route::get('history', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'history'])->name('history');
    Route::post('save-day', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'saveDay'])->middleware('throttle:30,1')->name('save-day');
    Route::post('clear-day', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'clearDay'])->middleware('throttle:30,1')->name('clear-day');
    Route::post('delete-day', [\App\Http\Controllers\Frontend\NutritionCatalogueController::class, 'deleteDay'])->middleware('throttle:30,1')->name('delete-day');
});

Route::get('tools/nutrition', [\App\Http\Controllers\Frontend\NutritionTrackerController::class, 'dashboard'])->name('tools.nutrition');

Route::get('tools/weight-journey/goal', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'goalForm'])->name('tools.weight-journey.goal');

Route::post('tools/weight-journey/goal', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'saveGoal'])->middleware('throttle:30,1')->name('tools.weight-journey.goal.store');
Route::post('tools/weight-journey/goal/archive', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'archiveGoal'])->name('tools.weight-journey.goal.archive');
Route::get('tools/weight-journey/log', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'logForm'])->name('tools.weight-journey.log');
Route::post('tools/weight-journey/measurements', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'storeMeasurement'])->middleware('throttle:60,1')->name('tools.weight-journey.measurements.store');
Route::put('tools/weight-journey/measurements/{measurement}', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'updateMeasurement'])->name('tools.weight-journey.measurements.update');
Route::delete('tools/weight-journey/measurements/{measurement}', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'destroyMeasurement'])->name('tools.weight-journey.measurements.destroy');
Route::get('tools/weight-journey/progress', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'progress'])->name('tools.weight-journey.progress');
Route::get('tools/weight-journey', [\App\Http\Controllers\Frontend\WeightJourneyController::class, 'journey'])->name('tools.weight-journey');

Route::get('tools/water-intake/today', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'today'])->name('tools.water-intake.today');
Route::get('tools/water-intake/week', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'week'])->name('tools.water-intake.week');
Route::get('tools/water-intake/goal', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'editGoal'])->name('tools.water-intake.goal');
Route::post('tools/water-intake/goal', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'updateGoal'])->name('tools.water-intake.goal.update');
Route::post('tools/water-intake/entries', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'store'])->middleware('throttle:60,1')->name('tools.water-intake.store');
Route::put('tools/water-intake/entries/{entry}', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'update'])->name('tools.water-intake.entries.update');
Route::delete('tools/water-intake/entries/{entry}', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'destroy'])->name('tools.water-intake.entries.destroy');
Route::get('tools/water-intake', [\App\Http\Controllers\Frontend\WaterIntakeController::class, 'dashboard'])->name('tools.water-intake');

Route::get('tools/pfm', [\App\Http\Controllers\Frontend\PfmToolController::class, 'hub'])->name('tools.pfm');

foreach ([
    'monthly-money-planner' => 'money-planner',
    'net-worth-calculator' => 'net-worth',
    'emergency-fund-calculator' => 'emergency-fund',
    'financial-goal-calculator' => 'financial-goal',
    'debt-emi-calculator' => 'debt-emi',
    'retirement-calculator' => 'retirement',
    'inflation-calculator' => 'inflation',
    'savings-investment-calculator' => 'savings-investment',
] as $pfmToolKey => $pfmRouteKey) {
    $pfmPrefix = 'tools/'.$pfmRouteKey;
    $legacyPfmPrefix = 'tools/pfm/'.$pfmRouteKey;
    $pfmName = 'tools.pfm.'.$pfmRouteKey;
    Route::get($pfmPrefix.'/history', [\App\Http\Controllers\Frontend\PfmToolController::class, 'history'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.history');
    Route::get($pfmPrefix.'/history/{calculation}', [\App\Http\Controllers\Frontend\PfmToolController::class, 'show'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.history.show');
    Route::delete($pfmPrefix.'/history/{calculation}', [\App\Http\Controllers\Frontend\PfmToolController::class, 'destroy'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.history.destroy');
    Route::get($pfmPrefix.'/continue/{calculation}', [\App\Http\Controllers\Frontend\PfmToolController::class, 'continueSaved'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.continue');
    Route::get($pfmPrefix.'/finish', [\App\Http\Controllers\Frontend\PfmToolController::class, 'finish'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.finish');
    Route::post($pfmPrefix.'/save', [\App\Http\Controllers\Frontend\PfmToolController::class, 'save'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.save');
    Route::post($pfmPrefix.'/save-result', [\App\Http\Controllers\Frontend\PfmToolController::class, 'saveResult'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.save-result');
    Route::post($pfmPrefix.'/recalculate', [\App\Http\Controllers\Frontend\PfmToolController::class, 'recalculate'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.recalculate');
    Route::post($pfmPrefix.'/new-test', [\App\Http\Controllers\Frontend\PfmToolController::class, 'newTest'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.new-test');
    Route::post($pfmPrefix.'/cancel-edit', [\App\Http\Controllers\Frontend\PfmToolController::class, 'cancelEdit'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.cancel-edit');
    Route::get($pfmPrefix.'/results', [\App\Http\Controllers\Frontend\PfmToolController::class, 'results'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.results');
    Route::post($pfmPrefix.'/calculate', [\App\Http\Controllers\Frontend\PfmToolController::class, 'calculate'])->defaults('toolKey', $pfmToolKey)->name($pfmName.'.calculate');
    Route::get($pfmPrefix, [\App\Http\Controllers\Frontend\PfmToolController::class, 'create'])->defaults('toolKey', $pfmToolKey)->name($pfmName);

    Route::redirect($legacyPfmPrefix.'/history/{calculation}', '/'.$pfmPrefix.'/history/{calculation}', 301);
    Route::redirect($legacyPfmPrefix.'/continue/{calculation}', '/'.$pfmPrefix.'/continue/{calculation}', 301);
    Route::redirect($legacyPfmPrefix.'/finish', '/'.$pfmPrefix.'/finish', 301);
    Route::redirect($legacyPfmPrefix.'/save', '/'.$pfmPrefix.'/save', 301);
    Route::redirect($legacyPfmPrefix.'/save-result', '/'.$pfmPrefix.'/save-result', 301);
    Route::redirect($legacyPfmPrefix.'/recalculate', '/'.$pfmPrefix.'/recalculate', 301);
    Route::redirect($legacyPfmPrefix.'/new-test', '/'.$pfmPrefix.'/new-test', 301);
    Route::redirect($legacyPfmPrefix.'/cancel-edit', '/'.$pfmPrefix.'/cancel-edit', 301);
    Route::redirect($legacyPfmPrefix.'/results', '/'.$pfmPrefix.'/results', 301);
    Route::redirect($legacyPfmPrefix.'/calculate', '/'.$pfmPrefix.'/calculate', 301);
    Route::redirect($legacyPfmPrefix.'/history', '/'.$pfmPrefix.'/history', 301);
    Route::redirect($legacyPfmPrefix, '/'.$pfmPrefix, 301);
}

Route::redirect('tools/ps', '/tools', 301)->name('tools.ps');

foreach ([
    'parenting-stress-check' => 'stress-check',
    'child-routine-planner' => 'routine-planner',
    'parent-child-conversation-guide' => 'conversation-guide',
    'daily-mindfulness-calm' => 'mindfulness',
    'purpose-values-finder' => 'values-finder',
] as $psToolKey => $psRouteKey) {
    $psPrefix = 'tools/'.$psRouteKey;
    $legacyPsPrefix = 'tools/ps/'.$psRouteKey;
    $psName = 'tools.ps.'.$psRouteKey;
    if ($psToolKey === 'parenting-stress-check') {
        Route::post($psPrefix.'/save-result', [\App\Http\Controllers\Frontend\PsToolController::class, 'saveResult'])->defaults('toolKey', $psToolKey)->name($psName.'.save-result');
    }
    Route::get($psPrefix.'/history', [\App\Http\Controllers\Frontend\PsToolController::class, 'history'])->defaults('toolKey', $psToolKey)->name($psName.'.history');
    Route::get($psPrefix.'/history/{result}', [\App\Http\Controllers\Frontend\PsToolController::class, 'show'])->defaults('toolKey', $psToolKey)->name($psName.'.history.show');
    Route::delete($psPrefix.'/history/{result}', [\App\Http\Controllers\Frontend\PsToolController::class, 'destroy'])->defaults('toolKey', $psToolKey)->name($psName.'.history.destroy');
    Route::get($psPrefix.'/continue/{result}', [\App\Http\Controllers\Frontend\PsToolController::class, 'continueSaved'])->defaults('toolKey', $psToolKey)->name($psName.'.continue');
    Route::get($psPrefix.'/finish', [\App\Http\Controllers\Frontend\PsToolController::class, 'finish'])->defaults('toolKey', $psToolKey)->name($psName.'.finish');
    Route::post($psPrefix.'/save', [\App\Http\Controllers\Frontend\PsToolController::class, 'save'])->defaults('toolKey', $psToolKey)->name($psName.'.save');
    Route::post($psPrefix.'/recalculate', [\App\Http\Controllers\Frontend\PsToolController::class, 'recalculate'])->defaults('toolKey', $psToolKey)->name($psName.'.recalculate');
    Route::post($psPrefix.'/update-schedule', [\App\Http\Controllers\Frontend\PsToolController::class, 'updateSchedule'])->defaults('toolKey', $psToolKey)->name($psName.'.update-schedule');
    Route::post($psPrefix.'/plans', [\App\Http\Controllers\Frontend\PsToolController::class, 'updatePlans'])->defaults('toolKey', $psToolKey)->name($psName.'.plans');
    Route::post($psPrefix.'/history/{result}/plans', [\App\Http\Controllers\Frontend\PsToolController::class, 'updatePlans'])->defaults('toolKey', $psToolKey)->name($psName.'.history.plans');
    Route::post($psPrefix.'/session-progress', [\App\Http\Controllers\Frontend\PsToolController::class, 'sessionProgress'])->defaults('toolKey', $psToolKey)->name($psName.'.session-progress');
    Route::get($psPrefix.'/results', [\App\Http\Controllers\Frontend\PsToolController::class, 'results'])->defaults('toolKey', $psToolKey)->name($psName.'.results');
    Route::post($psPrefix.'/calculate', [\App\Http\Controllers\Frontend\PsToolController::class, 'calculate'])->defaults('toolKey', $psToolKey)->name($psName.'.calculate');
    Route::get($psPrefix, [\App\Http\Controllers\Frontend\PsToolController::class, 'create'])->defaults('toolKey', $psToolKey)->name($psName);

    Route::redirect($legacyPsPrefix.'/history/{result}', '/'.$psPrefix.'/history/{result}', 301);
    if ($psToolKey === 'parenting-stress-check') {
        Route::redirect($legacyPsPrefix.'/save-result', '/'.$psPrefix.'/save-result', 301);
    }
    Route::redirect($legacyPsPrefix.'/continue/{result}', '/'.$psPrefix.'/continue/{result}', 301);
    Route::redirect($legacyPsPrefix.'/history/{result}/plans', '/'.$psPrefix.'/history/{result}/plans', 301);
    Route::redirect($legacyPsPrefix.'/finish', '/'.$psPrefix.'/finish', 301);
    Route::redirect($legacyPsPrefix.'/save', '/'.$psPrefix.'/save', 301);
    Route::redirect($legacyPsPrefix.'/recalculate', '/'.$psPrefix.'/recalculate', 301);
    Route::redirect($legacyPsPrefix.'/update-schedule', '/'.$psPrefix.'/update-schedule', 301);
    Route::redirect($legacyPsPrefix.'/plans', '/'.$psPrefix.'/plans', 301);
    Route::redirect($legacyPsPrefix.'/session-progress', '/'.$psPrefix.'/session-progress', 301);
    Route::redirect($legacyPsPrefix.'/results', '/'.$psPrefix.'/results', 301);
    Route::redirect($legacyPsPrefix.'/calculate', '/'.$psPrefix.'/calculate', 301);
    Route::redirect($legacyPsPrefix.'/history', '/'.$psPrefix.'/history', 301);
    Route::redirect($legacyPsPrefix, '/'.$psPrefix, 301);
}

Route::get('tools/bmi-bmr/history', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'history'])->name('tools.bmi-bmr.history');
Route::get('tools/bmi-bmr/history/{calculation}', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'show'])->name('tools.bmi-bmr.history.show');
Route::get('tools/bmi-bmr/history/{calculation}/edit', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'edit'])->name('tools.bmi-bmr.history.edit');
Route::delete('tools/bmi-bmr/history/{calculation}', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'destroy'])->name('tools.bmi-bmr.history.destroy');
Route::get('tools/bmi-bmr/finish', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'finish'])->name('tools.bmi-bmr.finish');
Route::post('tools/bmi-bmr/save', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'save'])->name('tools.bmi-bmr.save');
Route::post('tools/bmi-bmr/recalculate', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'recalculate'])->name('tools.bmi-bmr.recalculate');
Route::get('tools/bmi-bmr/guidance', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'guidance'])->name('tools.bmi-bmr.guidance');
Route::get('tools/bmi-bmr/understand', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'understand'])->name('tools.bmi-bmr.understand');
Route::get('tools/bmi-bmr/results', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'results'])->name('tools.bmi-bmr.results');
Route::post('tools/bmi-bmr/calculate', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'calculate'])->name('tools.bmi-bmr.calculate');
Route::get('tools/bmi-bmr', [\App\Http\Controllers\Frontend\BmiBmrController::class, 'create'])->name('tools.bmi-bmr');

Route::get('tools/skills-strengths/history', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'history'])->name('tools.skills-strengths.history');
Route::get('tools/skills-strengths/finish', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'finish'])->name('tools.skills-strengths.finish');
Route::get('tools/skills-strengths/result/{attempt}', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'result'])->name('tools.skills-strengths.result');
Route::delete('tools/skills-strengths/result/{attempt}', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'destroy'])->name('tools.skills-strengths.destroy');
Route::post('tools/skills-strengths/retake', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'retake'])->name('tools.skills-strengths.retake');
Route::post('tools/skills-strengths/save', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'save'])->name('tools.skills-strengths.save');
Route::get('tools/skills-strengths/profile', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'profile'])->name('tools.skills-strengths.profile');
Route::get('tools/skills-strengths/intro', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'intro'])->name('tools.skills-strengths.intro');
Route::post('tools/skills-strengths/intro', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'storeIntro'])->name('tools.skills-strengths.intro.store');
Route::get('tools/skills-strengths/category/{category}', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'category'])->name('tools.skills-strengths.category');
Route::post('tools/skills-strengths/category/{category}', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'storeCategory'])->name('tools.skills-strengths.category.store');
Route::post('tools/skills-strengths/start', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'start'])->name('tools.skills-strengths.start');
Route::get('tools/skills-strengths', [\App\Http\Controllers\Frontend\SkillsStrengthsController::class, 'welcome'])->name('tools.skills-strengths');

Route::get('tools/career-interest/history', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'history'])->name('tools.career-interest.history');
Route::get('tools/career-interest/finish', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'finish'])->name('tools.career-interest.finish');
Route::get('tools/career-interest/result/{attempt}', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'result'])->name('tools.career-interest.result');
Route::delete('tools/career-interest/result/{attempt}', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'destroy'])->name('tools.career-interest.destroy');
Route::post('tools/career-interest/retake', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'retake'])->name('tools.career-interest.retake');
Route::post('tools/career-interest/save', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'save'])->name('tools.career-interest.save');
Route::get('tools/career-interest/suggestions', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'suggestions'])->name('tools.career-interest.suggestions');
Route::get('tools/career-interest/profile', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'profile'])->name('tools.career-interest.profile');
Route::get('tools/career-interest/about', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'about'])->name('tools.career-interest.about');
Route::post('tools/career-interest/about', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'storeAbout'])->name('tools.career-interest.about.store');
Route::get('tools/career-interest/category/{category}', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'category'])->name('tools.career-interest.category');
Route::post('tools/career-interest/category/{category}', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'storeCategory'])->name('tools.career-interest.category.store');
Route::post('tools/career-interest/start', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'start'])->name('tools.career-interest.start');
Route::get('tools/career-interest', [\App\Http\Controllers\Frontend\CareerInterestController::class, 'welcome'])->name('tools.career-interest');

// Tarot Reflection (Phase 2B) — auth required; unpublished in catalogue until Phase 2C/publish.
Route::middleware(['auth:user', 'terms.accepted'])->prefix('tools/tarot')->name('tools.tarot.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'intro'])->name('intro');
    Route::post('/start', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'start'])
        ->middleware('throttle:30,1')
        ->name('start');
    Route::get('/category', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'category'])->name('category');
    Route::post('/category', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'storeCategory'])
        ->middleware('throttle:60,1')
        ->name('category.store');
    Route::get('/question', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'question'])->name('question');
    Route::post('/question', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'storeQuestion'])
        ->middleware('throttle:60,1')
        ->name('question.store');
    Route::get('/spread', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'spread'])->name('spread');
    Route::post('/spread', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'storeSpread'])
        ->middleware('throttle:60,1')
        ->name('spread.store');
    Route::get('/draw', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'draw'])->name('draw');
    Route::post('/draw', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'pick'])
        ->middleware('throttle:60,1')
        ->name('draw.pick');
    Route::get('/reveal', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'reveal'])->name('reveal');
    Route::get('/reading', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'reading'])->name('reading');
    Route::post('/save', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'save'])
        ->middleware('throttle:30,1')
        ->name('save');
    Route::get('/library', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'library'])->name('library');
    Route::get('/history', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'history'])->name('history');
    Route::get('/history/{reading}', [\App\Http\Controllers\Frontend\TarotReflectionController::class, 'show'])
        ->whereNumber('reading')
        ->name('history.show');
});

Route::get('tools', [HomeController::class, 'tools'])->name('tools.index');
Route::post('/currency/switch', [CurrencyController::class, 'switch'])->name('currency.switch');

// Professional details page - public viewing but requires auth for booking
Route::get("professionals/details/{id}/{professional_name?}/{sub_service_slug?}", [HomeController::class, 'professionalsDetails'])->name('professionals.details');

// AJAX routes for dynamic filtering
Route::get('/get-sub-services', [HomeController::class, 'getSubServices'])->name('get.sub.services');
Route::get('/get-professional-rates-availability', [HomeController::class, 'getProfessionalRatesAvailability'])->name('get.professional.rates.availability');
Route::get("professionals/details/{id}/{professional_name?}", [HomeController::class, 'professionalsDetails'])->name('professionals.details.simple');
// Removed conflicting duplicate route name to ensure JSON endpoint resolves correctly
// Route::get('professionals/get-rates-by-sub-service', [HomeController::class, 'getProfessionalRatesBySubService'])->name('get.professional.rates.availability');

Route::get('about', function () {
    $about = AboutUs::latest()->first();
    $aboutImage = ($about && $about->image && is_file(public_path('storage/'.$about->image)))
        ? asset('storage/'.$about->image)
        : null;
    $storyImage = is_file(public_path('frontend/assets/img/professionals_photos/about-work-section.jpeg'))
        ? asset('frontend/assets/img/professionals_photos/about-work-section.jpeg')
        : $aboutImage;

    $catalog = app(\App\Services\CategoryCatalog::class);
    $icons = app(\App\Support\CategoryIconResolver::class);
    $activeServices = Service::query()->active()->ordered()->get();
    $activeSlugs = $activeServices->pluck('slug')->filter()->all();
    $normalizeName = static function (?string $name): string {
        $value = strtolower(trim(preg_replace('/\s+/', ' ', (string) $name) ?? ''));

        return rtrim($value, 's');
    };
    $significantTokens = static function (?string $name): array {
        $stop = ['and', 'the', 'for', 'of', 'online', 'best', 'india', 'top'];
        $parts = preg_split('/[^a-z0-9]+/', strtolower((string) $name)) ?: [];

        return array_values(array_filter($parts, static function (string $part) use ($stop): bool {
            return $part !== '' && ! in_array($part, $stop, true) && ! in_array(rtrim($part, 's'), $stop, true);
        }));
    };
    $roleTokens = [
        'astrology' => ['astrologer', 'astrologers'],
        'career-counselling' => ['counsellor', 'counselor', 'counselling', 'counseling'],
        'nutrition' => ['nutritionist', 'nutritionists', 'dietician', 'dieticians', 'dietitian', 'dietitians'],
        'fitness' => ['trainer', 'trainers', 'physical'],
        'business-consulting' => ['counsellor', 'counselor', 'consultant', 'consultants'],
        'tax-matters' => ['tax', 'accounting', 'accountant', 'accountants'],
        'mental-wellness' => ['psychologist', 'psychologists', 'psychology'],
    ];

    $candidates = $activeServices
        ->map(function (Service $service) use ($catalog, $activeSlugs) {
            $slug = (string) ($service->slug ?? '');
            if ($slug === '') {
                return null;
            }

            $canonical = $catalog->canonicalizeSlug($slug) ?? $slug;
            if ($canonical !== $slug && in_array($canonical, $activeSlugs, true)) {
                return null;
            }

            $service->public_slug = $canonical;

            return $service;
        })
        ->filter()
        ->unique(fn (Service $service) => $normalizeName($service->name))
        ->unique(fn (Service $service) => (string) $service->public_slug)
        ->values();

    $homepageByIcon = [];
    foreach ($candidates as $service) {
        if (! $service->show_on_homepage) {
            continue;
        }
        $icon = $icons->resolve((string) $service->slug);
        if ($icon) {
            $homepageByIcon[$icon] = $service;
        }
    }

    $services = $candidates
        ->reject(function (Service $service) use ($homepageByIcon, $icons, $significantTokens, $roleTokens) {
            if ($service->show_on_homepage) {
                return false;
            }

            $icon = $icons->resolve((string) $service->slug);
            $home = $icon ? ($homepageByIcon[$icon] ?? null) : null;
            if (! $home instanceof Service) {
                return false;
            }

            $legacyTokens = $significantTokens($service->name);
            $homeTokens = array_map(static fn (string $token) => rtrim($token, 's'), $significantTokens($home->name));
            $legacyStems = array_map(static fn (string $token) => rtrim($token, 's'), $legacyTokens);
            if (array_intersect($legacyStems, $homeTokens) !== []) {
                return true;
            }

            $roles = $roleTokens[(string) $home->slug] ?? [];

            return array_intersect($legacyTokens, $roles) !== [];
        })
        ->sortBy(fn (Service $service) => [
            $service->show_on_homepage ? 0 : 1,
            (int) $service->display_order,
            strtolower((string) $service->name),
        ])
        ->values();

    $listedProfessionalsQuery = Professional::query();
    app(\App\Support\Experts\ExpertEligibility::class)->constrainPublic($listedProfessionalsQuery);
    $listedProfessionals = $listedProfessionalsQuery->count();

    return view('frontend.sections.about', compact(
        'about',
        'aboutImage',
        'storyImage',
        'services',
        'listedProfessionals'
    ));
})->name('about');
Route::get('/eventlist', function (Request $request) {
    if (! config('yuktione.programmes_enabled')) {
        return redirect()->route('gridlisting');
    }

    return redirect()->route('programmes.index', $request->query(), 301);
})->name('event.list');
Route::get('/programmes', function (Request $request) {
    if (! config('yuktione.programmes_enabled')) {
        return redirect()->route('gridlisting');
    }

    return app(EventController::class)->index($request);
})->name('programmes.index');
Route::get('/allevent/{id}', function ($id) {
    if (! config('yuktione.programmes_enabled')) {
        return redirect()->route('gridlisting');
    }

    return app(EventController::class)->show($id);
})->name('event.details');
Route::get('/programmes/{id}', function ($id) {
    if (! config('yuktione.programmes_enabled')) {
        return redirect()->route('gridlisting');
    }

    return app(EventController::class)->show($id);
})->whereNumber('id')->name('programmes.show');
Route::get('allevent', function () {
    if (! config('yuktione.programmes_enabled')) {
        return redirect()->route('gridlisting');
    }

    return redirect()->route('programmes.index', [], 301);
});

Route::get('/allevents', function () {
    if (! config('yuktione.programmes_enabled')) {
        return redirect()->route('gridlisting');
    }

    return redirect()->route('programmes.index', [], 301);
})->name('allevents');
Route::get('/service/{service:slug}', [ServiceController::class, 'show'])->name('service.show');
Route::get('/service/{service:slug}/questions', [HomeController::class, 'getServiceQuestions'])->name('service.questions');


Route::get('blog', function (Request $request) {
    $blogbanners = BlogBanner::latest()->get();
    $services = Service::latest()->get();
    $latestBlogs = BlogPost::latest()->take(3)->get();
    $categoryCounts = BlogPost::select('category', DB::raw('count(*) as post_count'))
        ->groupBy('category')
        ->get();
    $search = $request->input('search');
    $category = $request->input('category');

    $blogPosts = BlogPost::with('blog')
        ->when($search, function ($query, $search) {
            return $query->where(function ($q) use ($search) {
                $q->whereHas('blog', function ($q) use ($search) {
                    $q->where('title', 'like', '%' . $search . '%');
                })
                    ->orWhere('category', 'like', '%' . $search . '%');
            });
        })
        ->when($category, function ($query, $category) {
            return $query->where('category', $category);
        })
        ->latest()
        ->paginate(9);

    return view('frontend.sections.blog', compact('blogbanners', 'blogPosts', 'services', 'latestBlogs', 'categoryCounts', 'search', 'category'));
})->name('blog.index');
Route::get('/blog-post/{identifier}', function ($identifier) {
    $blogPost = null;

    if (is_numeric($identifier)) {
        // Handle numeric ID
        $blogPost = App\Models\BlogPost::with('blog')->find($identifier);
        if ($blogPost) {
            // Redirect to slug URL for SEO consistency
            $slug = \Illuminate\Support\Str::slug($blogPost->blog->title ?? '');
            if ($slug && $slug !== (string) $identifier) {
                return redirect()->route('blog.show', $slug);
            }
        }
    } else {
        // Handle slug - find by matching slugified title
        $allBlogPosts = App\Models\BlogPost::with('blog')->get();
        foreach ($allBlogPosts as $bp) {
            if (\Illuminate\Support\Str::slug($bp->blog->title ?? '') === $identifier) {
                $blogPost = $bp;
                break;
            }
        }
    }

    // Handle case where blog doesn't exist
    if (!$blogPost) {
        abort(404, 'Blog not found');
    }

    $relatedBlog = DB::table('blogs')->where('id', $blogPost->blog_id)->first();
    $latestBlogs = App\Models\BlogPost::latest()->take(3)->get();
    $categoryCounts = App\Models\BlogPost::select('category', DB::raw('count(*) as post_count'))
        ->groupBy('category')
        ->get();
    $comments = \App\Models\Comment::where('blog_post_id', $blogPost->id)
        ->where('is_approved', true)
        ->latest()
        ->take(4)
        ->get();

    // Fetch latest services
    $services = App\Models\Service::latest()->get();

    return view('frontend.sections.blog-post', compact('blogPost', 'services', 'relatedBlog', 'latestBlogs', 'categoryCounts', 'comments'));
})->name('blog.show');
Route::get('eventdetails', function () {
    return redirect()->route('programmes.index', [], 302);
});
Route::get('interiordesign', function () {
    return view('frontend.sections.interiordesign');
});
Route::get('pshychology', function () {
    return view('frontend.sections.pshychology');
});
Route::get('fitness', function () {
    return view('frontend.sections.fitness-yoga');
});
Route::get('dieticians', function () {
    return view('frontend.sections.dieticians');
});
Route::get('contact', function () {
    $contactbanners = Contactbanner::latest()->get();
    $contactdetails = ContactDetail::latest()->get();
    $services = Service::latest()->get();
    return view('frontend.sections.contact', compact('contactbanners', 'contactdetails', 'services'));
})->name('contact');

Route::get('influencer', function () {
    return view('frontend.sections.influencer');
});
Route::get('stylist', function () {
    // Legacy landing template is missing; send visitors to Explore.
    return redirect()->route('gridlisting');
});
Route::get('job', function () {
    return view('frontend.sections.job');
});
Route::get('career', function () {
    $careers = \App\Models\Career::where('status', 'active')->latest()->get();

    return view('frontend.sections.career', compact('careers'));
})->name('career');
Route::get('job-details/{id}', function ($id) {
    $career = \App\Models\Career::findOrFail($id);
    return view('frontend.sections.job-details', compact('career'));
})->name('job.details');
Route::post('job-application/store', [\App\Http\Controllers\Frontend\JobApplicationController::class, 'store'])->name('job.application.store');
Route::get('astro', function () {
    return view('frontend.sections.astro');
});
Route::get('blog-post', function () {
    return redirect()->route('blog.index');
});

Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
Route::get('register', [LoginController::class, 'showRegisterForm'])->name('register');

// Post-login Terms & Conditions acceptance (authenticated customers only).
Route::middleware(['auth:user'])->group(function () {
    Route::get('terms/accept', [TermsAcceptanceController::class, 'show'])->name('terms.accept.show');
    Route::post('terms/accept', [TermsAcceptanceController::class, 'accept'])
        ->middleware('throttle:10,1')
        ->name('terms.accept');
    Route::post('terms/decline', [TermsAcceptanceController::class, 'decline'])
        ->middleware('throttle:10,1')
        ->name('terms.decline');
});

// Phase 3D — referral deep links (capture only; no points granted).
Route::middleware('throttle:60,1')->group(function () {
    Route::get('r/{code}', [ReferralLandingController::class, 'general'])
        ->where('code', '[A-Za-z0-9]{6,32}')
        ->block(15, 10)
        ->name('referral.landing');
    Route::get('r/{code}/tool/{tool}', [ReferralLandingController::class, 'tool'])
        ->where('code', '[A-Za-z0-9]{6,32}')
        ->where('tool', '[A-Za-z0-9\-]+')
        ->block(15, 10)
        ->name('referral.landing.tool');
    Route::get('r/{code}/expert/{professional}', [ReferralLandingController::class, 'expert'])
        ->where('code', '[A-Za-z0-9]{6,32}')
        ->whereNumber('professional')
        ->block(15, 10)
        ->name('referral.landing.expert');
});

Route::get('refer-and-earn/invitation', [ReferralLandingController::class, 'invitation'])
    ->middleware('throttle:30,1,referral-invitation')->block(15, 10)->name('referral.invitation');
Route::post('refer-and-earn/invitation', [ReferralLandingController::class, 'apply'])
    ->middleware('throttle:10,1,referral-apply')->block(15, 10)->name('referral.apply');

Route::post('login', [LoginController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
Route::middleware('guest:user,professional,admin')->group(function () {
    Route::post('register', [CustomerSignupController::class, 'register'])
        ->middleware('throttle:10,1,customer-signup-verify')->block(30, 10)->name('register.submit');
    Route::post('/register/send-otp', [CustomerSignupController::class, 'sendOtp'])
        ->middleware('throttle:5,1,customer-signup-send')->block(60, 10)->name('register.send-otp');
    Route::post('/register/verify-otp', [CustomerSignupController::class, 'verifyOtp'])
        ->middleware('throttle:10,1,customer-signup-verify')->block(15, 10)->name('register.verify-otp');
    Route::post('/register/save-lead', [LoginController::class, 'saveCustomerLead'])
        ->middleware('throttle:15,1,customer-signup-lead')->block(15, 10)->name('register.save-lead');
    Route::post('/register/create-incomplete', [CustomerSignupController::class, 'createIncompleteUser'])
        ->middleware('throttle:15,1,customer-signup-profile')->block(15, 10)->name('register.create-incomplete');
    Route::post('/register/complete', [CustomerSignupController::class, 'completeRegistration'])
        ->middleware('throttle:10,1,customer-signup-complete')->block(30, 10)->name('register.complete');
});


Route::get('admin/login', [AdminLoginController::class, 'showLoginForm'])->name('admin.login');
Route::post('admin/store', [AdminLoginController::class, 'store'])->name('admin.store');
Route::get('admin/logout', [AdminLoginController::class, 'logout'])->name('admin.logout');


// Route::prefix('admin')->group(function () {
//     Route::get('/about', [AdminAboutPageController::class, 'edit'])->name('admin.about.edit');
//     Route::put('/about', [AdminAboutPageController::class, 'update'])->name('admin.about.update');
// });

Route::post('/submit-questionnaire', [HomeController::class, 'submitQuestionnaire'])->name('submitQuestionnaire');

// Service session save route (no authentication required for sharing)
Route::post('/set-service-session', [HomeController::class, 'setServiceSession'])->name('set.service.session');

// Professionals listing page (no authentication required for viewing)
Route::get("professionals", [HomeController::class, 'professionals'])->name('professionals');

// Onboarding routes (require authentication)
Route::middleware(['auth'])->group(function () {
    Route::get('/onboarding/status', [OnboardingController::class, 'getOnboardingStatus'])->name('onboarding.status');
    Route::post('/onboarding/complete-customer', [OnboardingController::class, 'completeCustomerOnboarding'])->name('onboarding.complete.customer');
    Route::post('/onboarding/complete-professional', [OnboardingController::class, 'completeProfessionalOnboarding'])->name('onboarding.complete.professional');
    Route::post('/onboarding/reset-customer', [OnboardingController::class, 'resetCustomerOnboarding'])->name('onboarding.reset.customer');
    Route::post('/onboarding/reset-professional', [OnboardingController::class, 'resetProfessionalOnboarding'])->name('onboarding.reset.professional');
});

if (app()->environment('local')) {
    Route::middleware([\App\Http\Middleware\RequireMockConsultationGateway::class, 'auth:user', 'terms.accepted'])->group(function () {
        Route::post('/booking/mock/save-draft', [CustomerBookingController::class, 'saveMockBookingDraft'])
            ->name('user.booking.mock.save-draft');
        Route::get('/booking/mock/{intent}', [CustomerBookingController::class, 'showMockPayment'])
            ->whereUuid('intent')->name('user.booking.mock.show');
        Route::post('/booking/mock/{intent}/{action}', [CustomerBookingController::class, 'resolveMockPayment'])
            ->whereUuid('intent')->whereIn('action', ['success', 'fail', 'cancel'])
            ->middleware('throttle:20,1')->name('user.booking.mock.resolve');
        Route::post('/booking/mock/{intent}/retry', [CustomerBookingController::class, 'retryMockPayment'])
            ->whereUuid('intent')->middleware('throttle:10,1')->name('user.booking.mock.retry');
    });
}

Route::middleware(['auth:user', 'terms.accepted'])->group(function () {
    // Upcoming appointments routes
    Route::get('/upcoming-appointments', [UpcomingAppointmentController::class, 'index'])->name('user.upcoming-appointment.index');
    Route::post('/customer/upload-document', [UpcomingAppointmentController::class, 'uploadDocument'])->name('user.upload-document');
    Route::get('/customer/document-info/{id}', [UpcomingAppointmentController::class, 'getDocumentInfo'])->name('user.document-info');

    // Booking and Payment routes
    Route::post('/booking/initiate-payment', [CustomerBookingController::class, 'initiatePayment'])->name('user.booking.initiate-payment');
    Route::post('/booking/verify-payment', [CustomerBookingController::class, 'verifyPayment'])->name('user.booking.verify-payment');
    Route::post('/booking/cashfree/status', [CustomerBookingController::class, 'cashfreeCheckoutStatus'])
        ->middleware('throttle:60,1')
        ->name('user.booking.cashfree.status');
    Route::get('/booking/cashfree/return', [CustomerBookingController::class, 'cashfreeReturn'])->name('user.booking.cashfree.return');
    Route::get('/booking/payment-review/{order}', [App\Http\Controllers\Customer\PaymentRecoveryController::class, 'show'])->name('user.booking.payment-review');
    Route::post('/booking/payment-review/{order}/approve-slot', [App\Http\Controllers\Customer\PaymentRecoveryController::class, 'approveSlot'])->name('user.booking.payment-review.approve-slot');
    Route::post('/booking/payment-review/{order}/decline-slot', [App\Http\Controllers\Customer\PaymentRecoveryController::class, 'declineSlot'])->name('user.booking.payment-review.decline-slot');
    Route::get('/booking/success', [CustomerBookingController::class, 'success'])->name('user.booking.success');
    Route::get('/event/booking/success', [CustomerBookingController::class, 'eventSuccess'])->name('user.event.booking.success');

    // Customer Billing routes
    Route::get('/customer/billing', [CustomerBookingController::class, 'billing'])->name('user.billing.index');
    Route::get('/customer/billing/download/{id}', [CustomerBookingController::class, 'downloadInvoice'])->name('user.billing.download');

    // New routes for paymentFailed and retryBooking
    Route::post('customer/booking/payment-failed', [CustomerBookingController::class, 'paymentFailed'])->name('user.customer.booking.payment.failed');
    Route::get('customer/booking/retry/{booking_id}', [CustomerBookingController::class, 'retryBooking'])->name('user.customer.booking.retry');

    Route::post('/get-mcq-questions', [CustomerBookingController::class, 'getMCQQuestions'])->name('get.mcq.questions');
    Route::post('/submit-mcq-answers', [CustomerBookingController::class, 'submitMCQAnswers'])->name('user.mcq.submit');

    Route::get('/customer/refer-and-earn', ReferAndEarnController::class)->name('user.refer-and-earn.index');
    Route::get('/customer/refer-and-earn/sharing', [ReferAndEarnController::class, 'sharingPanel'])
        ->middleware('throttle:30,1,referral-sharing')->name('user.refer-and-earn.sharing');

    // Phase 3G/3I — YuktiPoints wallet reads + premium customer UX (no debit / grant / redeem).
    Route::get('/customer/yukti-points', [\App\Http\Controllers\Frontend\YuktiWalletController::class, 'index'])
        ->name('user.yukti-points.index');
    Route::get('/customer/yukti-points/wallet', [\App\Http\Controllers\Frontend\YuktiWalletController::class, 'wallet'])
        ->name('user.yukti-points.wallet');
    Route::get('/customer/yukti-points/activity', [\App\Http\Controllers\Frontend\YuktiWalletController::class, 'activity'])
        ->name('user.yukti-points.activity');
    Route::get('/customer/yukti-points/history', [\App\Http\Controllers\Frontend\YuktiWalletController::class, 'history'])
        ->name('user.yukti-points.history');
    Route::get('/customer/yukti-points/referrals', [\App\Http\Controllers\Frontend\YuktiWalletController::class, 'referrals'])
        ->name('user.yukti-points.referrals');
    Route::get('/customer/yukti-points/weekly', [\App\Http\Controllers\Frontend\YuktiWalletController::class, 'weekly'])
        ->name('user.yukti-points.weekly');
});

Route::middleware(['auth:admin', 'admin.menu'])->group(function () {
    Route::get('/admin/banners', [BannerController::class, 'index'])->name('admin.banner.index');
    Route::post('/admin/banners', [BannerController::class, 'store'])->name('admin.banner.store');
});


Route::middleware(['auth:admin', 'admin.menu'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('homeblog', \App\Http\Controllers\Admin\HomeBlogController::class);
    Route::resource('howworks', \App\Http\Controllers\Admin\HowworksController::class);
    Route::resource('about-banner', AboutBannerController::class);
    Route::get('/mcq-answers', [App\Http\Controllers\Admin\McqAnswerController::class, 'index'])->name('mcq-answers.index');
    Route::get('/contact-forms', [App\Http\Controllers\Admin\ContactFormController::class, 'index'])->name('contact-forms.index');
    Route::get('/contact-forms/export', [App\Http\Controllers\Admin\ContactFormController::class, 'export'])->name('contact-forms.export');
    Route::delete('/contact-forms/{contactForm}', [App\Http\Controllers\Admin\ContactFormController::class, 'destroy'])->name('contact-forms.destroy');
});


Route::middleware(['auth:admin', 'admin.menu'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('aboutus', \App\Http\Controllers\Admin\AboutUsController::class);
});
Route::get('professional/login', [ProfessionalController::class, 'showLoginForm'])->name('professional.login');
Route::post('professional/store', [ProfessionalController::class, 'store'])->middleware('throttle:5,1')->name('professional.store');
Route::get('professional/logout', [ProfessionalController::class, 'logout'])->name('professional.logout');
Route::get('professional/register', [ProfessionalController::class, 'registerForm'])->name('professional.register');
Route::post('professional/register', [ProfessionalController::class, 'register'])->name('professional.register.submit');
Route::get('professional/expert-category-services', [\App\Http\Controllers\Professional\ExpertCategoryOptionsController::class, 'services'])
    ->name('professional.expert-category.services');
Route::get('professional/expert-category-sub-services', [\App\Http\Controllers\Professional\ExpertCategoryOptionsController::class, 'subServices'])
    ->name('professional.expert-category.sub-services');
Route::post('professional/send-otp', [ProfessionalController::class, 'sendOTP'])->name('professional.send.otp');
Route::post('professional/verify-otp', [ProfessionalController::class, 'verifyOTP'])->name('professional.verify.otp');
Route::post('professional/register/save-draft', [ProfessionalController::class, 'saveRegistrationDraft'])->name('professional.register.save-draft');


// Route::get('/get-mcqs/{service_id}', [ServiceController::class, 'getMcqs']);
Route::post('/submit-mcq', [MCQController::class, 'store'])->name('submit.mcq');
Route::get('/get-mcq-questions/{serviceId}', [HomeController::class, 'getServiceQuestions']);
// Customer password recovery (email-based). Single canonical route set.
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showForgotForm'])
        ->name('forgot.form');
    Route::post('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendResetLink'])
        ->middleware(['throttle:5,1,recovery', 'throttle:20,60,recovery-hour'])
        ->name('forgot.send');
    Route::get('/reset-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showResetForm'])
        ->name('password.reset.form');
    Route::post('/reset-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'resetPassword'])
        ->name('password.reset');
});

// Add these routes for professional password reset
Route::prefix('professional')->name('professional.')->group(function () {
    Route::middleware('guest:professional')->group(function () {
        Route::get('/forgot-password', [App\Http\Controllers\Professional\AuthController::class, 'showForgotForm'])
            ->name('forgot.form');
        Route::post('/forgot-password', [App\Http\Controllers\Professional\AuthController::class, 'sendResetLink'])
            ->middleware(['throttle:5,1,recovery', 'throttle:20,60,recovery-hour'])
            ->name('forgot.send');
        Route::get('/reset-password', [App\Http\Controllers\Professional\AuthController::class, 'showResetForm'])
            ->name('password.reset.form');
        Route::post('/reset-password', [App\Http\Controllers\Professional\AuthController::class, 'resetPassword'])
            ->name('password.reset');
    });
});

Route::middleware(['auth:professional'])->group(function () {
    // Professional billing routes
    Route::get('/billing', [BillingController::class, 'index'])->name('professional.billing.index');
    Route::get('/billing/download-invoice/{booking}', [\App\Http\Controllers\Professional\ProfessionalBillingController::class, 'downloadInvoice'])->name('professional.billing.download-invoice');
});

// Professional payment routes
Route::middleware(['auth:admin'])->group(function () {
    // Existing routes...
    Route::post('/admin/professional/payment/save', [App\Http\Controllers\Admin\BillingController::class, 'savePayment'])
        ->name('admin.professional.payment.save');
    Route::post('/admin/professional/payment/update-status', [App\Http\Controllers\Admin\BillingController::class, 'updatePaymentStatus'])
        ->name('admin.professional.payment.update-status');
});

Route::get('user/terms-and-conditions', function () {
    return response()->file(public_path('pdf/user-terms-and-conditions.pdf'));
})->name('user.terms');
Route::get('professional/terms-and-conditions', function () {
    return response()->file(public_path('pdf/professional-terms-and-conditions.pdf'));
})->name('professional.terms');

Route::get('terms', function () {
    $services = Service::latest()->get();
    return view('frontend.sections.terms', compact('services'));
})->name('terms');

Route::get('/services/search', [HomeController::class, 'searchservice'])->name('services.search');

// Admin review routes
Route::group(['prefix' => 'admin', 'as' => 'admin.', 'middleware' => ['auth:admin']], function () {
    Route::get('reviews', [App\Http\Controllers\Admin\ReviewController::class, 'index'])
        ->name('reviews.index');
    Route::delete('reviews/{review}', [App\Http\Controllers\Admin\ReviewController::class, 'destroy'])
        ->name('reviews.destroy');
});

// Professional review routes
Route::prefix('professional')->middleware(['auth:professional'])->name('professional.')->group(function () {
    Route::get('/reviews', [App\Http\Controllers\Professional\ReviewController::class, 'index'])
        ->name('reviews.index');
});
Route::get('/search-services', [HomeController::class, 'searchServices'])
    ->middleware('throttle:60,1')
    ->name('search.services');
Route::get('/search/catalog', [\App\Http\Controllers\Frontend\GlobalSearchController::class, 'catalog'])
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
        \App\Http\Middleware\CheckActiveSession::class,
        \App\Http\Middleware\TrackUserSession::class,
        \App\Http\Middleware\DetectCurrency::class,
    ])
    ->middleware('throttle:120,1')
    ->name('search.catalog');
Route::get('/search/suggest', [\App\Http\Controllers\Frontend\GlobalSearchController::class, 'suggest'])
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
        \App\Http\Middleware\CheckActiveSession::class,
        \App\Http\Middleware\TrackUserSession::class,
        \App\Http\Middleware\DetectCurrency::class,
    ])
    ->middleware('throttle:60,1')
    ->name('search.suggest');
Route::get('/search', [\App\Http\Controllers\Frontend\GlobalSearchController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('search.index');
Route::middleware(['auth:user', 'terms.accepted'])->group(function () {
    // Legacy compatibility URI; mirrors user.event.booking.success ownership checks.
    Route::get('event-booking/success', [\App\Http\Controllers\Customer\EventController::class, 'bookingSuccess'])
    ->name('event.booking.success');
});

// Help & FAQ Routes
Route::middleware(['auth:admin', 'admin.menu'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('help', \App\Http\Controllers\Admin\HelpController::class);
});

// Frontend Help & FAQ Route
Route::get('/help', [\App\Http\Controllers\Admin\HelpController::class, 'frontend'])->name('help.index');
Route::get('/faq', [\App\Http\Controllers\Admin\HelpController::class, 'faq'])->name('faq.index');
Route::get('/check-auth-status', function () {
    return response()->json([
        'authenticated' => Auth::guard('user')->check()
    ]);
});

if (app()->environment('local')) {
    Route::post('/force-login', [App\Http\Controllers\Frontend\LoginController::class, 'forceLogin'])->middleware('throttle:5,1')->name('force.login');
}

Route::middleware(['auth:user', 'terms.accepted', 'check.active.session'])->group(function () {
    Route::get('/user/dashboard', function () {
        return view('customer.index');
    })->name('user.dashboard');
});

Route::post('/contact', [ContactFormController::class, 'store'])->name('contact.store');

Route::post('/blog-post/{id}/comment', [App\Http\Controllers\CommentController::class, 'store'])->name('blog.comment.store');

// Comment Management Routes
Route::middleware(['auth:admin', 'admin.menu'])->group(function () {
    Route::get('/blog-comments', [App\Http\Controllers\Admin\CommentController::class, 'index'])->name('admin.comments.index');
    Route::post('/blog-comments/{id}/approve', [App\Http\Controllers\Admin\CommentController::class, 'approve'])->name('admin.comments.approve');
    Route::delete('/blog-comments/{id}', [App\Http\Controllers\Admin\CommentController::class, 'destroy'])->name('admin.comments.destroy');
    Route::get('/blog-comments/export', [App\Http\Controllers\Admin\CommentController::class, 'export'])->name('admin.comments.export');
});



Route::middleware(['auth:admin', 'admin.menu'])->group(function () {
    // Add this route for Excel export
    Route::get('admin/professional/billing/export-excel', [App\Http\Controllers\Admin\BillingController::class, 'exportBillingToExcel'])
        ->name('admin.professional.billing.export-excel');

    // Add this route for Customer billing Excel export
    Route::get('admin/customer/billing/export-excel', [App\Http\Controllers\Admin\BillingController::class, 'exportCustomerBillingToExcel'])
        ->name('admin.customer.billing.export-excel');
});
Route::get('/privacy', function () {
    return view('frontend.sections.privacy');
})->name('privacy');

// Add this in the professional group routes section
Route::get('/professional/rate/session-types', [App\Http\Controllers\Professional\RateController::class, 'getSessionTypes'])->name('professional.rate.get-session-types')->middleware('auth:professional');

// Fallback route - MUST be the last route defined
Route::fallback(function () {
    abort(404);
});
