<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Availability;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\McqAnswer;
use App\Models\Professional;
use App\Models\ProfessionalOtherInformation;
use App\Models\ProfessionalService;
use App\Models\Profile;
use App\Models\Rate;
use App\Models\SubService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use App\Models\Service;
use App\Models\Tool;
use App\Models\Banner;
use App\Models\AboutUs;
use App\Models\Whychoose;
use App\Models\Testimonial;
use App\Models\HomeBlog;
use App\Models\Howworks;
use Illuminate\Support\Facades\Session;
use App\Models\ServiceMCQ;
use App\Models\Blog;
use App\Models\AllEvent;
use App\Models\MCQ;
use App\Models\RequestedService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\BlogPost;
use App\Models\EventDetail;
use App\Models\Review;
use App\Models\CategoryBox;
use App\Services\ExploreCatalog;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertEligibility;
use App\Services\Mobile\ExpertBookingCatalog;
use App\Services\PsychologyHome;
use App\Services\ToolsCatalog;
use App\Support\SavedConsultationDraft;
use Illuminate\Validation\ValidationException;
use App\Models\Help;
use Illuminate\Http\Request;
use Illuminate\Support\Str;


class HomeController extends Controller
{
    public function index()
    {
        $services = Service::query()
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest()
            ->get();
        $banners = Banner::latest()->get();
        $about_us = AboutUs::latest()->get();
        $whychooses = Whychoose::latest()->get();
        $testimonials = Testimonial::query()
            ->whereNotNull('description')
            ->where('description', '!=', '')
            ->latest()
            ->get();
        $homeblogs = HomeBlog::latest()->get();
        $howworks = Howworks::latest()->get();
        $blogPosts = BlogPost::with('blog')
            ->whereHas('blog', function ($query) {
                $query->where('status', 'active');
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->take(3)
            ->get();
        $mcqs = DB::table('service_m_c_q_s')->get();
        $serviceId = 1; // Change this based on which service you're targeting (dynamic or static)
        $mcqs = ServiceMCQ::where('service_id', $serviceId)->get();
        
        // Fetch admin events (EventDetail with event relationship) - ONLY admin created events that are approved and set to show on homepage
        $adminEvents = EventDetail::with(['event' => function($query) {
                $query->where('status', 'approved')
                      ->where('show_on_homepage', true);
            }])
            ->where('creator_type', 'admin')
            ->whereHas('event', function($query) {
                $query->where('status', 'approved')
                      ->where('show_on_homepage', true);
            })
            ->latest()
            ->get();
        
        // Fetch approved professional events (AllEvent) that are also set to show on homepage
        $professionalEvents = AllEvent::with('professional')
            ->where('created_by_type', 'professional')
            ->where('status', 'approved')
            ->where('show_on_homepage', true)
            ->latest()
            ->get();
        
        // Combine the existing admin and professional event records for the homepage.
        $allEvents = collect();
        
        // Add admin events with creator type
        foreach ($adminEvents as $adminEvent) {
            $adminBannerImages = $adminEvent->banner_image;
            if (is_string($adminBannerImages)) {
                $decodedBannerImages = json_decode($adminBannerImages, true);
                if (is_array($decodedBannerImages)) {
                    $adminBannerImages = $decodedBannerImages;
                }
            }

            $allEvents->push((object)[
                'id' => $adminEvent->id,
                'event_id' => $adminEvent->event_id,
                'event' => $adminEvent->event,
                'banner_image' => is_array($adminBannerImages)
                    ? ($adminBannerImages[0] ?? null)
                    : $adminBannerImages,
                'starting_date' => $adminEvent->starting_date,
                'starting_fees' => $adminEvent->starting_fees,
                'city' => $adminEvent->city,
                'event_mode' => $adminEvent->event_mode,
                'created_at' => $adminEvent->created_at,
                'creator_type' => 'admin',
                'event_date' => ($adminEvent->event?->date || $adminEvent->starting_date)
                    ? Carbon::parse($adminEvent->event?->date ?: $adminEvent->starting_date)
                    : null,
                'event_type' => $adminEvent->event?->mini_heading ?: $adminEvent->event_type,
                'description' => $adminEvent->event?->short_description,
                'organizer_name' => null,
            ]);
        }
        
        // Add professional events with creator type
        foreach ($professionalEvents as $proEvent) {
            $allEvents->push((object)[
                'id' => $proEvent->id,
                'event_id' => $proEvent->id,
                'event' => $proEvent,
                'banner_image' => $proEvent->card_image ? [$proEvent->card_image] : null,
                'starting_date' => $proEvent->date,
                'starting_fees' => $proEvent->starting_fees,
                'city' => null,
                'event_mode' => null,
                'created_at' => $proEvent->created_at,
                'creator_type' => 'professional',
                'professional' => $proEvent->professional,
                'event_date' => $proEvent->date ? Carbon::parse($proEvent->date) : null,
                'event_type' => $proEvent->mini_heading,
                'description' => $proEvent->short_description,
                'organizer_name' => $proEvent->professional?->name,
            ]);
        }
        
        $today = Carbon::today();
        $eventDetails = $allEvents
            ->sortBy(function ($eventDetail) use ($today) {
                if (!$eventDetail->event_date) {
                    return [2, 0];
                }

                $eventDay = $eventDetail->event_date->copy()->startOfDay();
                $isPast = $eventDay->lt($today);

                return [$isPast ? 1 : 0, $isPast ? -$eventDay->timestamp : $eventDay->timestamp];
            })->values();
        $upcomingProgrammeEvents = $eventDetails
            ->filter(fn ($eventDetail) => !$eventDetail->event_date || !$eventDetail->event_date->copy()->startOfDay()->lt($today))
            ->take(6)
            ->values();
        $pastProgrammeEvents = $eventDetails
            ->filter(fn ($eventDetail) => $eventDetail->event_date && $eventDetail->event_date->copy()->startOfDay()->lt($today))
            ->take(6)
            ->values();

        // Home Programmes showcase band.
        $showcaseProgrammes = AllEvent::query()
            ->where('status', 'approved')
            ->where('show_on_homepage', true)
            ->whereNotNull('heading')
            ->where('heading', '!=', '')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->take(6)
            ->get();
        
        // Priority 2: homepage Explore by Need uses Category records (services table).
        $homepageCategories = app(\App\Services\CategoryCatalog::class)->forHomepage();
        // Priority 4: reversible topic layout (default single-row until client confirms).
        $topicLayout = \App\Support\Homepage\TopicLayout::resolve(request()->query('topic_layout'));
        $acceptedExpertsQuery = Professional::query()
            ->with([
                'profile',
                'professionalServices.service',
                'professionalServices.subServices',
                'rates',
                'availabilities.slots',
            ]);
        app(ExpertEligibility::class)->constrainPublic($acceptedExpertsQuery);
        $acceptedExpertsQuery
            ->whereHas('professionalServices')
            ->latest();
        $talkExperts = (clone $acceptedExpertsQuery)->get();
        $featuredExperts = $talkExperts->take(8)->values();
        $featuredExpertCategories = $featuredExperts
            ->flatMap(function ($expert) {
                $serviceCategories = $expert->professionalServices
                    ->map(fn ($professionalService) => $professionalService->service?->name)
                    ->filter();

                return $serviceCategories->isNotEmpty()
                    ? $serviceCategories
                    : collect([$expert->profile?->specialization])->filter();
            })
            ->unique()
            ->sort()
            ->values();
        $faqs = Help::query()
            ->where('status', 'active')
            ->orderBy('category')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get();
        return view('frontend.index', compact('services', 'banners', 'about_us', 'whychooses', 'testimonials', 'homeblogs', 'howworks', 'mcqs', 'blogPosts', 'upcomingProgrammeEvents', 'pastProgrammeEvents', 'showcaseProgrammes', 'homepageCategories', 'topicLayout', 'featuredExperts', 'featuredExpertCategories', 'talkExperts', 'faqs'));
    }

    //     public function getServiceQuestions($serviceId)
    // {
    //     $questions = DB::table('service_m_c_q_s')
    //                    ->where('service_id', $serviceId)
    //                    ->take(5)
    //                    ->get();

    //     return view('frontend.partials.mcq_questions', compact('questions'));
    // }


    public function showServiceQuestions($serviceId)
    {
        $mcqs = ServiceMCQ::where('service_id', $serviceId)->get();
        $service = Service::find($serviceId);

        return view('frontend.index', compact('mcqs', 'service'));
    }

    public function submitQuestionnaire(Request $request)
    {
        if (!Auth::guard('user')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'You have to login for book.',
                'redirect_to' => route('login')
            ], 403);
        }

        // Parse the JSON answers string into an array
        $answers = json_decode($request->input('answers'), true);

        // Validation
        $request->validate([
            'service_id' => 'required|integer|exists:services,id',
            'answers' => 'required|string' // Changed to string since we're sending JSON
        ]);

        // Validate the parsed answers array
        if (!is_array($answers)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid answers format'
            ], 422);
        }

        foreach ($answers as $answer) {
            if (!isset($answer['question_id']) || !isset($answer['answer'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid answer format'
                ], 422);
            }
        }

        // Save answers temporarily without booking_id (will be linked when booking is completed)
        foreach ($answers as $answer) {
            McqAnswer::create([
                'user_id' => Auth::guard('user')->id(),
                'service_id' => $request->service_id,
                'question_id' => $answer['question_id'],
                'answer' => $answer['answer']
                // booking_id will be added when booking is completed
            ]);
        }

        $service = Service::find($request->service_id);
        if ($service) {
            session([
                'selected_service_id' => $request->service_id,
                'selected_service_name' => $service->name,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Redirecting to booking page',
            'logged_in' => true
        ]);
    }


    public function professionals(Request $request, ExploreCatalog $catalog)
    {
        $queryParameters = $request->query();
        $pageParameter = $request->query('page');
        $requestedPage = is_scalar($pageParameter)
            ? filter_var($pageParameter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $isPartialRequest = $request->boolean('partial') || $request->ajax();

        if ($pageParameter !== null && ($requestedPage === false || $requestedPage === null)) {
            unset($queryParameters['page'], $queryParameters['partial']);
            if ($isPartialRequest) {
                $queryParameters['partial'] = '1';
            }

            return redirect()->route('professionals', $queryParameters);
        }

        $request->merge([
            'type' => 'experts',
            'types' => ['experts'],
        ]);

        // Skip explore facet counts — professionals UI does not use them and they dominate latency.
        $data = $catalog->browse($request, false);

        if ($requestedPage !== false && $requestedPage !== null && $requestedPage > $data['items']->lastPage()) {
            unset($queryParameters['page'], $queryParameters['partial']);
            if ($data['items']->lastPage() > 1) {
                $queryParameters['page'] = $data['items']->lastPage();
            }
            if ($isPartialRequest) {
                $queryParameters['partial'] = '1';
            }

            return redirect()->route('professionals', $queryParameters);
        }

        // Main chips = authoritative expert hubs; specialization chips refine within/without hubs.
        $data['categories'] = $catalog->expertCategoryFilterCards();
        $selectedHub = app(\App\Services\CategoryCatalog::class)->publicHubSlug((string) ($data['filters']['category'] ?? ''));
        $data['catalogue_subs'] = $selectedHub
            ? app(\App\Services\CategoryCatalog::class)->catalogueSubcategoriesForSlug($selectedHub)
            : [];
        $data['specializations'] = [];

        if ($isPartialRequest) {
            return response()
                ->view('frontend.sections.partials.experts-results', $data)
                ->header('Cache-Control', 'no-store');
        }

        $data['stats'] = $catalog->directoryStats();

        return view('frontend.sections.experts', $data);
    }

    public function tools(Request $request, ToolsCatalog $catalog)
    {
        return view('frontend.sections.tools', $catalog->browse($request));
    }

    public function psychology(PsychologyHome $home)
    {
        return view('frontend.sections.psychology', $home->present());
    }



    public function professionalsDetails($id, $professional_name = null, $sub_service_slug = null)
    {
        // Handle sub-service slug resolution
        $requestedSubServiceId = null;
        
        if ($sub_service_slug) {
            // Convert slug to sub-service ID
            $subService = SubService::where('name', 'LIKE', '%' . str_replace('-', ' ', $sub_service_slug) . '%')
                                  ->orWhere('name', 'LIKE', '%' . str_replace('-', '%', $sub_service_slug) . '%')
                                  ->first();
            
            if (!$subService) {
                // Try a more flexible approach - match slug pattern
                $searchName = ucwords(str_replace('-', ' ', $sub_service_slug));
                $subService = SubService::where('name', 'LIKE', '%' . $searchName . '%')->first();
            }
            
            if ($subService) {
                $requestedSubServiceId = $subService->id;
            } else {
                // If slug not found, check if old query parameter exists as fallback
                $requestedSubServiceId = request('sub_service_id');
                
                // If no fallback found, redirect to professional page without sub-service
                if (!$requestedSubServiceId) {
                    return redirect()->route('professionals.details', [
                        'id' => $id, 
                        'professional_name' => $professional_name
                    ]);
                }
            }
        } else {
            // Fallback to query parameter for backward compatibility
            $requestedSubServiceId = request('sub_service_id');
        }
        
        $requestedService = ProfessionalOtherInformation::where('professional_id', $id)->first();
        $profile = Profile::with(['professional.reviews' => function ($query) {
            $query->with(['user' => function ($q) {
                $q->with('customerProfile');
            }])->orderBy('created_at', 'desc');
        }])->where('professional_id', $id)->first();

        $professionalForProfile = Professional::with(['profile', 'professionalServices.service', 'professionalServices.subServices'])->find($id);
        $eligibility = app(ExpertEligibility::class);
        if (! $professionalForProfile || ! $profile) {
            abort(404);
        }
        $isPubliclyEligible = $eligibility->isPubliclyVisible($professionalForProfile);
        if (! $isPubliclyEligible && ! $eligibility->canPreview($professionalForProfile)) {
            abort(404);
        }
        $previewBanner = $isPubliclyEligible ? null : $eligibility->previewBanner($professionalForProfile);
        $bookingBlockReason = $eligibility->bookingBlockReason($professionalForProfile);
        if (! $isPubliclyEligible) {
            $bookingBlockReason ??= 'This profile is not available for public booking.';
        }
        $services = $professionalForProfile
            ? app(ExpertConsultationAccess::class)->canonicalProfessionalService($professionalForProfile)
            : ProfessionalService::where('professional_id', $id)->with('professional', 'subServices')->first();
        if ($services) {
            $services->loadMissing('professional', 'subServices');
        }
        
        // Process requirements to ensure they are properly formatted
        if ($services && $services->requirements) {
            // Check if requirements is a JSON string with escaped quotes
            if (is_string($services->requirements) && strpos($services->requirements, '\"') !== false) {
                $services->requirements = json_decode(str_replace('\"', '"', $services->requirements));
            } 
            // Check if requirements is a normal JSON string
            elseif (is_string($services->requirements) && (strpos($services->requirements, '[') === 0 || strpos($services->requirements, '{') === 0)) {
                $services->requirements = json_decode($services->requirements);
            } 
            // If it's a simple string, convert to array
            elseif (!is_array($services->requirements)) {
                $services->requirements = [$services->requirements];
            }
        }
        
        // Filter both rates and availabilities by sub-service if specified
        $access = app(ExpertConsultationAccess::class);
        $ratesQuery = Rate::query()->with('professional', 'subService.service');
        $availabilitiesQuery = Availability::query()->with('slots');
        $access->constrainRates($ratesQuery, (int) $id, $services?->id, $requestedSubServiceId);
        $access->constrainAvailability($availabilitiesQuery, (int) $id, $services?->id, $requestedSubServiceId);
        
        $rates = $ratesQuery->get();
        $availabilities = $availabilitiesQuery->get();
        
        // If no availabilities found with sub-service filter, try to get general availabilities
        if ($availabilities->isEmpty()) {
            $availabilities = Availability::where('professional_id', $id)
                ->with('slots')
                ->whereNull('sub_service_id')
                ->get();
        }

        // Debug: Log what we found
        Log::info('Frontend Professional Details Debug', [
            'professional_id' => $id,
            'requested_sub_service_id' => $requestedSubServiceId,
            'availabilities_count' => $availabilities->count(),
            'availabilities_data' => $availabilities->toArray(),
            'total_availabilities_for_professional' => Availability::where('professional_id', $id)->count()
        ]);

        $enabledDates = [];
        $dayMap = [
            'mon' => 1,
            'tue' => 2,
            'wed' => 3,
            'thu' => 4,
            'fri' => 5,
            'sat' => 6,
            'sun' => 7,
        ];

        foreach ($availabilities as $availability) {
            $availabilityMonth = $availability->month; // e.g., "2026-05"
            
            // Parse the month to get year and month
            try {
                // Check if month is in "YYYY-MM" format (new format)
                if (preg_match('/^\d{4}-\d{2}$/', $availabilityMonth)) {
                    $monthDate = Carbon::createFromFormat('Y-m', $availabilityMonth)->startOfMonth();
                    $monthStart = $monthDate->copy();
                    $monthEnd = $monthDate->copy()->endOfMonth();
                    
                    // Make sure we don't go before today
                    $startDate = Carbon::today()->max($monthStart);
                    $endDate = $monthEnd;
                    
                } else {
                    // Legacy format handling - numeric months or month names
                    if (is_numeric($availability->month)) {
                        $monthNumber = str_pad($availability->month, 2, '0', STR_PAD_LEFT);
                    } else {
                        $monthNumber = Carbon::parse("1 " . $availability->month)->format('m');
                    }

                    $currentYear = Carbon::now()->year;
                    $currentMonth = Carbon::now()->month;
                    
                    // Determine the correct year - if the availability month is before or equal to current month, use next year
                    $year = $currentYear;
                    if ($monthNumber < $currentMonth || ($monthNumber == $currentMonth && Carbon::now()->day > 15)) {
                        $year = $currentYear + 1;
                    }
                    
                    $startDate = Carbon::createFromFormat('Y-m-d', "$year-$monthNumber-01");
                    $endDate = $startDate->copy()->endOfMonth();
                }
                
            } catch (\Exception $e) {
                Log::error('Failed to parse month: ' . $availability->month, ['error' => $e->getMessage()]);
                continue;
            }
            
            // Skip if the entire month is in the past
            if ($endDate->isPast()) {
                continue;
            }
            
            $period = CarbonPeriod::create($startDate, $endDate);
            
            $isoDays = $this->availabilityWeekdaysForEnabledDates($availability, $dayMap);

            foreach ($period as $date) {
                if (in_array($date->dayOfWeekIso, $isoDays)) {
                    $enabledDates[] = $date->toDateString();
                }
            }
        }

        // Fetch all existing bookings for this professional using the new method
        $existingBookings = BookingTimedate::getBookedSlots($id);

        return view('frontend.sections.professional-details', compact(
            'bookingBlockReason',
            'profile',
            'availabilities',
            'services',
            'rates',
            'enabledDates',
            'requestedService',
            'existingBookings',
            'requestedSubServiceId',
            'previewBanner',
            'isPubliclyEligible'
        ), ['showFooter' => false]);
    }

    /**
     * Get sub-services for a service via AJAX
     */
    public function getSubServices(Request $request)
    {
        $serviceId = $request->input('service_id');
        $service = Service::query()->find($serviceId);
        $subServices = $service
            ? app(ExpertConsultationAccess::class)->consultationSubServices($service)
            : SubService::where('service_id', $serviceId)->get();
        
        return response()->json([
            'success' => true,
            'sub_services' => $subServices
        ]);
    }

    /**
     * Get rates and availability for a professional service/sub-service via AJAX
     */
    public function getProfessionalRatesAvailability(Request $request)
    {
        $professionalId = $request->input('professional_id');
        $professionalServiceId = $request->input('professional_service_id');
        $subServiceId = $request->input('sub_service_id');
        $professional = Professional::with(['profile', 'professionalServices.service'])->find((int) $professionalId);
        $eligibility = app(ExpertEligibility::class);
        if (! $professional || (! $eligibility->isPubliclyVisible($professional) && ! $eligibility->canPreview($professional))) {
            return response()->json(['success' => false, 'message' => 'Expert not found.'], 404);
        }

        // Get rates - show service-level rates when no sub-service, sub-service rates when specified
        $access = app(ExpertConsultationAccess::class);
        $ratesQuery = Rate::query();
        $access->constrainRates($ratesQuery, (int) $professionalId, $professionalServiceId, $subServiceId);
        $rates = $ratesQuery->get();

        $availabilityQuery = Availability::query()->with('slots');
        $access->constrainAvailability($availabilityQuery, (int) $professionalId, $professionalServiceId, $subServiceId);
        $availabilities = $availabilityQuery->get();
        
        // If no availabilities found with sub-service filter, try to get general availabilities
        if ($availabilities->isEmpty()) {
            $availabilities = Availability::where('professional_id', $professionalId)
                ->with('slots')
                ->whereNull('sub_service_id')
                ->get();
        }

        // AJAX availability request received
        
        // Debug: Log what we found in AJAX
        Log::info('AJAX Professional Availability Debug', [
            'professional_id' => $professionalId,
            'professional_service_id' => $professionalServiceId,
            'sub_service_id' => $subServiceId,
            'availabilities_count' => $availabilities->count(),
            'availabilities_data' => $availabilities->toArray()
        ]);

        // Process availability dates
        $enabledDates = [];
        $dayMap = [
            'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4,
            'fri' => 5, 'sat' => 6, 'sun' => 7,
        ];

        foreach ($availabilities as $availability) {
            $availabilityMonth = $availability->month; // e.g., "2026-05"
            
            // Parse the month to get year and month
            try {
                // Check if month is in "YYYY-MM" format (new format)
                if (preg_match('/^\d{4}-\d{2}$/', $availabilityMonth)) {
                    $monthDate = \Carbon\Carbon::createFromFormat('Y-m', $availabilityMonth)->startOfMonth();
                    $monthStart = $monthDate->copy();
                    $monthEnd = $monthDate->copy()->endOfMonth();
                    
                    // Make sure we don't go before today
                    $startDate = \Carbon\Carbon::today()->max($monthStart);
                    $endDate = $monthEnd;
                    
                } else {
                    // Legacy format handling - numeric months or month names
                    if (is_numeric($availability->month)) {
                        $monthNumber = str_pad($availability->month, 2, '0', STR_PAD_LEFT);
                    } else {
                        $monthNumber = \Carbon\Carbon::parse("1 " . $availability->month)->format('m');
                    }

                    $currentYear = \Carbon\Carbon::now()->year;
                    $currentMonth = \Carbon\Carbon::now()->month;
                    
                    // Determine the correct year - if the availability month is before or equal to current month, use next year
                    $year = $currentYear;
                    if ($monthNumber < $currentMonth || ($monthNumber == $currentMonth && \Carbon\Carbon::now()->day > 15)) {
                        $year = $currentYear + 1;
                    }
                    
                    $startDate = \Carbon\Carbon::createFromFormat('Y-m-d', "$year-$monthNumber-01");
                    $endDate = $startDate->copy()->endOfMonth();
                }
                
            } catch (\Exception $e) {
                Log::error('AJAX Failed to parse month: ' . $availability->month, ['error' => $e->getMessage()]);
                continue;
            }
            
            // Skip if the entire month is in the past
            if ($endDate->isPast()) {
                continue;
            }
            
            $period = \Carbon\CarbonPeriod::create($startDate, $endDate);
            
            $isoDays = $this->availabilityWeekdaysForEnabledDates($availability, $dayMap);

            // AJAX weekdays processed

            foreach ($period as $date) {
                if (in_array($date->dayOfWeekIso, $isoDays)) {
                    $enabledDates[] = $date->toDateString();
                    // AJAX added enabled date
                }
            }
        }

        // Return final enabled dates

        // Get sub-service name if sub-service ID is provided
        $subServiceName = null;
        if ($subServiceId) {
            $subService = \App\Models\SubService::find($subServiceId);
            $subServiceName = $subService ? $subService->name : null;
        }

        return response()->json([
            'success' => true,
            'rates' => $rates,
            'availabilities' => $availabilities,
            'enabled_dates' => $enabledDates,
            'sub_service_name' => $subServiceName
        ]);
    }





    // public function getAvailabilitySlots(Request $request)
    // {
    //     $date = $request->input('date');
    //     $professionalId = $request->input('professional_id');

    //     $dayName = strtolower(date('D', strtotime($date)));
    //     $monthAbbr = strtolower(date('M', strtotime($date)));

    //     $availability = Availability::where('professional_id', $professionalId)
    //         ->where('month', $monthAbbr)
    //         ->with('slots')
    //         ->first();

    //     if (!$availability || !in_array($dayName, json_decode($availability->weekdays))) {
    //         return response()->json(['slots' => []]);
    //     }

    //     return response()->json(['slots' => $availability->slots]);
    // }

    /**
     * A recovered Cashfree order may resume only the checkout that matches the current selection.
     *
     * @param  array<string, mixed>|null  $bookingData
     */
    private function forgetStaleConsultationCheckout(mixed $bookingData): void
    {
        $orderRef = (string) (session('checkout_merchant_order_id') ?? session('razorpay_order_id') ?? '');
        if ($orderRef === '') {
            return;
        }
        if (! is_array($bookingData)) {
            session()->forget(['checkout_merchant_order_id', 'razorpay_order_id']);

            return;
        }

        $intent = app(\App\Services\Payments\ConsultationCheckoutIntents::class)->intentByOrderReference($orderRef);
        $quote = is_array($intent?->quote_snapshot['booking_data'] ?? null) ? $intent->quote_snapshot['booking_data'] : [];
        if ($quote === [] || ! app(\App\Services\Mobile\ExpertBookingCatalog::class)->selectionMatches($quote, $bookingData)) {
            session()->forget(['checkout_merchant_order_id', 'razorpay_order_id']);
        }
    }

    private function consultationBlockReason(int $professionalId): ?string
    {
        $professional = Professional::with(['profile', 'professionalServices.service'])->find($professionalId);

        return app(ExpertEligibility::class)->bookingBlockReason($professional);
    }

    public function storeInSession(Request $request)
    {
        try {
            if (! Auth::guard('user')->check()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Please sign in to continue booking.',
                ], 401);
            }

            $request->validate([
                'professional_id' => 'required|exists:professionals,id',
                'plan_type' => 'required|string',
                'bookings' => 'required|array',
                'total_amount' => 'nullable|numeric',
                'rate_id' => 'required|integer|exists:rates,id',
            ]);

            $bookingData = [];
            $professionalId = (int) $request->professional_id;
            $blockReason = $this->consultationBlockReason($professionalId);
            if ($blockReason !== null) {
                return response()->json(['status' => 'error', 'message' => $blockReason], 422);
            }
            $conflictingSlots = [];

            foreach ($request->bookings as $date => $slots) {
                if (!empty($slots)) {
                    $timeSlot = BookingTimedate::normalizeTimeSlot($slots[0]); // Take the first slot for each date and normalize
                    
                    // Check for existing bookings for this professional at this date/time
                    if (BookingTimedate::isSlotBooked($professionalId, $date, $timeSlot)) {
                        $conflictingSlots[] = $date . ' at ' . $timeSlot;
                    } else {
                        $bookingData[] = [
                            'date' => $date,
                            'time_slot' => $timeSlot,
                        ];
                    }
                }
            }

            // If there are conflicts, return error
            if (!empty($conflictingSlots)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The following time slots are already booked: ' . implode(', ', $conflictingSlots) . '. Please refresh the page and select different time slots.'
                ], 422);
            }

            if (empty($bookingData)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No valid booking slots provided'
                ], 422);
            }

            $catalog = app(ExpertBookingCatalog::class);
            $rates = $catalog->rates($professionalId);
            $rate = null;
            if ($request->filled('rate_id')) {
                $rate = $rates->firstWhere('id', (int) $request->rate_id);
            } else {
                $requestedPlan = strtolower(str_replace(' ', '_', (string) $request->plan_type));
                $rate = $rates->first(function ($candidate) use ($catalog, $requestedPlan) {
                    return $catalog->planType($candidate) === $requestedPlan;
                });
            }
            if (! $rate instanceof Rate) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Selected consultation plan is no longer available. Please choose another plan.',
                ], 422);
            }

            if (! is_numeric($rate->final_rate)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The selected consultation price is unavailable. Please choose another plan.',
                ], 422);
            }

            $expectedSessions = max(1, (int) $rate->num_sessions);
            $payOnce = \App\Support\Catalogue\YuktiOneSessionPlans::isMultiSession($rate->session_type);
            $uniqueDates = [];
            foreach ($bookingData as $entry) {
                $uniqueDates[$entry['date']] = true;
            }
            $allowedCounts = $payOnce ? [1, $expectedSessions] : [$expectedSessions];
            if (! in_array(count($bookingData), $allowedCounts, true) || count($uniqueDates) !== count($bookingData)) {
                return response()->json([
                    'status' => 'error',
                    'message' => $expectedSessions === 1
                        ? 'Please choose one date and time for this plan.'
                        : ($payOnce
                            ? 'Please choose one date and time for session 1. Remaining sessions can be booked later.'
                            : "Please choose {$expectedSessions} different dates, one time for each session."),
                ], 422);
            }

            try {
                $bookingData = $catalog->validatePicks($professionalId, $rate, $bookingData);
            } catch (ValidationException $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Please choose another available time.',
                ], 422);
            }

            // Never trust client-supplied total_amount for checkout.
            $amounts = $catalog->amounts($rate);
            if ($amounts['total'] < 1) {
                return response()->json([
                    'status' => 'error',
                    'message' => "This plan can't be booked online yet. Please choose another plan.",
                ], 422);
            }

            $serverAmount = $amounts['base_amount'];

            $mockDraft = [];
            $customerId = Auth::guard('user')->id();
            if ($customerId && app(\App\Services\Payments\MockConsultationGateway::class)->available()) {
                $mockDraft = [
                    'draft_id' => (string) \Illuminate\Support\Str::uuid(),
                    'draft_owner_id' => (int) $customerId,
                ];
                // Re-picking times for the same expert keeps the contact number and answers already entered.
                $previous = session('booking_data') ?: session('booking_details_carry') ?: SavedConsultationDraft::get((int) $customerId);
                if (is_array($previous) && isset($previous['mock_details'])
                    && (int) ($previous['professional_id'] ?? 0) === $professionalId
                    && ($previous['draft_owner_id'] ?? null) === (int) $customerId) {
                    $mockDraft['mock_details'] = \Illuminate\Support\Arr::except($previous['mock_details'], 'quoted_total');
                }
            }
            session()->forget([
                'booking_details_carry',
                'checkout_merchant_order_id',
                'razorpay_order_id',
            ]);

            session([
                'booking_data' => [
                    'professional_id' => $professionalId,
                    'plan_type' => $catalog->planType($rate),
                    'rate_id' => $rate->id,
                    'bookings' => $bookingData,
                    'total_amount' => $serverAmount,
                    'service_id' => session('selected_service_id'),
                    'service_name' => session('selected_service_name'),
                    'professional_name' => $request->professional_name ?? null,
                    'professional_address' => $request->professional_address ?? null,
                ] + $mockDraft,
                'booking_gst_details' => [
                    'base_amount' => $amounts['base_amount'],
                    'cgst' => $amounts['cgst'],
                    'sgst' => $amounts['sgst'],
                    'igst' => $amounts['igst'],
                    'total_with_gst' => $amounts['total'],
                ],
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Booking saved successfully!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred: ' . $e->getMessage()
            ], 500);
        }
    }




    public function store(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
        ]);

        try {
            $bookingData = session('booking_data');

            if (!$bookingData || !isset($bookingData['bookings']) || !count($bookingData['bookings'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No bookings data found in the session.'
                ], 400);
            }

            // Check for existing bookings conflicts before creating new booking
            $professionalId = $bookingData['professional_id'];
            $conflictingSlots = [];
            
            foreach ($bookingData['bookings'] as $entry) {
                $date = Carbon::parse($entry['date'])->format('Y-m-d');
                $timeSlot = $entry['time_slot'];
                
                // Check if this time slot is already booked for this professional
                if (BookingTimedate::isSlotBooked($professionalId, $date, $timeSlot)) {
                    $conflictingSlots[] = $date . ' at ' . $timeSlot;
                }
            }
            
            // If there are conflicts, return error
            if (!empty($conflictingSlots)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The following time slots are already booked: ' . implode(', ', $conflictingSlots) . '. Please select different time slots.'
                ], 422);
            }

            // Start database transaction to ensure atomicity
            DB::beginTransaction();

            // Get professional and service name with fallbacks
            $professional = Professional::find($bookingData['professional_id']);
            $serviceName = session('selected_service_name');
            if (!$serviceName || $serviceName === 'N/A') {
                if ($professional) {
                    $professionalService = ProfessionalService::with('service')
                        ->where('professional_id', $professional->id)
                        ->first();
                    
                    if ($professionalService) {
                        if ($professionalService->service && $professionalService->service->name) {
                            $serviceName = $professionalService->service->name;
                        } elseif ($professionalService->service_name) {
                            $serviceName = $professionalService->service_name;
                        }
                    }
                }
            }

            // Create a new booking record
            $booking = new Booking();
            $booking->user_id = Auth::guard('user')->user()->id;
            $booking->professional_id = $bookingData['professional_id'];
            $booking->plan_type = $bookingData['plan_type'];
            $booking->customer_phone = $request->phone;
            $booking->service_name = $serviceName ?? 'N/A';
            
            // Add sub-service data if available
            if ($request->has('sub_service_id') && $request->sub_service_id) {
                $booking->sub_service_id = $request->sub_service_id;
            }
            if ($request->has('sub_service_name') && $request->sub_service_name) {
                $booking->sub_service_name = $request->sub_service_name;
            }
            
            $booking->session_type = 'online';
            $booking->customer_name = Auth::guard('user')->user()->name;
            $booking->customer_email = Auth::guard('user')->user()->email;
            $booking->month = Carbon::parse($bookingData['bookings'][0]['date'])->format('M');
            $booking->booking_date = Carbon::parse($bookingData['bookings'][0]['date'])->format('Y-m-d');
            $booking->days = json_encode(array_map(function ($b) {
                return Carbon::parse($b['date'])->day;
            }, $bookingData['bookings']));
            $booking->time_slot = json_encode(array_column($bookingData['bookings'], 'time_slot'));
            $booking->save();

            // Insert into booking_timedates table with double-check
            foreach ($bookingData['bookings'] as $entry) {
                $date = Carbon::parse($entry['date'])->format('Y-m-d');
                $timeSlot = BookingTimedate::normalizeTimeSlot($entry['time_slot']);
                
                // Final check before inserting (in case of race conditions)
                if (BookingTimedate::isSlotBooked($professionalId, $date, $timeSlot)) {
                    DB::rollBack();
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Time slot conflict detected. The slot ' . $date . ' at ' . $timeSlot . ' has been booked by another user. Please refresh and select different time slots.'
                    ], 422);
                }
                
                BookingTimedate::create([
                    'booking_id' => $booking->id,
                    'date' => $date,
                    'time_slot' => $timeSlot,
                    'status' => 'pending',
                ]);
            }

            // Commit the transaction
            DB::commit();

            // Associate any pending MCQ answers with this booking
            $serviceId = session('selected_service_id');
            if ($serviceId) {
                McqAnswer::where('user_id', Auth::guard('user')->id())
                    ->where('service_id', $serviceId)
                    ->whereNull('booking_id')
                    ->update(['booking_id' => $booking->id]);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Your booking has been successfully placed.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'There was an error processing your booking. Please try again later.',
                'data' => $e->getMessage()
            ], 500);
        }
    }




    public function success()
    {
        $payload = session('booking_success');

        if (!\App\Support\BookingSuccessAccess::professionalSessionIsAuthorized($payload)) {
            session()->forget('booking_success');

            return redirect()
                ->route('user.upcoming-appointment.index')
                ->with('error', 'No booking information found. Your confirmation session may have expired.');
        }

        $serviceId = (int) ($payload['service_id'] ?? 0);
        if ($serviceId < 1 && ! empty($payload['professional_id'])) {
            $professionalService = ProfessionalService::query()
                ->where('professional_id', (int) $payload['professional_id'])
                ->first();
            $serviceId = (int) ($professionalService?->service_id ?? 0);
        }
        $bookingId = (int) ($payload['booking_id'] ?? 0);
        $mcqQuestions = $serviceId > 0
            ? ServiceMCQ::pendingForBooking($serviceId, $bookingId, (int) Auth::guard('user')->id())
            : collect();
        $showFooter = false;

        return view('customer.booking.success', compact('mcqQuestions', 'serviceId', 'bookingId', 'showFooter'));
    }

    public function booking()
    {
        $services = Service::latest()->get();
        $customer = Auth::guard('user')->user();
        $creditAvailablePaise = $customer
            ? app(\App\Services\ReferAndEarn\ReferralCreditLedger::class)->balances($customer)['available']
            : 0;

        $mockAvailable = app(\App\Services\Payments\MockConsultationGateway::class)->available();
        if ($customer && $mockAvailable) {
            SavedConsultationDraft::restoreInto((int) $customer->id);
        }
        $bookingData = session('booking_data');
        $this->forgetStaleConsultationCheckout($bookingData);
        $bookingQuote = null;
        $bookingError = null;
        $slotProblem = null;
        $priceNotice = null;

        if (is_array($bookingData)) {
            $professionalId = (int) ($bookingData['professional_id'] ?? 0);
            $bookingError = $this->consultationBlockReason($professionalId);
            $catalog = app(ExpertBookingCatalog::class);
            $rates = $bookingError === null ? $catalog->rates($professionalId) : collect();
            $rate = null;
            $rateId = $bookingData['rate_id'] ?? null;

            if ($rateId !== null && $rateId !== '') {
                if (filter_var($rateId, FILTER_VALIDATE_INT) !== false) {
                    $rate = $rates->firstWhere('id', (int) $rateId);
                }
            } else {
                $requestedPlan = strtolower(str_replace(' ', '_', (string) ($bookingData['plan_type'] ?? '')));
                if ($requestedPlan !== '') {
                    $rate = $rates->first(fn ($candidate) => $catalog->planType($candidate) === $requestedPlan);
                }
            }

            if (! $rate instanceof Rate || ! is_numeric($rate->final_rate)) {
                $bookingError ??= 'The selected consultation price is unavailable. Please choose another plan.';
            } else {
                $bookingQuote = $catalog->amounts($rate);
                if ($bookingQuote['total'] < 1) {
                    $bookingQuote = null;
                    $bookingError = "This plan can't be booked online yet. Please choose another plan.";
                } else {
                    $bookingData['rate_id'] = $rate->id;
                    $bookingData['plan_type'] = $catalog->planType($rate);
                    $bookingData['total_amount'] = $bookingQuote['base_amount'];
                    session([
                        'booking_data' => $bookingData,
                        'booking_gst_details' => [
                            'base_amount' => $bookingQuote['base_amount'],
                            'cgst' => $bookingQuote['cgst'],
                            'sgst' => $bookingQuote['sgst'],
                            'igst' => $bookingQuote['igst'],
                            'total_with_gst' => $bookingQuote['total'],
                        ],
                    ]);
                }
            }

            if ($bookingQuote === null) {
                session()->forget(['booking_data', 'booking_gst_details']);
                if ($customer) {
                    SavedConsultationDraft::forget((int) $customer->id, $bookingData['draft_id'] ?? null);
                }
                $bookingData = null;
            } else {
                try {
                    $catalog->validatePicks($professionalId, $rate, $bookingData['bookings'] ?? []);
                } catch (ValidationException $e) {
                    $slotProblem = collect($e->errors())->flatten()->first();
                }
                $quoted = $bookingData['mock_details']['quoted_total'] ?? null;
                if (is_numeric($quoted) && abs((float) $quoted - $bookingQuote['total']) >= 0.01) {
                    $priceNotice = sprintf(
                        'The price for this consultation changed from ₹%s to ₹%s since you last reviewed it. Please check the updated amount before paying.',
                        number_format((float) $quoted, 2),
                        number_format($bookingQuote['total'], 2),
                    );
                }
            }
        } else {
            session()->forget(['booking_data', 'booking_gst_details']);
            $bookingData = null;
        }

        $mockQuestions = collect();
        $mockService = null;
        if ($bookingData && $mockAvailable) {
            if (($bookingData['draft_owner_id'] ?? null) !== (int) $customer?->id) {
                $bookingData = $bookingQuote = null;
                $bookingError = 'Please select the consultation again to start a local checkout.';
                session()->forget(['booking_data', 'booking_gst_details']);
            } else {
                $professional = Professional::find($bookingData['professional_id']);
                $mockService = app(\App\Support\Experts\ExpertConsultationAccess::class)->resolvedConsultationService($professional);
                $mockQuestions = app(\App\Services\Payments\MockConsultationQuestionnaire::class)->questions((int) $mockService?->id);
            }
        }

        return view('customer.booking.booking', compact('services', 'creditAvailablePaise', 'bookingData', 'bookingQuote', 'bookingError', 'mockService', 'mockQuestions', 'slotProblem', 'priceNotice'));
    }

    public function getServiceQuestions($slug)
    {
        $service = Service::where('slug', $slug)->first();
        
        if (!$service) {
            return response()->json([
                'status' => 'error',
                'message' => 'Service not found'
            ], 404);
        }
        
        $questions = ServiceMCQ::where('service_id', $service->id)->get();

        return response()->json([
            'status' => 'success',
            'questions' => $questions
        ]);
    }
    public function setServiceSession(Request $request)
    {
        $request->validate([
            'service_id' => 'required|integer',
            'service_name' => 'required|string'
        ]);

        session([
            'selected_service_id' => $request->service_id,
            'selected_service_name' => $request->service_name
        ]);

        return response()->json(['status' => 'success', 'message' => 'Service saved in session']);
    }
    public function searchservice() {}

    /**
     * Homepage / header autocomplete: launchable tools only.
     */
    public function searchServices(Request $request, \App\Services\GlobalSearchService $search)
    {
        $query = $search->normalize($request->input('query', $request->input('q', '')));

        if ($query === '') {
            return response()->json([
                'results' => [],
                'services' => [],
            ]);
        }

        $payload = $search->suggest($query);
        $results = collect($payload['groups'] ?? [])
            ->flatMap(fn (array $group) => $group['items'] ?? [])
            ->map(fn (array $item) => [
                'type' => $item['type'],
                'type_label' => $item['type_label'],
                'id' => $item['id'],
                'name' => $item['title'],
                'slug' => $item['slug'] ?? null,
                'url' => $item['url'],
                'meta' => $item['meta'] ?? null,
            ])
            ->values();

        return response()->json([
            'results' => $results,
            'services' => [],
            'groups' => $payload['groups'] ?? [],
        ]);
    }

    /**
     * Weekdays used to build profile/AJAX enabled dates (matches ExpertBookingCatalog when slots omit weekday).
     *
     * @param  array<string, int>  $dayMap
     * @return list<int>
     */
    private function availabilityWeekdaysForEnabledDates(Availability $availability, array $dayMap): array
    {
        $availableWeekdays = collect();

        if ($availability->slots && $availability->slots->count() > 0) {
            foreach ($availability->slots as $slot) {
                if ($slot->weekday) {
                    $weekday = strtolower($slot->weekday);
                    if (isset($dayMap[$weekday])) {
                        $availableWeekdays->push($dayMap[$weekday]);
                    }
                }
            }
        }

        if ($availableWeekdays->isEmpty()) {
            $decoded = $availability->weekdays;
            if (is_string($decoded)) {
                $decoded = json_decode($decoded);
                if (is_string($decoded)) {
                    $decoded = json_decode($decoded);
                }
            }

            foreach ((array) $decoded as $day) {
                $day = strtolower((string) $day);
                if (isset($dayMap[$day])) {
                    $availableWeekdays->push($dayMap[$day]);
                }
            }
        }

        return $availableWeekdays->unique()->values()->all();
    }
}
