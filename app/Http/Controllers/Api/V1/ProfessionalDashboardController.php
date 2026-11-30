<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Availability;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Profile;
use App\Models\Rate;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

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

        return response()->json([
            'status' => 'success',
            'counts' => [
                'total_bookings' => (clone $bookingsQuery)->count(),
                'new_bookings_24h' => (clone $bookingsQuery)->where('created_at', '>=', $yesterday)->count(),
                'active_clients' => (clone $bookingsQuery)->distinct('user_id')->count('user_id'),
                'pending_sessions' => $pendingSessionCount,
                'pending_sessions_today' => $todayPendingSessionCount,
            ],
            'setup' => [
                'has_services' => ProfessionalService::where('professional_id', $professionalId)->exists(),
                'has_rates' => Rate::where('professional_id', $professionalId)->exists(),
                'has_availability' => Availability::where('professional_id', $professionalId)->exists(),
            ],
        ]);
    }

    public function showProfile(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $profile = Profile::where('professional_id', $professional->id)->first();

        return response()->json([
            'status' => 'success',
            'professional' => [
                'id' => $professional->id,
                'name' => $professional->name,
                'email' => $professional->email,
                'phone' => $professional->phone,
            ],
            'profile' => $profile ? $this->profilePayload($profile) : null,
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

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully.',
            'profile' => $this->profilePayload($profile->fresh()),
        ]);
    }

    public function servicesIndex(Request $request): JsonResponse
    {
        $professionalId = $this->professional($request)->id;

        $services = ProfessionalService::with(['service', 'subServices'])
            ->where('professional_id', $professionalId)
            ->get();

        return response()->json([
            'status' => 'success',
            'services' => $services,
        ]);
    }

    public function ratesIndex(Request $request): JsonResponse
    {
        $professionalId = $this->professional($request)->id;

        $rates = Rate::where('professional_id', $professionalId)
            ->whereHas('professionalService', fn ($query) => $query->where('professional_id', $professionalId))
            ->with(['professionalService.service', 'subService'])
            ->get();

        return response()->json([
            'status' => 'success',
            'rates' => $rates,
        ]);
    }

    public function availabilityIndex(Request $request): JsonResponse
    {
        $professionalId = $this->professional($request)->id;

        $query = Availability::with('slots')->where('professional_id', $professionalId);

        if ($request->filled('search_month')) {
            $query->where('month', strtolower((string) $request->input('search_month')));
        }

        return response()->json([
            'status' => 'success',
            'availability' => $query->get(),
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

    /**
     * @return array<string, mixed>
     */
    private function profilePayload(Profile $profile): array
    {
        return [
            'id' => $profile->id,
            'name' => $profile->name,
            'phone' => $profile->phone,
            'email' => $profile->email,
            'specialization' => $profile->specialization,
            'experience' => $profile->experience,
            'address' => $profile->address,
            'education' => $profile->education,
            'education2' => $profile->education2,
            'comments' => $profile->comments,
            'photo' => $profile->photo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationPayload(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'data' => $notification->data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}