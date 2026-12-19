<?php

namespace App\Services\Professional;

use App\Models\AllEvent;
use App\Models\EventBooking;
use App\Models\EventDetail;
use App\Models\Professional;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfessionalEventManager
{
    public const EVENT_STATUSES = ['pending', 'approved', 'rejected'];

    public const PAID_STATUSES = ['paid', 'success'];

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Request $request, Professional $professional): array
    {
        $query = $this->ownedEventsQuery($professional)->withCount('bookings');
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');

        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('heading', 'like', "%{$search}%")
                    ->orWhere('mini_heading', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%");
            });
        }

        if (in_array($status, self::EVENT_STATUSES, true)) {
            $query->where('status', $status);
        }

        if ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->input('to_date'));
        }

        $events = $query->orderByDesc('created_at')->paginate(10)->appends($request->query());
        $base = $this->ownedEventsQuery($professional);

        return [
            'events' => $events->getCollection()->map(fn (AllEvent $event) => $this->presentListItem($event))->values(),
            'statistics' => [
                'total' => (clone $base)->count(),
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'approved' => (clone $base)->where('status', 'approved')->count(),
                'rejected' => (clone $base)->where('status', 'rejected')->count(),
            ],
            'statuses' => self::EVENT_STATUSES,
            'has_any_events' => (clone $base)->exists(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
                'per_page' => $events->perPage(),
                'total' => $events->total(),
            ],
        ];
    }

    public function findOwned(Professional $professional, int $eventId): AllEvent
    {
        $event = $this->ownedEventsQuery($professional)
            ->with(['eventDetails'])
            ->withCount('bookings')
            ->find($eventId);

        if (! $event) {
            throw new ProfessionalModuleException('Event not found.', 404);
        }

        return $event;
    }

    public function recentDuplicate(Professional $professional, Request $request): ?AllEvent
    {
        return $this->ownedEventsQuery($professional)
            ->where('heading', trim((string) $request->input('heading', '')))
            ->where('date', (string) $request->input('date', ''))
            ->where('time', (string) $request->input('time', ''))
            ->where('starting_fees', (float) $request->input('starting_fees', 0))
            ->where('created_at', '>=', now()->subSeconds(8))
            ->latest('id')
            ->first();
    }

    public function assertEditable(AllEvent $event): void
    {
        if ($event->status === 'approved') {
            throw new ProfessionalModuleException('Cannot edit approved events. Please contact admin if changes are needed.', 422);
        }
    }

    public function assertDeletable(AllEvent $event): void
    {
        if ($event->status === 'approved') {
            throw new ProfessionalModuleException('Cannot delete approved events. Please contact admin if removal is needed.', 422);
        }
        if ($this->paidBookingCount($event) > 0) {
            throw new ProfessionalModuleException('This event has paid bookings and cannot be deleted.', 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function presentListItem(AllEvent $event): array
    {
        $detail = $event->relationLoaded('eventDetails')
            ? $event->eventDetails->sortByDesc('id')->first()
            : $event->eventDetails()->latest('id')->first();

        return [
            'id' => $event->id,
            'heading' => $event->heading,
            'mini_heading' => $event->mini_heading,
            'short_description' => $event->short_description,
            'date' => $event->date,
            'time' => $event->time,
            'starting_fees' => is_numeric($event->starting_fees) ? (float) $event->starting_fees : null,
            'status' => $event->status,
            'status_label' => ucfirst((string) $event->status),
            'card_image' => $event->card_image,
            'card_image_url' => $this->publicUrl($event->card_image),
            'meet_link' => $event->meet_link,
            'booking_count' => (int) ($event->bookings_count ?? $event->bookings()->count()),
            'has_details' => (bool) $detail,
            'detail_id' => $detail?->id,
            'event_mode' => $detail?->event_mode,
            'city' => $detail?->city,
            'can_edit' => $event->status !== 'approved',
            'can_delete' => $event->status !== 'approved' && $this->paidBookingCount($event) === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetails(AllEvent $event): array
    {
        $event->loadMissing('eventDetails');
        $detail = $event->eventDetails->sortByDesc('id')->first();
        $bookings = EventBooking::query()->where('event_id', $event->id);
        $paid = (clone $bookings)->whereIn('payment_status', self::PAID_STATUSES);
        $paidAmount = (float) (clone $paid)->sum('total_price');

        return [
            ...$this->presentListItem($event),
            'admin_notes' => $event->admin_notes,
            'show_on_homepage' => (bool) $event->show_on_homepage,
            'approved_at' => $event->approved_at?->toDateString(),
            'created_at' => $event->created_at?->toDateString(),
            'publicly_visible' => $event->status === 'approved',
            'booking_eligible' => $event->status === 'approved',
            'details' => $detail ? $this->presentEventDetail($detail) : null,
            'bookings' => [
                'count' => (clone $bookings)->count(),
                'paid_count' => (clone $paid)->count(),
                'paid_amount' => $paidAmount,
                'persons' => (int) (clone $paid)->sum('persons'),
            ],
            'capacity' => null,
            'available_capacity' => null,
            'earnings' => null,
            'missing_website_fields' => [
                'capacity' => 'Website events do not store a capacity or remaining-seat limit.',
                'earnings' => 'Website professional events do not calculate platform margin or professional earnings.',
                'attachments' => 'Website event cards support one image. Banner and gallery images belong to event details.',
            ],
            'actions' => [
                'can_edit' => $event->status !== 'approved',
                'can_delete' => $event->status !== 'approved' && $this->paidBookingCount($event) === 0,
                'can_add_details' => $detail === null,
                'can_edit_details' => $detail !== null,
                'can_set_meet_link' => false,
                'can_approve' => false,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detailsIndex(Request $request, Professional $professional): array
    {
        $query = EventDetail::query()
            ->with('event')
            ->whereHas('event', function ($eventQuery) use ($professional) {
                $eventQuery->where('created_by_type', 'professional')
                    ->where('professional_id', $professional->id);
            });

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('event_type', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('event_mode', 'like', "%{$search}%")
                    ->orWhereHas('event', fn ($eventQuery) => $eventQuery->where('heading', 'like', "%{$search}%"));
            });
        }

        $details = $query->latest()->paginate(10)->appends($request->query());
        $withoutDetails = $this->ownedEventsQuery($professional)
            ->whereDoesntHave('eventDetails')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (AllEvent $event) => [
                'id' => $event->id,
                'heading' => $event->heading,
                'date' => $event->date,
                'short_description' => $event->short_description,
                'mini_heading' => $event->mini_heading,
                'starting_fees' => is_numeric($event->starting_fees) ? (float) $event->starting_fees : null,
            ])
            ->values();

        return [
            'details' => $details->getCollection()->map(fn (EventDetail $detail) => $this->presentEventDetail($detail))->values(),
            'events_without_details' => $withoutDetails,
            'meta' => [
                'current_page' => $details->currentPage(),
                'last_page' => $details->lastPage(),
                'per_page' => $details->perPage(),
                'total' => $details->total(),
            ],
        ];
    }

    public function findOwnedDetail(Professional $professional, int $detailId): EventDetail
    {
        $detail = EventDetail::query()
            ->with('event')
            ->whereHas('event', function ($eventQuery) use ($professional) {
                $eventQuery->where('created_by_type', 'professional')
                    ->where('professional_id', $professional->id);
            })
            ->find($detailId);

        if (! $detail) {
            throw new ProfessionalModuleException('Event details not found.', 404);
        }

        if ($detail->creator_type === 'professional' && (int) $detail->creator_id !== (int) $professional->id) {
            throw new ProfessionalModuleException('Unauthorized access to this event detail.', 403);
        }

        return $detail;
    }

    public function existingDetailForEvent(Professional $professional, int $eventId): ?EventDetail
    {
        $this->findOwned($professional, $eventId);

        return EventDetail::query()->where('event_id', $eventId)->latest('id')->first();
    }

    public function assertDetailDeletable(EventDetail $detail): void
    {
        $event = $detail->event;
        if ($event && $this->paidBookingCount($event) > 0) {
            throw new ProfessionalModuleException('This event has paid bookings. Event details cannot be deleted.', 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function presentEventDetail(EventDetail $detail): array
    {
        $detail->loadMissing('event');

        return [
            'id' => $detail->id,
            'event_id' => $detail->event_id,
            'event_heading' => $detail->event?->heading,
            'event_status' => $detail->event?->status,
            'event_type' => $detail->event_type,
            'event_details' => $detail->event_details,
            'starting_date' => $detail->starting_date?->toDateString() ?? (is_string($detail->starting_date) ? $detail->starting_date : null),
            'time' => $detail->time,
            'starting_fees' => is_numeric($detail->starting_fees) ? (float) $detail->starting_fees : null,
            'event_mode' => $detail->event_mode,
            'city' => $detail->city,
            'banner_images' => $this->imagePayload($detail->banner_image),
            'gallery_images' => $this->imagePayload($detail->event_gallery),
            'meeting_link' => $detail->meeting_link,
            'landmark' => $detail->landmark,
            'created_at' => $detail->created_at?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function bookingsPayload(Request $request, Professional $professional): array
    {
        $eventIds = $this->ownedEventsQuery($professional)->pluck('id');
        $query = EventBooking::query()->with(['user', 'event'])->whereIn('event_id', $eventIds);

        if ($request->filled('event_id')) {
            $eventId = (int) $request->input('event_id');
            $this->findOwned($professional, $eventId);
            $query->where('event_id', $eventId);
        }

        if ($request->filled('search_name') || $request->filled('search')) {
            $search = trim((string) $request->input('search_name', $request->input('search', '')));
            $query->where(function ($inner) use ($search) {
                $inner->where('event_name', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('search_date_from') && $request->filled('search_date_to')) {
            $query->whereBetween('event_date', [$request->input('search_date_from'), $request->input('search_date_to')]);
        } elseif ($request->filled('search_date_from')) {
            $query->where('event_date', '>=', $request->input('search_date_from'));
        } elseif ($request->filled('search_date_to')) {
            $query->where('event_date', '<=', $request->input('search_date_to'));
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->input('payment_status'));
        }
        if ($request->filled('event_type')) {
            $query->where('type', $request->input('event_type'));
        }

        $bookings = $query->latest('created_at')->paginate(15)->appends($request->query());

        return [
            'bookings' => $bookings->getCollection()->map(fn (EventBooking $booking) => $this->presentBooking($booking))->values(),
            'payment_statuses' => EventBooking::query()->whereIn('event_id', $eventIds)->distinct()->pluck('payment_status')->filter()->values(),
            'event_types' => EventBooking::query()->whereIn('event_id', $eventIds)->distinct()->pluck('type')->filter()->values(),
            'has_any_bookings' => EventBooking::query()->whereIn('event_id', $eventIds)->exists(),
            'status_supported' => Schema::hasColumn('event_bookings', 'status'),
            'meta' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
            ],
        ];
    }

    public function findOwnedBooking(Professional $professional, int $bookingId): EventBooking
    {
        $eventIds = $this->ownedEventsQuery($professional)->pluck('id');
        $booking = EventBooking::query()
            ->with(['user', 'event'])
            ->whereIn('event_id', $eventIds)
            ->find($bookingId);

        if (! $booking) {
            throw new ProfessionalModuleException('Event booking not found.', 404);
        }

        return $booking;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentBooking(EventBooking $booking): array
    {
        $payment = strtolower((string) ($booking->payment_status ?? ''));
        $derivedStatus = in_array($payment, self::PAID_STATUSES, true) ? 'confirmed' : 'pending';
        $storedStatus = Schema::hasColumn('event_bookings', 'status') ? ($booking->status ?? null) : null;
        $status = is_string($storedStatus) && $storedStatus !== '' ? $storedStatus : $derivedStatus;

        return [
            'id' => $booking->id,
            'event_id' => $booking->event_id,
            'event_name' => $booking->event_name ?: $booking->event?->heading,
            'event_date' => $booking->event_date?->toDateString() ?? $booking->event?->date,
            'event_type' => $booking->type,
            'location' => $booking->location,
            'persons' => $booking->persons,
            'phone' => $booking->phone ?: $booking->user?->mobile,
            'price' => is_numeric($booking->price) ? (float) $booking->price : null,
            'total_price' => is_numeric($booking->total_price) ? (float) $booking->total_price : null,
            'payment_status' => $booking->payment_status,
            'booking_status' => $status,
            'booking_status_source' => $storedStatus ? 'stored' : 'payment',
            'order_id' => $booking->order_id,
            'payment_failure_reason' => $booking->payment_failure_reason,
            'booked_at' => $booking->created_at?->toIso8601String(),
            'meet_link' => $booking->event?->meet_link,
            'customer' => [
                'id' => $booking->user?->id,
                'name' => $booking->user?->name,
                'email' => $booking->user?->email,
                'phone' => $booking->phone ?: $booking->user?->mobile,
            ],
            'actions' => [
                'can_mark_paid' => false,
                'can_update_payment_status' => false,
                'can_confirm' => false,
                'can_cancel' => false,
                'can_complete' => false,
            ],
            'action_block_reason' => 'Professionals cannot mark event payments as paid. Booking status changes are shown on the website, but the current event_bookings table cannot store them.',
        ];
    }

    public function paidBookingCount(AllEvent $event): int
    {
        return EventBooking::query()
            ->where('event_id', $event->id)
            ->whereIn('payment_status', self::PAID_STATUSES)
            ->count();
    }

    private function ownedEventsQuery(Professional $professional)
    {
        return AllEvent::query()
            ->where('professional_id', $professional->id)
            ->where('created_by_type', 'professional');
    }

    /**
     * @return list<array{path: string, url: ?string}>
     */
    private function imagePayload(mixed $images): array
    {
        $paths = $this->imagePaths($images);
        $payload = [];
        foreach ($paths as $path) {
            $payload[] = [
                'path' => $path,
                'url' => $this->publicUrl($path),
            ];
        }

        return $payload;
    }

    /**
     * @return list<string>
     */
    private function imagePaths(mixed $images): array
    {
        if (is_string($images)) {
            $decoded = json_decode($images, true);
            $images = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($images)) {
            return [];
        }

        $paths = [];
        foreach ($images as $image) {
            if (is_string($image) && $image !== '') {
                $nested = json_decode($image, true);
                if (is_array($nested)) {
                    $paths = array_merge($paths, $this->imagePaths($nested));
                } else {
                    $paths[] = $image;
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private function publicUrl(?string $path): ?string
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
}
