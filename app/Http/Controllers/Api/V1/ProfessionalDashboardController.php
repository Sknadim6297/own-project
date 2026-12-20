<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\AdminProfessionalChat;
use App\Models\Availability;
use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\ProfessionalOtherInformation;
use App\Models\ProfessionalPlanPurchase;
use App\Models\ProfessionalService;
use App\Models\Profile;
use App\Models\Rate;
use App\Models\RequestedService;
use App\Services\ExpertCategoryRegistry;
use App\Services\Mobile\ExpertBookingCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfessionalDashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $professionalId = $professional->id;
        $yesterday = Carbon::now()->subDay();
        $today = Carbon::today();

        $bookingsQuery = Booking::query()->where('professional_id', $professionalId);

        $pendingSessionCount = BookingTimedate::query()
            ->whereHas('booking', fn ($q) => $q->where('professional_id', $professionalId))
            ->where('status', 'pending')
            ->count();

        $todayPendingSessionCount = BookingTimedate::query()
            ->whereHas('booking', fn ($q) => $q->where('professional_id', $professionalId))
            ->where('status', 'pending')
            ->whereDate('date', $today)
            ->count();

        $upcomingPendingSessionCount = BookingTimedate::query()
            ->whereHas('booking', fn ($q) => $q->where('professional_id', $professionalId))
            ->where('status', 'pending')
            ->whereDate('date', '>', $today)
            ->count();

        $professional->loadMissing('profile');
        $blockReason = app(ExpertCategoryRegistry::class)->bookingBlockReason($professional);
        $approved = $professional->status === 'accepted';
        $active = (bool) $professional->active;
        $hasServices = ProfessionalService::where('professional_id', $professionalId)->exists();
        $hasRates = Rate::where('professional_id', $professionalId)->exists();
        $hasAvailability = Availability::where('professional_id', $professionalId)->exists();
        $hasRequestedServices = (Schema::hasTable('professional_other_informations')
                && ProfessionalOtherInformation::where('professional_id', $professionalId)->exists())
            || (Schema::hasTable('requested_services')
                && RequestedService::where('professional_id', $professionalId)->exists());

        $margin = (float) ($professional->margin ?? 0);
        $shareFactor = max(0, 100 - $margin) / 100;
        $paidBookings = Booking::query()
            ->where('professional_id', $professionalId)
            ->where('payment_status', 'paid');
        $bookingEarnings = round(((float) (clone $paidBookings)->sum('amount')) * $shareFactor, 2);
        $additionalEarnings = 0.0;
        if (Schema::hasTable('additional_services')) {
            $additionalEarnings = (float) AdditionalService::query()
                ->where('professional_id', $professionalId)
                ->where('payment_status', 'paid')
                ->sum('professional_final_amount');
        }
        $monthStart = Carbon::now()->startOfMonth();
        $previousMonthStart = Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = Carbon::now()->subMonthNoOverflow()->endOfMonth();
        $currentMonthEarnings = round(((float) (clone $paidBookings)->where('created_at', '>=', $monthStart)->sum('amount')) * $shareFactor, 2);
        $previousMonthEarnings = round(((float) (clone $paidBookings)->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])->sum('amount')) * $shareFactor, 2);
        $changePercent = $previousMonthEarnings > 0
            ? round((($currentMonthEarnings - $previousMonthEarnings) / $previousMonthEarnings) * 100, 1)
            : 0.0;

        $activePlan = Schema::hasTable('professional_plan_purchases')
            ? ProfessionalPlanPurchase::getActivePlanForProfessional($professionalId)
            : null;

        $bookingUnread = 0;
        $adminUnread = 0;
        if (Schema::hasTable('booking_chats')) {
            $bookingIds = Booking::query()->where('professional_id', $professionalId)->pluck('id');
            $bookingUnread = BookingChat::query()
                ->whereIn('booking_id', $bookingIds)
                ->where('sender_type', 'customer')
                ->where('is_read', false)
                ->count();
        }
        if (Schema::hasTable('admin_professional_chats')) {
            $adminUnread = AdminProfessionalChat::query()
                ->where('professional_id', $professionalId)
                ->where('chat_type', 'admin_professional')
                ->get()
                ->sum(fn (AdminProfessionalChat $chat) => $chat->getUnreadCountForUser('professional', $professionalId));
        }

        return response()->json([
            'status' => 'success',
            'professional' => [
                'id' => $professional->id,
                'name' => $professional->name,
                'email' => $professional->email,
                'status' => $professional->status,
                'active' => $active,
                'approval_label' => $approved && $active ? 'Approved' : ucfirst((string) $professional->status),
                'photo' => $professional->profile?->photo,
                'photo_url' => $this->photoUrl($professional->profile?->photo),
            ],
            'eligibility' => [
                'approved' => $approved,
                'active' => $active,
                'booking_eligible' => $blockReason === null,
                'publicly_visible' => $approved && $active && $blockReason === null,
                'booking_block_reason' => $blockReason,
                'preview_label' => $blockReason ? 'Not booking eligible' : 'Booking eligible',
                'preview_detail' => $blockReason,
            ],
            'counts' => [
                'total_bookings' => (clone $bookingsQuery)->count(),
                'new_bookings_24h' => (clone $bookingsQuery)->where('created_at', '>=', $yesterday)->count(),
                'active_clients' => (clone $bookingsQuery)->distinct('user_id')->count('user_id'),
                'pending_sessions' => $pendingSessionCount,
                'pending_sessions_today' => $todayPendingSessionCount,
                'pending_sessions_upcoming' => $upcomingPendingSessionCount,
            ],
            'earnings' => [
                'amount' => round($bookingEarnings + $additionalEarnings, 2),
                'currency' => 'INR',
                'current_month' => $currentMonthEarnings,
                'previous_month' => $previousMonthEarnings,
                'change_percent' => $changePercent,
                'has_previous_month' => $previousMonthEarnings > 0,
            ],
            'setup' => [
                'has_services' => $hasServices,
                'has_rates' => $hasRates,
                'has_availability' => $hasAvailability,
                'has_requested_services' => $hasRequestedServices,
                'complete' => $hasServices && $hasRates && $hasAvailability && $hasRequestedServices,
            ],
            'margins' => [
                'main' => $margin,
                'service_request' => (float) ($professional->service_request_margin ?? $margin),
                'negotiation_offset' => (float) ($professional->service_request_offset ?? 0),
            ],
            'subscription' => [
                'has_active_plan' => (bool) $activePlan,
                'plan_name' => $activePlan?->plan_name,
                'status' => $activePlan ? 'active' : 'none',
                'start_date' => $activePlan?->start_date?->toDateString(),
                'end_date' => $activePlan?->end_date?->toDateString(),
            ],
            'unread_count' => $professional->unreadNotifications()->count(),
            'chat_unread_count' => $bookingUnread + $adminUnread,
            'booking_chat_unread_count' => $bookingUnread,
            'admin_chat_unread_count' => $adminUnread,
        ]);
    }

    public function showProfile(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $profile = Profile::where('professional_id', $professional->id)->first();

        $blockReason = app(ExpertCategoryRegistry::class)->bookingBlockReason($professional);
        $approved = $professional->status === 'accepted';
        $active = (bool) $professional->active;

        return response()->json([
            'status' => 'success',
            'professional' => [
                'id' => $professional->id,
                'name' => $professional->name,
                'email' => $professional->email,
                'phone' => $professional->phone,
                'status' => $professional->status,
                'active' => $active,
            ],
            'profile' => $profile ? $this->profilePayload($profile) : null,
            'documents' => $profile ? $this->documentPayload($profile) : [],
            'eligibility' => [
                'publicly_visible' => $approved && $active && $blockReason === null,
                'booking_eligible' => $blockReason === null,
                'booking_block_reason' => $blockReason,
                'preview_label' => $blockReason ? 'Not booking eligible' : 'Booking eligible',
                'preview_detail' => $blockReason,
            ],
        ]);
    }

    public function profilePreview(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $shown = app(ExpertController::class)->show((int) $professional->id);
        $data = $shown->getData(true);
        if ($shown->getStatusCode() !== 200) {
            return $shown;
        }

        $blockReason = app(ExpertCategoryRegistry::class)->bookingBlockReason($professional);
        $approved = $professional->status === 'accepted';
        $active = (bool) $professional->active;

        return response()->json([
            'status' => 'success',
            'expert' => $data['expert'] ?? null,
            'publicly_visible' => $approved && $active && $blockReason === null,
            'booking_enabled' => $blockReason === null,
            'booking_block_reason' => $blockReason,
            'preview_banner' => $blockReason ? [
                'label' => 'Not booking eligible',
                'detail' => $blockReason,
            ] : null,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $profile = Profile::where('professional_id', $professional->id)->firstOrFail();

        $data = $request->validate([
            'phone' => 'nullable|string|max:30',
            'specialization' => 'nullable|string|max:255',
            'experience' => 'nullable|string|in:0-2,2-4,4-6,6-8,8-10,10+',
            'address' => 'nullable|string|max:1000',
            'education' => 'nullable|string|max:5000',
            'education2' => 'nullable|string|max:255',
            'comments' => 'nullable|string|max:5000',
        ]);

        $profile->update(array_filter($data, fn ($value) => $value !== null));

        if ($request->filled('phone')) {
            $professional->update(['phone' => $request->input('phone')]);
        }

        $response = $this->showProfile($request);
        $payload = $response->getData(true);
        $payload['message'] = 'Profile updated successfully.';

        return response()->json($payload);
    }

    public function servicesIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $services = ProfessionalService::with(['service', 'subServices'])
            ->where('professional_id', $professional->id)
            ->get()
            ->map(fn (ProfessionalService $service) => $this->servicePayload($service))
            ->values();

        return response()->json([
            'status' => 'success',
            'services' => $services,
            'can_create' => $services->isEmpty(),
            'one_service_limit' => true,
            'max_sub_services' => 10,
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function serviceShow(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $service = ProfessionalService::with(['service', 'subServices'])
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $service) {
            return response()->json(['status' => 'error', 'message' => 'Service not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'service' => $this->servicePayload($service),
        ]);
    }

    public function ratesIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        $rates = Rate::where('professional_id', $professional->id)
            ->with(['professionalService.service', 'professionalService.subServices', 'subService'])
            ->get()
            ->map(fn (Rate $rate) => $this->ratePayload($rate))
            ->values();

        $services = ProfessionalService::with(['service', 'subServices'])
            ->where('professional_id', $professional->id)
            ->get()
            ->map(fn (ProfessionalService $service) => [
                'id' => $service->id,
                'service_id' => $service->service_id,
                'name' => $service->service_name ?: $service->service?->name,
                'sub_services' => $service->subServices->map(fn ($sub) => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                ])->values(),
            ])->values();

        return response()->json([
            'status' => 'success',
            'rates' => $rates,
            'session_types' => $rates->pluck('session_type')->filter()->unique()->values()
                ->whenEmpty(fn () => collect(['One Time', 'Monthly', 'Quarterly', 'Free Hand']))
                ->values(),
            'services' => $services,
            'can_create' => $services->isNotEmpty(),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function rateShow(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $rate = Rate::with(['professionalService.service', 'subService'])
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Rate not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'rate' => $this->ratePayload($rate),
        ]);
    }

    public function availabilityIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        $query = Availability::with('slots')->where('professional_id', $professional->id);

        if ($request->filled('search_month')) {
            $query->where('month', strtolower((string) $request->input('search_month')));
        }

        $rows = $query->orderBy('month')->get();
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $month = Carbon::now(ExpertBookingCatalog::SLOT_TIMEZONE)->startOfMonth()->addMonths($i);
            $months[] = [
                'value' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
            ];
        }

        return response()->json([
            'status' => 'success',
            'availability' => $rows->map(fn (Availability $row) => $this->availabilityPayload($row))->values(),
            'available_months' => $rows->pluck('month')->filter()->values(),
            'selectable_months' => $months,
            'session_durations' => [30, 45, 60, 90, 120],
            'timezone' => ExpertBookingCatalog::SLOT_TIMEZONE,
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function availabilityShow(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = Availability::with('slots')
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Availability not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'availability' => $this->availabilityPayload($row),
        ]);
    }

    public function otherInformationIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $records = ProfessionalOtherInformation::query()
            ->where('professional_id', $professional->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (ProfessionalOtherInformation $row) => $this->otherInformationPayload($row))
            ->values();

        return response()->json([
            'status' => 'success',
            'records' => $records,
            'can_create' => $records->isEmpty(),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function otherInformationShow(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = ProfessionalOtherInformation::query()
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Record not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'record' => $this->otherInformationPayload($row),
        ]);
    }

    public function otherInformationStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        if (ProfessionalOtherInformation::query()->where('professional_id', $professional->id)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Other Information already exists. Edit the existing entry instead.',
            ], 409);
        }

        $row = $this->saveOtherInformation(new ProfessionalOtherInformation(), $this->validateOtherInformation($request), $professional->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Other Information saved successfully.',
            'record' => $this->otherInformationPayload($row),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ], 201);
    }

    public function otherInformationUpdate(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = ProfessionalOtherInformation::query()
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Record not found.'], 404);
        }

        $row = $this->saveOtherInformation($row, $this->validateOtherInformation($request), $professional->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Other Information updated successfully.',
            'record' => $this->otherInformationPayload($row),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function otherInformationDestroy(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = ProfessionalOtherInformation::query()
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Record not found.'], 404);
        }
        $row->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Other Information deleted successfully.',
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function appointmentsIndex(Request $request): JsonResponse
    {
        $professionalId = $this->professional($request)->id;

        $query = Booking::with('timedates')
            ->where('professional_id', $professionalId)
            ->orderByDesc('booking_date');

        $perPage = min(max((int) $request->input('per_page', 15), 1), 50);
        $page = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'status' => 'success',
            'appointments' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function appointmentsShow(Request $request, int $booking): JsonResponse
    {
        $professionalId = $this->professional($request)->id;

        $appointment = Booking::with('timedates')
            ->where('professional_id', $professionalId)
            ->where('id', $booking)
            ->first();

        if (! $appointment) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'appointment' => $appointment,
        ]);
    }

    public function updateAppointmentStatus(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        $validated = $request->validate([
            'booking_id' => 'required|integer',
            'date' => 'required|date',
            'slot' => 'required|string',
            'remarks' => 'nullable|string',
            'status' => 'required|in:completed,pending',
        ]);

        $booking = Booking::find($validated['booking_id']);

        if (! $booking || (int) $booking->professional_id !== (int) $professional->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found.',
            ], 404);
        }

        $timedate = BookingTimedate::where('booking_id', $validated['booking_id'])
            ->where('date', $validated['date'])
            ->first();

        if (! $timedate) {
            return response()->json([
                'status' => 'error',
                'message' => 'Time slot not found.',
            ], 404);
        }

        $slots = explode(',', (string) $timedate->time_slot);
        if (! in_array($validated['slot'], $slots, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Slot not found in booking.',
            ], 422);
        }

        $timedate->status = $validated['status'];
        $timedate->remarks = $validated['remarks'] ?? null;
        $timedate->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Appointment status updated.',
            'timedate' => $timedate,
        ]);
    }

    public function notificationsIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $perPage = min(max((int) $request->input('per_page', 20), 1), 50);

        $query = $professional->notifications();

        if ($request->input('filter') === 'unread') {
            $query->whereNull('read_at');
        }

        $page = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'status' => 'success',
            'notifications' => $page->getCollection()->map(fn (DatabaseNotification $n) => $this->notificationPayload($n))->values(),
            'unread_count' => $professional->unreadNotifications()->count(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function markNotificationRead(Request $request, string $notificationId): JsonResponse
    {
        $professional = $this->professional($request);

        $notification = $professional->notifications()->where('id', $notificationId)->first();

        if (! $notification) {
            return response()->json([
                'status' => 'error',
                'message' => 'Notification not found.',
            ], 404);
        }

        $notification->markAsRead();

        return response()->json([
            'status' => 'success',
            'notification' => $this->notificationPayload($notification->refresh()),
            'unread_count' => $professional->unreadNotifications()->count(),
        ]);
    }

    public function applicationStatus(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        return response()->json([
            'status' => 'success',
            'application_status' => $professional->status,
            'active' => (bool) $professional->active,
        ]);
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();

        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }

        return $professional;
    }

    private function photoUrl(?string $path): ?string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }
        if (Str::startsWith($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }
        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return asset('storage/'.$path);
    }

    /**
     * @return array<string, mixed>
     */
    private function profilePayload(Profile $profile): array
    {
        $gallery = method_exists($profile, 'getGalleryArrayAttribute')
            ? array_values($profile->gallery_array ?? [])
            : [];

        return [
            'id' => $profile->id,
            'name' => $profile->name,
            'phone' => $profile->phone,
            'email' => $profile->email,
            'specialization' => $profile->specialization,
            'experience' => $profile->experience,
            'starting_price' => $profile->starting_price,
            'address' => $profile->address,
            'education' => $profile->education,
            'education2' => $profile->education2,
            'comments' => $profile->comments,
            'bio' => $profile->getAttribute('bio'),
            'photo' => $profile->photo,
            'photo_url' => $this->photoUrl($profile->photo),
            'gallery' => collect($gallery)->values()->map(fn ($path, $index) => [
                'index' => $index,
                'path' => (string) $path,
                'url' => $this->photoUrl((string) $path),
            ])->all(),
            'gst_number' => $profile->gst_number,
            'gst_address' => $profile->gst_address,
            'state_code' => $profile->state_code,
            'state_name' => $profile->state_name,
            'account_holder_name' => $profile->account_holder_name,
            'bank_name' => $profile->bank_name,
            'account_number' => $profile->account_number,
            'ifsc_code' => $profile->ifsc_code,
            'account_type' => $profile->account_type,
            'bank_branch' => $profile->bank_branch,
            'updated_at' => $profile->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documentPayload(Profile $profile): array
    {
        $items = [
            ['kind' => 'qualification', 'label' => 'Qualification document', 'path' => $profile->qualification_document],
            ['kind' => 'id_proof', 'label' => 'ID proof', 'path' => $profile->id_proof_document],
            ['kind' => 'gst_certificate', 'label' => 'GST certificate', 'path' => $profile->gst_certificate],
            ['kind' => 'bank_document', 'label' => 'Bank document', 'path' => $profile->bank_document],
        ];

        return collect($items)->map(fn (array $item) => [
            'kind' => $item['kind'],
            'label' => $item['label'],
            'present' => filled($item['path']),
            'file_name' => filled($item['path']) ? basename((string) $item['path']) : null,
            'mime' => null,
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationPayload(DatabaseNotification $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $bookingId = $data['booking_id'] ?? $data['bookingId'] ?? null;
        $destination = $data['destination'] ?? null;
        if (! $destination && $bookingId) {
            $destination = 'bookings';
        }

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => (string) ($data['title'] ?? $data['subject'] ?? 'Notification'),
            'message' => $data['message'] ?? $data['body'] ?? null,
            'kind' => $data['kind'] ?? null,
            'service_name' => $data['service_name'] ?? null,
            'additional_service_id' => isset($data['additional_service_id']) ? (int) $data['additional_service_id'] : null,
            'booking_id' => $bookingId !== null ? (int) $bookingId : null,
            'event_id' => isset($data['event_id']) ? (int) $data['event_id'] : null,
            'destination' => $destination,
            'read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function servicePayload(ProfessionalService $service): array
    {
        $features = $service->features;
        if (is_string($features)) {
            $decoded = json_decode($features, true);
            $features = is_array($decoded) ? $decoded : array_values(array_filter(array_map('trim', explode(',', $features))));
        }

        return [
            'id' => $service->id,
            'service_id' => $service->service_id,
            'service_name' => $service->service_name ?: $service->service?->name,
            'duration' => $service->duration !== null ? (int) $service->duration : null,
            'features' => is_array($features) ? array_values($features) : [],
            'tags' => $service->tags,
            'requirements' => $service->requirements,
            'image_path' => $service->image_path,
            'sub_services' => $service->subServices->map(fn ($sub) => [
                'id' => $sub->id,
                'name' => $sub->name,
            ])->values(),
            'can_delete' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ratePayload(Rate $rate): array
    {
        $features = $rate->features;
        if (is_string($features)) {
            $decoded = json_decode($features, true);
            $features = is_array($decoded) ? $decoded : [];
        }

        return [
            'id' => $rate->id,
            'professional_service_id' => $rate->professional_service_id,
            'service_id' => $rate->service_id,
            'service_name' => $rate->professionalService?->service_name ?: $rate->professionalService?->service?->name,
            'sub_service_id' => $rate->sub_service_id,
            'sub_service_name' => $rate->subService?->name,
            'session_type' => (string) $rate->session_type,
            'num_sessions' => (int) $rate->num_sessions,
            'rate_per_session' => round((float) $rate->rate_per_session, 2),
            'final_rate' => round((float) $rate->final_rate, 2),
            'features' => is_array($features) ? array_values($features) : [],
            'legacy_unlinked' => empty($rate->professional_service_id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function availabilityPayload(Availability $row): array
    {
        $month = (string) $row->month;
        $label = $month;
        try {
            $label = Carbon::createFromFormat(strlen($month) === 7 ? 'Y-m' : 'M', $month)->format('F Y');
        } catch (\Throwable) {
            $label = ucfirst($month);
        }

        return [
            'id' => $row->id,
            'month' => $month,
            'month_label' => $label,
            'session_duration' => (int) $row->session_duration,
            'slots' => $row->slots->map(fn ($slot) => [
                'id' => $slot->id,
                'weekday' => (string) ($slot->weekday ?: ''),
                'start_time' => substr((string) $slot->start_time, 0, 5),
                'end_time' => substr((string) $slot->end_time, 0, 5),
            ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function otherInformationPayload(ProfessionalOtherInformation $row): array
    {
        $education = $row->education;
        if (is_string($education)) {
            $education = json_decode($education, true);
        }
        $education = is_array($education) ? $education : [];
        $services = $row->requested_service;
        if (is_string($services)) {
            $services = json_decode($services, true);
        }
        $prices = $row->price;
        if (is_string($prices)) {
            $prices = json_decode($prices, true);
        }

        return [
            'id' => $row->id,
            'sub_heading' => $row->sub_heading,
            'requested_service' => array_values(is_array($services) ? $services : []),
            'price' => array_values(is_array($prices) ? $prices : []),
            'education_statement' => $row->education_statement ?: $row->statement,
            'college_name' => array_values(is_array($education['college_name'] ?? null) ? $education['college_name'] : []),
            'degree' => array_values(is_array($education['degree'] ?? null) ? $education['degree'] : []),
            'specializations' => array_values(is_array($row->specializations) ? $row->specializations : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateOtherInformation(Request $request): array
    {
        return $request->validate([
            'sub_heading' => 'required|string|max:255',
            'requested_service' => 'required|array|min:1|max:20',
            'requested_service.*' => 'required|string|max:255',
            'price' => 'required|array|min:1|max:20',
            'price.*' => 'required|numeric|min:0|max:999999999.99',
            'education_statement' => 'nullable|string|max:5000',
            'college_name' => 'nullable|array|max:20',
            'college_name.*' => 'nullable|string|max:255',
            'degree' => 'nullable|array|max:20',
            'degree.*' => 'nullable|string|max:255',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function saveOtherInformation(ProfessionalOtherInformation $info, array $validated, int $professionalId): ProfessionalOtherInformation
    {
        $info->professional_id = $professionalId;
        $info->sub_heading = $validated['sub_heading'];
        $info->requested_service = array_values($validated['requested_service']);
        $info->price = array_values($validated['price']);
        $info->education_statement = $validated['education_statement'] ?? null;
        $info->education = [
            'college_name' => array_values($validated['college_name'] ?? []),
            'degree' => array_values($validated['degree'] ?? []),
        ];
        $info->save();

        return $info;
    }

    /**
     * @return array<string, bool>
     */
    private function setupSlice(Professional $professional): array
    {
        $id = $professional->id;
        $hasServices = ProfessionalService::where('professional_id', $id)->exists();
        $hasRates = Rate::where('professional_id', $id)->exists();
        $hasAvailability = Availability::where('professional_id', $id)->exists();
        $hasRequested = ProfessionalOtherInformation::where('professional_id', $id)->exists();

        return [
            'has_services' => $hasServices,
            'has_rates' => $hasRates,
            'has_availability' => $hasAvailability,
            'has_requested_services' => $hasRequested,
            'complete' => $hasServices && $hasRates && $hasAvailability && $hasRequested,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function eligibilitySlice(Professional $professional): array
    {
        $blockReason = app(ExpertCategoryRegistry::class)->bookingBlockReason($professional);

        return [
            'publicly_visible' => $professional->status === 'accepted' && (bool) $professional->active && $blockReason === null,
            'booking_eligible' => $blockReason === null,
            'booking_block_reason' => $blockReason,
            'mapping_review' => false,
            'preview_banner' => $blockReason ? [
                'label' => 'Not booking eligible',
                'detail' => $blockReason,
            ] : null,
        ];
    }
}