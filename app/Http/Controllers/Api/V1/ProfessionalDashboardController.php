<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\ProfessionalRejection;
use App\Models\ProfessionalService;
use App\Services\Dashboard\ProfessionalDashboardStats;
use App\Services\Professional\ProfessionalAdminChatManager;
use App\Services\Professional\ProfessionalBookingChatManager;
use App\Services\Professional\ProfessionalDocumentAccess;
use App\Services\Professional\ProfessionalPlanManager;
use App\Services\Professional\ProfessionalProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class ProfessionalDashboardController extends Controller
{
    public function summary(
        Request $request,
        ProfessionalDashboardStats $stats,
        ProfessionalBookingChatManager $bookingChats,
        ProfessionalAdminChatManager $adminChats,
        ProfessionalPlanManager $plans,
    ): JsonResponse {
        $professional = $this->professional($request);
        $stats->pruneExpiredNotifications($professional);
        $payload = $stats->for($professional, $request->getSchemeAndHttpHost());
        $bookingUnread = $bookingChats->unreadCount($professional);
        $adminUnread = $adminChats->unreadCount($professional);

        return response()->json([
            'status' => 'success',
            'professional' => $payload['professional'],
            'eligibility' => $payload['eligibility'],
            'counts' => $payload['counts'],
            'earnings' => $payload['earnings'],
            'setup' => $payload['setup'],
            'margins' => $payload['margins'],
            'subscription' => $plans->dashboardSnapshot($professional),
            'unread_count' => $professional->unreadNotifications()->count(),
            'chat_unread_count' => $bookingUnread + $adminUnread,
            'booking_chat_unread_count' => $bookingUnread,
            'admin_chat_unread_count' => $adminUnread,
        ]);
    }

    public function showProfile(Request $request, ProfessionalProfileService $profiles): JsonResponse
    {
        $professional = $this->professional($request);

        return response()->json([
            'status' => 'success',
            ...$profiles->ownerPayload($professional, $request->getSchemeAndHttpHost()),
        ]);
    }

    public function updateProfile(Request $request, ProfessionalProfileService $profiles): JsonResponse
    {
        $professional = $this->professional($request);
        $profiles->update($request, $professional);

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully!',
            ...$profiles->ownerPayload($professional->fresh(), $request->getSchemeAndHttpHost()),
        ]);
    }

    public function previewProfile(Request $request, ProfessionalProfileService $profiles): JsonResponse
    {
        $professional = $this->professional($request);

        return response()->json([
            'status' => 'success',
            ...$profiles->previewPayload($professional),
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

    public function appointmentsIndex(Request $request, \App\Services\Professional\ProfessionalBookingManager $bookings): JsonResponse
    {
        $payload = $bookings->listPayload($request, $this->professional($request));

        return response()->json([
            'status' => 'success',
            'appointments' => $payload['bookings'],
            'meta' => $payload['meta'],
        ]);
    }

    public function appointmentsShow(Request $request, int $booking, \App\Services\Professional\ProfessionalBookingManager $bookings): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'appointment' => $bookings->presentDetails($bookings->findOwned($this->professional($request), $booking)),
            ]);
        } catch (\App\Services\Professional\ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    public function updateAppointmentStatus(Request $request, \App\Services\Professional\ProfessionalBookingManager $bookings): JsonResponse
    {
        try {
            $result = $bookings->updateStatus($request, $this->professional($request));

            return response()->json([
                'status' => 'success',
                'message' => 'Appointment status updated.',
                'booking' => $result['booking'],
                'counts' => $result['counts'],
            ]);
        } catch (\App\Services\Professional\ProfessionalModuleException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->status);
        }
    }

    public function notificationsIndex(Request $request, ProfessionalDashboardStats $stats): JsonResponse
    {
        $professional = $this->professional($request);
        $stats->pruneExpiredNotifications($professional);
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

    public function applicationStatus(Request $request, ProfessionalDocumentAccess $documents): JsonResponse
    {
        $professional = $this->professional($request);
        $professional->loadMissing('profile');
        $rejectionReason = null;

        if ($professional->status === 'rejected') {
            $rejectionReason = ProfessionalRejection::query()
                ->where('professional_id', $professional->id)
                ->latest('created_at')
                ->value('reason');
        }

        return response()->json([
            'status' => 'success',
            'application_status' => $professional->status,
            'active' => (bool) $professional->active,
            'rejection_reason' => $rejectionReason,
            'documents' => $documents->metadataFor($professional),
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
    private function notificationPayload(DatabaseNotification $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $text = fn ($value) => is_string($value) && trim($value) !== '' ? trim(strip_tags($value)) : null;
        $type = (string) $notification->type;
        $additionalServiceId = isset($data['additional_service_id']) && is_numeric($data['additional_service_id'])
            ? (int) $data['additional_service_id']
            : null;
        $bookingId = isset($data['booking_id']) && is_numeric($data['booking_id']) ? (int) $data['booking_id'] : null;
        $eventId = isset($data['event_id']) && is_numeric($data['event_id']) ? (int) $data['event_id'] : null;
        $destination = $this->notificationDestination($type, $additionalServiceId, $bookingId, $eventId, $text($data['type'] ?? null));

        return [
            'id' => $notification->id,
            'type' => $type,
            'title' => $text($data['title'] ?? null) ?? $this->fallbackNotificationTitle($type),
            'message' => $text($data['message'] ?? null),
            'kind' => $text($data['type'] ?? null),
            'service_name' => $text($data['service_name'] ?? null),
            'additional_service_id' => $additionalServiceId,
            'booking_id' => $bookingId,
            'event_id' => $eventId,
            'destination' => $destination,
            'data' => $data,
            'read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    private function notificationDestination(string $type, ?int $additionalServiceId, ?int $bookingId, ?int $eventId, ?string $kind): ?string
    {
        if ($additionalServiceId !== null || str_contains($type, 'AdditionalServiceNotification')) {
            return 'additional_services';
        }

        if (
            $kind === 'new_chat_message'
            || str_contains($type, 'NewChatMessage')
        ) {
            return 'messages';
        }

        if (
            $kind === 'event_booking'
            || str_contains($type, 'EventBookingNotification')
        ) {
            return 'event_bookings';
        }

        if (
            $eventId !== null
            || $kind === 'new_professional_event'
            || str_contains($type, 'NewProfessionalEvent')
        ) {
            return 'events';
        }

        if (
            $bookingId !== null
            || str_contains($type, 'AppointmentRescheduled')
            || str_contains($type, 'MeetingLinkReadyNotification')
            || str_contains($type, 'MeetingReminderNotification')
        ) {
            return 'bookings';
        }

        if (str_contains($type, 'NewChatMessage')) {
            return 'messages';
        }

        return null;
    }

    private function fallbackNotificationTitle(string $type): string
    {
        return match (true) {
            str_contains($type, 'AppointmentRescheduled') => 'Appointment Rescheduled',
            str_contains($type, 'MeetingLinkReadyNotification') => 'Meeting link ready',
            str_contains($type, 'MeetingReminderNotification') => 'Upcoming meeting',
            str_contains($type, 'AdditionalServiceNotification') => 'Additional service update',
            str_contains($type, 'EventBookingNotification') => 'Event booking update',
            str_contains($type, 'NewProfessionalEvent') => 'Event update',
            str_contains($type, 'NewChatMessage') => 'New support message',
            default => 'Update',
        };
    }
}