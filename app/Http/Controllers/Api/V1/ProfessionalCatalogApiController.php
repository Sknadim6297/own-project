<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\AllEvent;
use App\Models\Availability;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\EventBooking;
use App\Models\EventDetail;
use App\Models\ExpertCategory;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\ProfessionalPlanPurchase;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Models\Review;
use App\Models\Service;
use App\Services\ExpertCategoryRegistry;
use App\Services\Payments\RazorpayPaymentGuard;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfessionalCatalogApiController extends Controller
{
    public function reviewsIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $query = Review::query()->with('user')->where('professional_id', $professional->id);
        if ($request->filled('rating')) {
            $query->where('rating', (int) $request->query('rating'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', (string) $request->query('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', (string) $request->query('end_date'));
        }

        $page = $query->orderByDesc('created_at')->paginate(10);
        $base = Review::query()->where('professional_id', $professional->id);
        $total = (clone $base)->count();
        $average = round((float) ((clone $base)->avg('rating') ?? 0), 2);
        $distribution = [];
        for ($rating = 5; $rating >= 1; $rating--) {
            $count = (clone $base)->where('rating', $rating)->count();
            $distribution[] = [
                'rating' => $rating,
                'count' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }
        $approved = Review::query()->where('professional_id', $professional->id)->where('is_approved', true);

        return response()->json([
            'status' => 'success',
            'reviews' => collect($page->items())->map(fn (Review $review) => $this->reviewPayload($review))->values(),
            'summary' => [
                'average_rating' => $average,
                'average_rating_label' => number_format($average, 1),
                'total_reviews' => $total,
                'distribution' => $distribution,
            ],
            'public_summary' => [
                'average_rating' => $approved->count() ? round((float) $approved->avg('rating'), 2) : null,
                'review_count' => $approved->count(),
            ],
            'has_any_reviews' => $total > 0,
            'supports_search' => false,
            'supports_sorting' => false,
            'meta' => $this->meta($page),
        ]);
    }

    public function reviewShow(Request $request, int $id): JsonResponse
    {
        $review = Review::query()->with('user')
            ->where('professional_id', $this->professional($request)->id)
            ->where('id', $id)
            ->first();
        if (! $review) {
            return response()->json(['status' => 'error', 'message' => 'Review not found.'], 404);
        }

        return response()->json(['status' => 'success', 'review' => $this->reviewPayload($review)]);
    }

    public function eventsIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $base = AllEvent::query()
            ->where('professional_id', $professional->id)
            ->where('created_by_type', 'professional');
        $query = clone $base;
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search) {
                $inner->where('heading', 'like', "%{$search}%")
                    ->orWhere('mini_heading', 'like', "%{$search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('from_date')) {
            $query->whereDate('date', '>=', (string) $request->query('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('date', '<=', (string) $request->query('to_date'));
        }

        $page = $query->with(['eventDetails', 'bookings'])->orderByDesc('id')->paginate(10);

        return response()->json([
            'status' => 'success',
            'events' => collect($page->items())->map(fn (AllEvent $event) => $this->eventListItem($event))->values(),
            'statistics' => [
                'total' => (clone $base)->count(),
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'approved' => (clone $base)->where('status', 'approved')->count(),
                'rejected' => (clone $base)->where('status', 'rejected')->count(),
            ],
            'statuses' => ['pending', 'approved', 'rejected'],
            'has_any_events' => (clone $base)->exists(),
            'meta' => $this->meta($page),
        ]);
    }

    public function eventShow(Request $request, int $id): JsonResponse
    {
        $event = $this->ownedEvent($this->professional($request), $id);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Event not found.'], 404);
        }

        return response()->json(['status' => 'success', 'event' => $this->eventDetails($event)]);
    }

    public function eventStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $request->validate([
            'heading' => 'required|string|max:150',
            'mini_heading' => 'required|string|max:100',
            'short_description' => 'required|string|max:1000',
            'date' => 'required|date',
            'time' => 'required|string|max:50',
            'starting_fees' => 'required|numeric|min:0',
            'card_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $event = AllEvent::query()->create([
            'professional_id' => $professional->id,
            'card_image' => $request->file('card_image')->store('professional-events', 'public'),
            'date' => $validated['date'],
            'time' => $validated['time'],
            'mini_heading' => $validated['mini_heading'],
            'heading' => $validated['heading'],
            'short_description' => $validated['short_description'],
            'starting_fees' => $validated['starting_fees'],
            'status' => 'pending',
            'created_by_type' => 'professional',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Event created successfully.',
            'event' => $this->eventDetails($event->fresh(['eventDetails', 'bookings'])),
        ], 201);
    }

    public function eventUpdate(Request $request, int $id): JsonResponse
    {
        $event = $this->ownedEvent($this->professional($request), $id);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Event not found.'], 404);
        }
        if ($event->status === 'approved') {
            return response()->json(['status' => 'error', 'message' => 'Approved events cannot be edited.'], 422);
        }

        $validated = $request->validate([
            'heading' => 'required|string|max:150',
            'mini_heading' => 'required|string|max:100',
            'short_description' => 'required|string|max:1000',
            'date' => 'required|date',
            'time' => 'required|string|max:50',
            'starting_fees' => 'required|numeric|min:0',
            'card_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $payload = [
            'heading' => $validated['heading'],
            'mini_heading' => $validated['mini_heading'],
            'short_description' => $validated['short_description'],
            'date' => $validated['date'],
            'time' => $validated['time'],
            'starting_fees' => $validated['starting_fees'],
        ];
        if ($request->hasFile('card_image')) {
            $payload['card_image'] = $request->file('card_image')->store('professional-events', 'public');
        }
        $event->update($payload);

        return response()->json([
            'status' => 'success',
            'message' => 'Event updated successfully.',
            'event' => $this->eventDetails($event->fresh(['eventDetails', 'bookings'])),
        ]);
    }

    public function eventDestroy(Request $request, int $id): JsonResponse
    {
        $event = $this->ownedEvent($this->professional($request), $id);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Event not found.'], 404);
        }
        if ($event->status === 'approved') {
            return response()->json(['status' => 'error', 'message' => 'Approved events cannot be deleted.'], 422);
        }
        $event->eventDetails()->delete();
        $event->delete();

        return response()->json(['status' => 'success', 'message' => 'Event deleted.']);
    }

    public function eventDetailsIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $query = EventDetail::query()->with('event')->whereHas('event', function ($inner) use ($professional) {
            $inner->where('professional_id', $professional->id)->where('created_by_type', 'professional');
        });
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search) {
                $inner->where('event_type', 'like', "%{$search}%")
                    ->orWhereHas('event', fn ($event) => $event->where('heading', 'like', "%{$search}%"));
            });
        }
        $page = $query->latest()->paginate(10);
        $without = AllEvent::query()
            ->where('professional_id', $professional->id)
            ->where('created_by_type', 'professional')
            ->whereDoesntHave('eventDetails')
            ->get()
            ->map(fn (AllEvent $event) => $this->eventOption($event))
            ->values();

        return response()->json([
            'status' => 'success',
            'details' => collect($page->items())->map(fn (EventDetail $detail) => $this->eventDetailPayload($detail))->values(),
            'events_without_details' => $without,
            'meta' => $this->meta($page),
        ]);
    }

    public function eventDetailOptions(Request $request): JsonResponse
    {
        $events = AllEvent::query()
            ->where('professional_id', $this->professional($request)->id)
            ->where('created_by_type', 'professional')
            ->whereDoesntHave('eventDetails')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AllEvent $event) => $this->eventOption($event))
            ->values();

        return response()->json(['status' => 'success', 'events' => $events]);
    }

    public function eventDetailShow(Request $request, int $id): JsonResponse
    {
        $detail = $this->ownedEventDetail($this->professional($request), $id);
        if (! $detail) {
            return response()->json(['status' => 'error', 'message' => 'Event details not found.'], 404);
        }

        return response()->json(['status' => 'success', 'detail' => $this->eventDetailPayload($detail)]);
    }

    public function eventDetailStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $request->validate([
            'event_id' => 'required|integer',
            'event_type' => 'required|string|max:255',
            'event_details' => 'required|string',
            'starting_date' => 'required|date',
            'starting_fees' => 'required|numeric|min:0',
            'event_mode' => 'required|in:online,offline',
            'city' => 'required_if:event_mode,offline|nullable|string|max:255',
            'banner_image' => 'nullable|array',
            'banner_image.*' => 'image|mimes:jpg,jpeg,png,webp|max:2048',
            'event_gallery' => 'nullable|array',
            'event_gallery.*' => 'image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);
        $event = $this->ownedEvent($professional, (int) $validated['event_id']);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Event not found.'], 404);
        }
        if ($event->eventDetails()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'This event already has details.', 'duplicate' => true], 409);
        }

        $detail = EventDetail::query()->create([
            'event_id' => $event->id,
            'creator_type' => 'professional',
            'creator_id' => $professional->id,
            'event_type' => $validated['event_type'],
            'event_details' => $validated['event_details'],
            'starting_date' => $validated['starting_date'],
            'starting_fees' => $validated['starting_fees'],
            'event_mode' => $validated['event_mode'],
            'city' => $validated['city'] ?? null,
            'banner_image' => $this->storeUploads($request, 'banner_image', 'events/banners'),
            'event_gallery' => $this->storeUploads($request, 'event_gallery', 'events/gallery'),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Event details saved.',
            'detail' => $this->eventDetailPayload($detail->fresh('event')),
            'event' => $this->eventDetails($event->fresh(['eventDetails', 'bookings'])),
        ], 201);
    }

    public function eventDetailUpdate(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $detail = $this->ownedEventDetail($professional, $id);
        if (! $detail) {
            return response()->json(['status' => 'error', 'message' => 'Event details not found.'], 404);
        }
        $validated = $request->validate([
            'event_type' => 'required|string|max:255',
            'event_details' => 'required|string',
            'starting_date' => 'required|date',
            'starting_fees' => 'required|numeric|min:0',
            'event_mode' => 'required|in:online,offline',
            'city' => 'nullable|string|max:255',
        ]);
        $payload = $validated;
        if ($request->hasFile('banner_image')) {
            $payload['banner_image'] = $this->storeUploads($request, 'banner_image', 'events/banners');
        }
        if ($request->hasFile('event_gallery')) {
            $payload['event_gallery'] = $this->storeUploads($request, 'event_gallery', 'events/gallery');
        }
        $detail->update($payload);

        return response()->json([
            'status' => 'success',
            'message' => 'Event details updated.',
            'detail' => $this->eventDetailPayload($detail->fresh('event')),
        ]);
    }

    public function eventDetailDestroy(Request $request, int $id): JsonResponse
    {
        $detail = $this->ownedEventDetail($this->professional($request), $id);
        if (! $detail) {
            return response()->json(['status' => 'error', 'message' => 'Event details not found.'], 404);
        }
        $detail->delete();

        return response()->json(['status' => 'success', 'message' => 'Event details deleted.']);
    }

    public function eventBookingsIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $eventIds = $this->professionalEventIds($professional);
        $query = EventBooking::query()->with(['user', 'event'])->whereIn('event_id', $eventIds);
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search) {
                $inner->where('event_name', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($user) use ($search) {
                        $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('search_date_from')) {
            $query->whereDate('event_date', '>=', (string) $request->query('search_date_from'));
        }
        if ($request->filled('search_date_to')) {
            $query->whereDate('event_date', '<=', (string) $request->query('search_date_to'));
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', (string) $request->query('payment_status'));
        }
        if ($request->filled('event_type')) {
            $query->where('type', (string) $request->query('event_type'));
        }
        if ($request->filled('event_id')) {
            $query->where('event_id', (int) $request->query('event_id'));
        }
        $page = $query->latest()->paginate(15);
        $base = EventBooking::query()->whereIn('event_id', $eventIds);

        return response()->json([
            'status' => 'success',
            'bookings' => collect($page->items())->map(fn (EventBooking $booking) => $this->eventBookingPayload($booking))->values(),
            'payment_statuses' => (clone $base)->whereNotNull('payment_status')->distinct()->pluck('payment_status')->filter()->values(),
            'event_types' => (clone $base)->whereNotNull('type')->distinct()->pluck('type')->filter()->values(),
            'has_any_bookings' => (clone $base)->exists(),
            'status_supported' => false,
            'meta' => $this->meta($page),
        ]);
    }

    public function eventBookingShow(Request $request, int $id): JsonResponse
    {
        $booking = EventBooking::query()->with(['user', 'event'])
            ->whereIn('event_id', $this->professionalEventIds($this->professional($request)))
            ->where('id', $id)
            ->first();
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Event booking not found.'], 404);
        }

        return response()->json(['status' => 'success', 'booking' => $this->eventBookingPayload($booking)]);
    }

    public function additionalServicesIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $query = AdditionalService::query()->with(['user', 'booking'])->forProfessional($professional->id);
        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($inner) use ($search) {
                $inner->where('service_name', 'like', "%{$search}%")
                    ->orWhere('id', 'like', "%{$search}%")
                    ->orWhere('booking_id', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('customer_id')) {
            $query->where('user_id', (int) $request->query('customer_id'));
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', (string) $request->query('payment_status'));
        }
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', (string) $request->query('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', (string) $request->query('to_date'));
        }
        $page = $query->latest()->paginate(10);
        $customerIds = AdditionalService::query()->forProfessional($professional->id)->whereNotNull('user_id')->distinct()->pluck('user_id');

        return response()->json([
            'status' => 'success',
            'services' => collect($page->items())->map(fn (AdditionalService $row) => $this->additionalListItem($row))->values(),
            'customers' => \App\Models\User::query()->whereIn('id', $customerIds)->orderBy('name')->get(['id', 'name']),
            'service_statuses' => ['completed', 'in_progress', 'ready_to_start', 'awaiting_delivery_date', 'awaiting_payment', 'rejected', 'under_negotiation', 'price_updated', 'pending_review', 'awaiting_admin', 'pending'],
            'payment_statuses' => ['pending', 'paid', 'failed'],
            'has_any_services' => AdditionalService::query()->forProfessional($professional->id)->exists(),
            'meta' => $this->meta($page),
        ]);
    }

    public function additionalServiceCreateOptions(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $bookings = Booking::query()
            ->where('professional_id', $professional->id)
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Booking $booking) => $this->eligibleBooking($booking))
            ->values();
        $selected = null;
        if ($request->filled('booking_id')) {
            $selected = $bookings->firstWhere('id', (int) $request->query('booking_id'));
        }

        return response()->json([
            'status' => 'success',
            'bookings' => $bookings,
            'selected_booking' => $selected,
        ]);
    }

    public function additionalServiceQuote(Request $request): JsonResponse
    {
        $base = round((float) $request->query('base_price', 0), 2);
        $cgst = round($base * 0.09, 2);
        $sgst = round($base * 0.09, 2);

        return response()->json([
            'status' => 'success',
            'quote' => [
                'base_price' => $base,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'igst' => 0,
                'total_price' => round($base + $cgst + $sgst, 2),
            ],
        ]);
    }

    public function additionalServiceStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $request->validate([
            'booking_id' => 'required|integer',
            'service_name' => 'required|string|max:255',
            'reason' => 'required|string',
            'base_price' => 'required|numeric|min:0',
        ]);
        $booking = Booking::query()
            ->where('id', $validated['booking_id'])
            ->where('professional_id', $professional->id)
            ->where('status', '!=', 'cancelled')
            ->first();
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $base = round((float) $validated['base_price'], 2);
        $row = AdditionalService::query()->create([
            'professional_id' => $professional->id,
            'user_id' => $booking->user_id,
            'booking_id' => $booking->id,
            'service_name' => $validated['service_name'],
            'reason' => $validated['reason'],
            'base_price' => $base,
            'original_professional_price' => $base,
            'cgst' => round($base * 0.09, 2),
            'sgst' => round($base * 0.09, 2),
            'igst' => 0,
            'total_price' => round($base * 1.18, 2),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Additional service created.',
            'service' => $this->additionalDetails($row->fresh(['user', 'booking'])),
        ], 201);
    }

    public function additionalServiceShow(Request $request, int $id): JsonResponse
    {
        $row = $this->ownedAdditional($this->professional($request), $id);
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Additional service not found.'], 404);
        }

        return response()->json(['status' => 'success', 'service' => $this->additionalDetails($row)]);
    }

    public function additionalServiceAction(Request $request, int $id): JsonResponse
    {
        $row = $this->ownedAdditional($this->professional($request), $id);
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Additional service not found.'], 404);
        }

        $action = (string) $request->route('action');
        $message = 'Updated.';
        switch ($action) {
            case 'respond-negotiation':
                $validated = $request->validate([
                    'professional_final_price' => 'required|numeric|min:1',
                    'professional_response' => 'required|string|max:1000',
                ]);
                if ($row->negotiation_status !== 'user_negotiated') {
                    return response()->json(['status' => 'error', 'message' => 'No active negotiation found.'], 400);
                }
                $row->update([
                    'admin_final_negotiated_price' => $validated['professional_final_price'],
                    'admin_negotiation_response' => $validated['professional_response'],
                    'negotiation_status' => 'admin_responded',
                    'admin_reviewed_at' => now(),
                    'modified_total_price' => $validated['professional_final_price'],
                    'price_modified_by_admin' => true,
                    'price_modification_reason' => 'Professional responded to customer negotiation',
                ]);
                $message = 'Negotiation response saved.';
                break;
            case 'update-price':
                $validated = $request->validate([
                    'new_price' => 'required|numeric|min:1',
                    'reason' => 'required|string|max:1000',
                ]);
                $row->update([
                    'modified_base_price' => $validated['new_price'],
                    'modified_total_price' => round(((float) $validated['new_price']) * 1.18, 2),
                    'price_modified_by_admin' => true,
                    'price_modification_reason' => $validated['reason'],
                ]);
                $message = 'Price updated.';
                break;
            case 'set-delivery-date':
                $validated = $request->validate([
                    'delivery_date' => 'required|date',
                    'delivery_reason' => 'required|string|max:1000',
                ]);
                if (! $row->canSetDeliveryDate()) {
                    return response()->json(['status' => 'error', 'message' => 'Delivery date cannot be set at this time.'], 400);
                }
                $row->update([
                    'delivery_date' => $validated['delivery_date'],
                    'delivery_date_reason' => $validated['delivery_reason'],
                    'delivery_date_set_by_professional_at' => now(),
                    'delivery_date_set' => true,
                ]);
                $message = 'Delivery date set.';
                break;
            case 'update-delivery-date':
                $validated = $request->validate([
                    'delivery_date' => 'required|date',
                    'delivery_notes' => 'required|string|max:1000',
                ]);
                if (! $row->delivery_date) {
                    return response()->json(['status' => 'error', 'message' => 'No delivery date has been set yet.'], 400);
                }
                $row->update([
                    'delivery_date' => $validated['delivery_date'],
                    'delivery_date_reason' => $validated['delivery_notes'],
                ]);
                $message = 'Delivery date updated.';
                break;
            case 'start-consultation':
                if (! $row->canStartConsultation()) {
                    return response()->json(['status' => 'error', 'message' => 'Consultation cannot be started yet.'], 400);
                }
                $row->update(['consulting_status' => 'in_progress']);
                $message = 'Consultation started.';
                break;
            case 'mark-completed':
                if (! $row->canBeCompletedByProfessional()) {
                    return response()->json(['status' => 'error', 'message' => 'Consultation cannot be marked as completed at this time.'], 400);
                }
                $row->update(['consulting_status' => 'done', 'professional_completed_at' => now()]);
                $message = 'Consultation marked as completed.';
                break;
            case 'complete-consultation':
                if (! $row->canCompleteConsultation()) {
                    return response()->json(['status' => 'error', 'message' => 'Consultation cannot be completed yet.'], 400);
                }
                $row->update(['consulting_status' => 'done', 'professional_completed_at' => now()]);
                $message = 'Consultation completed.';
                break;
            default:
                return response()->json(['status' => 'error', 'message' => 'Unknown action.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'service' => $this->additionalDetails($row->fresh(['user', 'booking'])),
        ]);
    }

    public function additionalServiceInvoicePdf(Request $request, int $id): Response|JsonResponse
    {
        $row = $this->ownedAdditional($this->professional($request), $id);
        if (! $row || strtolower((string) $row->payment_status) !== 'paid') {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }
        $invoiceNumber = 'INV-AS-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT).'-'.date('Y');
        $pdf = Pdf::loadView('professional.additional-services.invoice-pdf', [
            'service' => $row,
            'customer' => $row->user,
            'professional' => $row->professional,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => now()->format('d M, Y'),
            'pricing' => [
                'base_price' => $row->getEffectiveBasePrice(),
                'cgst' => $row->cgst ?? 0,
                'sgst' => $row->sgst ?? 0,
                'igst' => $row->igst ?? 0,
                'total_price' => $row->getEffectiveTotalPrice(),
            ],
            'negotiation_details' => null,
        ]);

        return $pdf->download('invoice-'.$invoiceNumber.'.pdf');
    }

    public function consultationInvoicePdf(Request $request, int $id): Response|JsonResponse
    {
        $professional = $this->professional($request);
        $booking = Booking::query()->with(['professional.profile', 'customer.customerProfile'])
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }
        $marginPercentage = (float) ($professional->margin ?? 0);
        $baseAmount = $booking->base_amount ?? ((float) $booking->amount / 1.18);
        $customerGST = (float) $booking->amount - $baseAmount;
        $platformFee = ($baseAmount * $marginPercentage) / 100;
        $platformFeeCGST = $platformFee * 0.09;
        $platformFeeSGST = $platformFee * 0.09;
        $totalPlatformCut = $platformFee + $platformFeeCGST + $platformFeeSGST;
        $pdf = Pdf::loadView('professional.billing.invoice', [
            'booking' => $booking,
            'invoice_no' => 'TZPRO-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'invoice_date' => $booking->created_at?->format('d M Y'),
            'marginPercentage' => $marginPercentage,
            'baseAmount' => $baseAmount,
            'customerAmount' => $booking->amount,
            'customerGST' => $customerGST,
            'platformFee' => $platformFee,
            'platformFeeCGST' => $platformFeeCGST,
            'platformFeeSGST' => $platformFeeSGST,
            'totalPlatformCut' => $totalPlatformCut,
            'professionalEarning' => (float) $booking->amount - $totalPlatformCut,
            'professional' => $professional,
        ]);

        return $pdf->download('professional_invoice_'.$booking->id.'.pdf');
    }

    public function customerInvoicePdf(Request $request, int $id): Response|JsonResponse
    {
        $booking = Booking::query()->with(['professional.profile', 'customer.customerProfile', 'timedates'])
            ->where('professional_id', $this->professional($request)->id)
            ->where('id', $id)
            ->first();
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }
        $pdf = Pdf::loadView('customer.billing.invoice', [
            'booking' => $booking,
            'invoice_no' => 'TZCUS-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'invoice_date' => $booking->created_at?->format('d M Y'),
        ]);

        return $pdf->download('customer_invoice_'.$booking->id.'.pdf');
    }

    public function plansIndex(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $state = $this->planState($professional);
        $currentOrder = $state['current'] ? (Plan::query()->where('name', $state['current']->plan_name)->value('order') ?? 0) : 0;

        $plans = $state['visible']->map(function (Plan $plan) use ($state, $currentOrder) {
            $action = 'choose';
            $label = 'Choose plan';
            if ($state['current'] && $plan->order > $currentOrder) {
                $action = 'upgrade';
                $label = 'Upgrade';
            } elseif ($state['has_expired']) {
                $action = 'renew';
                $label = 'Renew';
            }

            return $this->planCard($plan, $action, $label);
        })->values();

        return response()->json([
            'status' => 'success',
            'plans' => $plans,
            'current_plan' => $state['current'] ? $this->purchasePayload($state['current']) : null,
            'has_expired_plan' => $state['has_expired'],
            'pending_requests' => $state['pending'],
            'subscription_history' => $state['history'],
            'payment_methods' => $this->paymentMethods(),
            'tax' => ['gst_applied' => false, 'note' => 'Plan prices are shown as listed on the website.'],
        ]);
    }

    public function plansCurrent(Request $request): JsonResponse
    {
        $state = $this->planState($this->professional($request));

        return response()->json([
            'status' => 'success',
            'current_plan' => $state['current'] ? $this->purchasePayload($state['current']) : null,
            'pending_requests' => $state['pending'],
            'subscription_history' => $state['history'],
        ]);
    }

    public function planShow(Request $request, int $id): JsonResponse
    {
        $plan = Plan::query()->active()->find($id);
        if (! $plan) {
            return response()->json(['status' => 'error', 'message' => 'Plan not found.'], 404);
        }
        $state = $this->planState($this->professional($request));
        $price = round((float) $plan->price, 2);

        return response()->json([
            'status' => 'success',
            'plan' => $this->planCard($plan, 'choose', 'Choose plan'),
            'payable' => [
                'amount' => $price,
                'paise' => (int) round($price * 100),
                'currency' => 'INR',
                'gst' => 0,
                'formatted' => '₹'.number_format($price, 2),
            ],
            'payment_methods' => $this->paymentMethods(),
            'current_plan' => $state['current'] ? $this->purchasePayload($state['current']) : null,
        ]);
    }

    public function planOrder(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $plan = Plan::query()->active()->find($id);
        if (! $plan) {
            return response()->json(['status' => 'error', 'message' => 'Plan not found.'], 404);
        }
        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if (! $key || ! $secret) {
            return response()->json(['status' => 'error', 'message' => 'Payment gateway is not configured.'], 422);
        }

        $purchase = $this->createPurchase($professional, $plan, 'razorpay');
        $api = new \Razorpay\Api\Api($key, $secret);
        $order = $api->order->create([
            'receipt' => 'plan_'.$purchase->id.'_'.time(),
            'amount' => (int) round(((float) $plan->price) * 100),
            'currency' => 'INR',
            'notes' => [
                'purchase_id' => $purchase->id,
                'plan_name' => $purchase->plan_name,
                'professional_id' => $professional->id,
            ],
        ]);
        app(RazorpayPaymentGuard::class)->rememberOrder($order['id'], [
            'source' => 'professional_plan',
            'user_id' => null,
            'professional_id' => $professional->id,
            'purchase_id' => $purchase->id,
            'paise' => (int) round(((float) $plan->price) * 100),
        ]);
        $price = round((float) $plan->price, 2);

        return response()->json([
            'status' => 'success',
            'purchase' => $this->purchasePayload($purchase),
            'payable' => [
                'amount' => $price,
                'paise' => (int) round($price * 100),
                'currency' => 'INR',
                'gst' => 0,
                'formatted' => '₹'.number_format($price, 2),
            ],
            'order' => [
                'id' => $order['id'],
                'amount' => (int) $order['amount'],
                'currency' => $order['currency'],
                'key' => $key,
                'name' => 'YuktiOne',
                'description' => $plan->name,
                'prefill' => [
                    'name' => $professional->name,
                    'email' => $professional->email,
                    'contact' => (string) ($professional->phone ?? ''),
                ],
            ],
        ]);
    }

    public function planManual(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $plan = Plan::query()->active()->find($id);
        if (! $plan) {
            return response()->json(['status' => 'error', 'message' => 'Plan not found.'], 404);
        }
        $screenshot = $request->hasFile('payment_screenshot')
            ? $request->file('payment_screenshot')->store('payment_screenshots', 'public')
            : null;
        $purchase = $this->createPurchase($professional, $plan, 'manual', $screenshot);

        return response()->json([
            'status' => 'success',
            'message' => 'Your purchase request has been submitted. Please wait for admin approval.',
            'purchase' => $this->purchasePayload($purchase),
        ]);
    }

    public function planVerify(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $request->validate([
            'razorpay_payment_id' => 'required|string',
            'razorpay_order_id' => 'required|string',
            'razorpay_signature' => 'required|string',
            'purchase_id' => 'required|integer',
        ]);
        $purchase = ProfessionalPlanPurchase::query()
            ->where('professional_id', $professional->id)
            ->where('id', $validated['purchase_id'])
            ->first();
        if (! $purchase) {
            return response()->json(['status' => 'error', 'message' => 'Purchase not found.'], 404);
        }
        if ($purchase->payment_status === 'success') {
            return response()->json([
                'status' => 'success',
                'already_confirmed' => true,
                'purchase' => $this->purchasePayload($purchase),
                'current_plan' => $this->purchasePayload($purchase),
            ]);
        }

        $guard = app(RazorpayPaymentGuard::class);
        $guard->verifyCheckoutSignature([
            'razorpay_order_id' => $validated['razorpay_order_id'],
            'razorpay_payment_id' => $validated['razorpay_payment_id'],
            'razorpay_signature' => $validated['razorpay_signature'],
        ]);
        $intent = $guard->recallOrder($validated['razorpay_order_id']);
        if (is_array($intent) && (int) ($intent['purchase_id'] ?? 0) !== (int) $purchase->id) {
            return response()->json(['status' => 'error', 'message' => 'Payment order mismatch.'], 422);
        }
        $expectedPaise = (int) ($intent['paise'] ?? round(((float) $purchase->price) * 100));
        if ($expectedPaise > 0) {
            $guard->assertCapturedAmount($validated['razorpay_payment_id'], $expectedPaise);
        }

        $purchase->update([
            'payment_status' => 'success',
            'payment_id' => $validated['razorpay_payment_id'],
            'start_date' => $purchase->start_date ?: now(),
            'end_date' => $purchase->end_date ?: ($purchase->plan?->validity_days ? now()->addDays($purchase->plan->validity_days) : null),
        ]);
        $guard->forgetOrder($validated['razorpay_order_id']);

        return response()->json([
            'status' => 'success',
            'message' => 'Payment confirmed.',
            'purchase' => $this->purchasePayload($purchase->fresh('plan')),
            'current_plan' => $this->purchasePayload($purchase->fresh('plan')),
        ]);
    }

    public function planPurchaseShow(Request $request, int $id): JsonResponse
    {
        $purchase = ProfessionalPlanPurchase::query()
            ->where('professional_id', $this->professional($request)->id)
            ->where('id', $id)
            ->first();
        if (! $purchase) {
            return response()->json(['status' => 'error', 'message' => 'Purchase not found.'], 404);
        }

        return response()->json(['status' => 'success', 'purchase' => $this->purchasePayload($purchase)]);
    }

    public function planPurchaseFailed(Request $request, int $id): JsonResponse
    {
        $purchase = ProfessionalPlanPurchase::query()
            ->where('professional_id', $this->professional($request)->id)
            ->where('id', $id)
            ->first();
        if (! $purchase) {
            return response()->json(['status' => 'error', 'message' => 'Purchase not found.'], 404);
        }
        if ($purchase->payment_status !== 'success') {
            $purchase->update(['payment_status' => 'failed']);
        }

        return response()->json(['status' => 'success', 'purchase' => $this->purchasePayload($purchase->fresh())]);
    }

    public function serviceOptions(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $profile = $professional->profile;
        $canCreate = ! ProfessionalService::query()->where('professional_id', $professional->id)->exists();
        $catalogue = app(ExpertConsultationCatalogue::class);
        $intended = $profile?->consultation_service_id
            ? Service::query()->bookable()->find($profile->consultation_service_id)
            : null;
        if ($intended && $catalogue->classifyService($intended)['role'] !== 'consultation_offering') {
            $intended = null;
        }
        $offerings = collect();
        $matchingServiceId = $intended?->id;
        if ($intended) {
            $offerings = collect([$intended]);
        } elseif ($profile?->expert_category_id) {
            $offerings = Service::query()
                ->bookableActive()
                ->where('expert_category_id', $profile->expert_category_id)
                ->ordered()
                ->get()
                ->filter(fn (Service $service) => $catalogue->classifyService($service)['role'] === 'consultation_offering')
                ->values();
        }
        $ownedServiceId = ProfessionalService::query()
            ->where('professional_id', $professional->id)
            ->value('service_id');
        $owned = $ownedServiceId ? Service::query()->find($ownedServiceId) : null;
        if ($owned) {
            $matchingServiceId = $owned->id;
            if ($offerings->where('id', $owned->id)->isEmpty()) {
                $offerings = $offerings->prepend($owned)->values();
            }
        } elseif ($offerings->isEmpty() && $profile?->specialization) {
            $exact = app(ExpertCategoryRegistry::class)
                ->resolveConsultationServiceDeterministic((string) $profile->specialization);
            if ($exact) {
                $matchingServiceId = $exact->id;
                $offerings = collect([$exact]);
            }
        }
        $categories = ExpertCategory::query()->where('is_active', true)->orderBy('display_order')->get(['id', 'name', 'slug']);

        return response()->json([
            'status' => 'success',
            'specialization' => $profile?->specialization,
            'expert_category_id' => $profile?->expert_category_id,
            'consultation_service_id' => $profile?->consultation_service_id,
            'matching_service_id' => $matchingServiceId,
            'can_create' => $canCreate,
            'block_reason' => $canCreate ? null : 'You can only add one service. Please edit your existing service instead.',
            'expert_categories' => $categories,
            'consultation_offerings' => $offerings->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'expert_category_id' => $service->expert_category_id,
            ])->values(),
            'max_sub_services' => 2,
        ]);
    }

    public function serviceSubServices(Request $request, int $serviceId): JsonResponse
    {
        $service = Service::query()->find($serviceId);
        if (! $service) {
            return response()->json(['status' => 'error', 'message' => 'Service not found.'], 404);
        }
        $subs = app(ExpertConsultationAccess::class)
            ->consultationSubServices($service)
            ->where('status', 1)
            ->values()
            ->map(fn ($sub) => ['id' => $sub->id, 'name' => $sub->name])
            ->values();

        return response()->json(['status' => 'success', 'sub_services' => $subs]);
    }

    public function serviceStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        if (ProfessionalService::query()->where('professional_id', $professional->id)->exists()) {
            return response()->json(['status' => 'error', 'message' => 'You can only add one service.'], 409);
        }
        $validated = $this->validateService($request);
        $catalogue = Service::query()->findOrFail($validated['serviceId']);
        $row = ProfessionalService::query()->create([
            'professional_id' => $professional->id,
            'service_id' => $catalogue->id,
            'service_name' => $catalogue->name,
            'category' => $catalogue->name,
            'duration' => $validated['serviceDuration'],
            'description' => 'Online session service',
            'features' => $validated['features'] ?? ['online'],
            'tags' => $validated['serviceTags'] ?? null,
            'requirements' => $validated['serviceRequirements'] ?? null,
        ]);
        $row->subServices()->sync($validated['subServices'] ?? []);

        return response()->json([
            'status' => 'success',
            'message' => 'Service saved.',
            'service' => $this->servicePayload($row->fresh(['service', 'subServices'])),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ], 201);
    }

    public function serviceUpdate(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = ProfessionalService::query()->where('professional_id', $professional->id)->where('id', $id)->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Service not found.'], 404);
        }
        $validated = $this->validateService($request);
        if ($row->service_id && (int) $validated['serviceId'] !== (int) $row->service_id) {
            return response()->json(['status' => 'error', 'message' => 'The service category cannot be changed after creation.'], 422);
        }
        $row->update([
            'duration' => $validated['serviceDuration'],
            'features' => $validated['features'] ?? ['online'],
            'tags' => $validated['serviceTags'] ?? null,
            'requirements' => $validated['serviceRequirements'] ?? null,
        ]);
        $row->subServices()->sync($validated['subServices'] ?? []);

        return response()->json([
            'status' => 'success',
            'message' => 'Service updated.',
            'service' => $this->servicePayload($row->fresh(['service', 'subServices'])),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function serviceDestroy(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = ProfessionalService::query()->where('professional_id', $professional->id)->where('id', $id)->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Service not found.'], 404);
        }
        $row->subServices()->detach();
        $row->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Service deleted.',
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function rateSessionTypes(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $serviceId = (int) $request->query('professional_service_id');
        $rates = Rate::query()
            ->where('professional_id', $professional->id)
            ->where(function ($query) use ($serviceId) {
                $query->where('professional_service_id', $serviceId)->orWhereNull('professional_service_id');
            })
            ->get()
            ->map(fn (Rate $rate) => [
                'session_type' => $rate->session_type,
                'sub_service_id' => $rate->sub_service_id,
            ])->values();

        return response()->json(['status' => 'success', 'rates' => $rates]);
    }

    public function rateStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $request->validate([
            'professional_service_id' => 'required|integer',
            'rateData' => 'required|array|min:1|max:100',
            'rateData.*.session_type' => 'required|string|in:One Time,Monthly,Quarterly,Free Hand',
            'rateData.*.sub_service_id' => 'nullable|integer',
            'rateData.*.num_sessions' => 'required|integer|min:1|max:10000',
            'rateData.*.rate_per_session' => 'required|numeric|min:0|max:999999.99',
            'rateData.*.final_rate' => 'required|numeric|min:0|max:999999.99',
            'rateData.*.features' => 'nullable|array',
        ]);
        $service = ProfessionalService::query()
            ->with('subServices')
            ->where('professional_id', $professional->id)
            ->where('id', $validated['professional_service_id'])
            ->first();
        if (! $service) {
            return response()->json(['status' => 'error', 'message' => 'Service not found.'], 404);
        }

        $created = [];
        foreach ($validated['rateData'] as $rate) {
            $exists = Rate::query()
                ->where('professional_id', $professional->id)
                ->where('session_type', $rate['session_type'])
                ->where('sub_service_id', $rate['sub_service_id'] ?? null)
                ->exists();
            if ($exists) {
                return response()->json(['status' => 'error', 'message' => 'You already have a rate for this session type.'], 422);
            }
            $created[] = Rate::query()->create([
                'professional_id' => $professional->id,
                'professional_service_id' => $service->id,
                'service_id' => $service->service_id,
                'session_type' => $rate['session_type'],
                'num_sessions' => $rate['num_sessions'],
                'rate_per_session' => $rate['rate_per_session'],
                'final_rate' => $rate['final_rate'],
                'sub_service_id' => $rate['sub_service_id'] ?? null,
                'features' => $rate['features'] ?? [],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Rates saved.',
            'rates' => collect($created)->map(fn (Rate $rate) => $this->ratePayload($rate->fresh(['professionalService.service', 'subService'])))->values(),
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ], 201);
    }

    public function rateUpdate(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $rate = Rate::query()->where('professional_id', $professional->id)->where('id', $id)->first();
        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Rate not found.'], 404);
        }
        $validated = $request->validate([
            'session_type' => 'required|string|in:One Time,Monthly,Quarterly,Free Hand',
            'num_sessions' => 'required|integer|min:1|max:10000',
            'rate_per_session' => 'required|numeric|min:0|max:999999.99',
            'features' => 'nullable|array',
        ]);
        $rate->update([
            'session_type' => $validated['session_type'],
            'num_sessions' => $validated['num_sessions'],
            'rate_per_session' => $validated['rate_per_session'],
            'final_rate' => round(((float) $validated['num_sessions']) * ((float) $validated['rate_per_session']), 2),
            'features' => $validated['features'] ?? [],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Rate updated.',
            'rate' => $this->ratePayload($rate->fresh(['professionalService.service', 'subService'])),
        ]);
    }

    public function rateDestroy(Request $request, int $id): JsonResponse
    {
        $rate = Rate::query()->where('professional_id', $this->professional($request)->id)->where('id', $id)->first();
        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Rate not found.'], 404);
        }
        $rate->delete();

        return response()->json(['status' => 'success', 'message' => 'Rate deleted.']);
    }

    public function availabilityStore(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $this->validateAvailability($request);
        $successful = [];
        $skipped = [];
        DB::transaction(function () use ($professional, $validated, &$successful, &$skipped) {
            foreach ($validated['months'] as $month) {
                if (Availability::query()->where('professional_id', $professional->id)->where('month', $month)->exists()) {
                    $skipped[] = $month;
                    continue;
                }
                $row = Availability::query()->create([
                    'professional_id' => $professional->id,
                    'month' => $month,
                    'session_duration' => $validated['session_duration'],
                    'weekdays' => [],
                ]);
                $this->replaceSlots($row, $validated['weekly_slots']);
                $successful[] = $month;
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Availability saved.',
            'successful_months' => $successful,
            'skipped_months' => $skipped,
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ], 201);
    }

    public function availabilityUpdate(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $row = Availability::query()->where('professional_id', $professional->id)->where('id', $id)->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Availability not found.'], 404);
        }
        $validated = $this->validateAvailability($request);
        $month = $validated['months'][0];
        $conflict = Availability::query()
            ->where('professional_id', $professional->id)
            ->where('month', $month)
            ->where('id', '!=', $row->id)
            ->exists();
        if ($conflict) {
            return response()->json(['status' => 'error', 'message' => 'That month already has availability.'], 422);
        }
        $row->update(['month' => $month, 'session_duration' => $validated['session_duration'], 'weekdays' => []]);
        $this->replaceSlots($row, $validated['weekly_slots']);

        return response()->json([
            'status' => 'success',
            'message' => 'Availability updated.',
            'successful_months' => [$month],
            'skipped_months' => [],
            'setup' => $this->setupSlice($professional),
            'eligibility' => $this->eligibilitySlice($professional),
        ]);
    }

    public function availabilityDestroy(Request $request, int $id): JsonResponse
    {
        $row = Availability::query()->where('professional_id', $this->professional($request)->id)->where('id', $id)->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Availability not found.'], 404);
        }
        $row->slots()->delete();
        $row->delete();

        return response()->json(['status' => 'success', 'message' => 'Availability deleted.']);
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();
        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }

        return $professional;
    }

    private function meta($page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }

    private function reviewPayload(Review $review): array
    {
        $name = $review->user?->name ?: 'Customer';

        return [
            'id' => $review->id,
            'rating' => (int) $review->rating,
            'review_text' => $review->review_text,
            'is_approved' => (bool) $review->is_approved,
            'visibility_label' => $review->is_approved ? 'Published' : 'Pending approval',
            'created_at' => $review->created_at?->toIso8601String(),
            'created_label' => $review->created_at?->format('d M Y'),
            'customer' => [
                'id' => $review->user_id,
                'name' => $name,
                'initial' => Str::upper(Str::substr($name, 0, 1)),
                'profile_image_url' => null,
            ],
            'booking' => null,
            'service' => null,
            'actions' => [
                'can_reply' => false,
                'can_report' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_moderate' => false,
            ],
        ];
    }

    private function ownedEvent(Professional $professional, int $id): ?AllEvent
    {
        return AllEvent::query()
            ->with(['eventDetails', 'bookings'])
            ->where('professional_id', $professional->id)
            ->where('created_by_type', 'professional')
            ->where('id', $id)
            ->first();
    }

    private function ownedEventDetail(Professional $professional, int $id): ?EventDetail
    {
        return EventDetail::query()->with('event')->where('id', $id)->whereHas('event', function ($query) use ($professional) {
            $query->where('professional_id', $professional->id)->where('created_by_type', 'professional');
        })->first();
    }

    private function professionalEventIds(Professional $professional)
    {
        return AllEvent::query()
            ->where('professional_id', $professional->id)
            ->where('created_by_type', 'professional')
            ->pluck('id');
    }

    private function eventListItem(AllEvent $event): array
    {
        $detail = $event->eventDetails->first();
        $canEdit = $event->status !== 'approved';

        return [
            'id' => $event->id,
            'heading' => $event->heading,
            'mini_heading' => $event->mini_heading,
            'short_description' => $event->short_description,
            'date' => $event->date,
            'time' => $event->time,
            'starting_fees' => $event->starting_fees !== null ? round((float) $event->starting_fees, 2) : null,
            'status' => $event->status,
            'status_label' => ucfirst((string) $event->status),
            'card_image_url' => $this->mediaUrl($event->card_image),
            'meet_link' => $event->meet_link,
            'booking_count' => $event->bookings->count(),
            'has_details' => (bool) $detail,
            'detail_id' => $detail?->id,
            'event_mode' => $detail?->event_mode,
            'city' => $detail?->city,
            'can_edit' => $canEdit,
            'can_delete' => $canEdit,
        ];
    }

    private function eventDetails(AllEvent $event): array
    {
        $detail = $event->eventDetails->first();
        $paid = $event->bookings->where('payment_status', 'paid');

        return array_merge($this->eventListItem($event), [
            'admin_notes' => $event->admin_notes,
            'show_on_homepage' => (bool) $event->show_on_homepage,
            'approved_at' => $event->approved_at?->toIso8601String(),
            'created_at' => $event->created_at?->toIso8601String(),
            'publicly_visible' => $event->status === 'approved',
            'booking_eligible' => $event->status === 'approved',
            'details' => $detail ? $this->eventDetailPayload($detail) : null,
            'bookings' => [
                'count' => $event->bookings->count(),
                'paid_count' => $paid->count(),
                'paid_amount' => round((float) $paid->sum('total_price'), 2),
                'persons' => (int) $event->bookings->sum('persons'),
            ],
            'capacity' => null,
            'available_capacity' => null,
            'earnings' => round((float) $paid->sum('total_price'), 2),
            'actions' => [
                'can_edit' => $event->status !== 'approved',
                'can_delete' => $event->status !== 'approved',
                'can_add_details' => ! $detail,
                'can_edit_details' => (bool) $detail,
                'can_set_meet_link' => false,
                'can_approve' => false,
            ],
        ]);
    }

    private function eventDetailPayload(EventDetail $detail): array
    {
        return [
            'id' => $detail->id,
            'event_id' => $detail->event_id,
            'event_heading' => $detail->event?->heading,
            'event_status' => $detail->event?->status,
            'event_type' => $detail->event_type,
            'event_details' => $detail->event_details,
            'starting_date' => optional($detail->starting_date)?->toDateString(),
            'time' => $detail->time ?: $detail->event?->time,
            'starting_fees' => $detail->starting_fees !== null ? round((float) $detail->starting_fees, 2) : null,
            'event_mode' => $detail->event_mode,
            'city' => $detail->city,
            'banner_images' => $this->imageList($detail->banner_image),
            'gallery_images' => $this->imageList($detail->event_gallery),
            'meeting_link' => $detail->event?->meet_link,
            'landmark' => null,
        ];
    }

    private function eventOption(AllEvent $event): array
    {
        return [
            'id' => $event->id,
            'heading' => $event->heading,
            'date' => $event->date,
            'short_description' => $event->short_description,
            'mini_heading' => $event->mini_heading,
            'starting_fees' => $event->starting_fees !== null ? round((float) $event->starting_fees, 2) : null,
        ];
    }

    private function eventBookingPayload(EventBooking $booking): array
    {
        return [
            'id' => $booking->id,
            'event_id' => $booking->event_id,
            'event_name' => $booking->event_name ?: $booking->event?->heading,
            'event_date' => optional($booking->event_date)?->toDateString() ?: $booking->event_date,
            'event_type' => $booking->type,
            'location' => $booking->location,
            'persons' => $booking->persons,
            'phone' => $booking->phone,
            'price' => $booking->price !== null ? round((float) $booking->price, 2) : null,
            'total_price' => $booking->total_price !== null ? round((float) $booking->total_price, 2) : null,
            'payment_status' => $booking->payment_status,
            'booking_status' => $booking->payment_status ?: 'pending',
            'booked_at' => $booking->created_at?->toIso8601String(),
            'meet_link' => $booking->event?->meet_link,
            'payment_failure_reason' => null,
            'customer' => [
                'id' => $booking->user_id,
                'name' => $booking->user?->name,
                'email' => $booking->user?->email,
                'phone' => $booking->phone ?: $booking->user?->phone,
            ],
            'actions' => [
                'can_mark_paid' => false,
                'can_update_payment_status' => false,
                'can_confirm' => false,
                'can_cancel' => false,
                'can_complete' => false,
            ],
            'action_block_reason' => 'Professionals can review event bookings. Payment status is managed after checkout.',
        ];
    }

    private function additionalListItem(AdditionalService $row): array
    {
        return [
            'id' => $row->id,
            'service_name' => $row->service_name,
            'customer_name' => $row->user?->name,
            'booking_id' => (int) $row->booking_id,
            'final_price' => round((float) ($row->final_price ?? $row->total_price), 2),
            'payment_status' => $row->payment_status,
            'status_label' => $row->status_text,
            'status_hint' => $row->consulting_status,
            'created_at' => $row->created_at?->toIso8601String(),
            'can_set_delivery_date' => $row->canSetDeliveryDate(),
            'can_mark_completed' => $row->canMarkAsCompleted(),
            'invoice_available' => strtolower((string) $row->payment_status) === 'paid',
        ];
    }

    private function additionalDetails(AdditionalService $row): array
    {
        $base = round((float) ($row->getEffectiveBasePrice() ?: $row->base_price), 2);

        return array_merge($this->additionalListItem($row), [
            'reason' => $row->reason,
            'base_price' => $base,
            'original_professional_price' => round((float) ($row->original_professional_price ?? $row->base_price), 2),
            'effective_base_price' => $base,
            'effective_total_price' => round((float) $row->getEffectiveTotalPrice(), 2),
            'cgst' => round((float) $row->cgst, 2),
            'sgst' => round((float) $row->sgst, 2),
            'igst' => round((float) $row->igst, 2),
            'gst_total' => round((float) $row->cgst + (float) $row->sgst + (float) $row->igst, 2),
            'admin_status' => $row->admin_status,
            'consulting_status' => $row->consulting_status,
            'negotiation_status' => $row->negotiation_status,
            'user_negotiated_price' => $row->user_negotiated_price !== null ? round((float) $row->user_negotiated_price, 2) : null,
            'user_negotiation_reason' => $row->user_negotiation_reason,
            'admin_final_negotiated_price' => $row->admin_final_negotiated_price !== null ? round((float) $row->admin_final_negotiated_price, 2) : null,
            'admin_negotiation_response' => $row->admin_negotiation_response,
            'admin_reason' => $row->admin_reason,
            'price_modification_reason' => $row->price_modification_reason,
            'price_history' => is_array($row->price_history) ? $row->price_history : [],
            'delivery_date' => $row->delivery_date?->toDateString(),
            'delivery_date_reason' => $row->delivery_date_reason,
            'customer' => $row->user ? [
                'id' => $row->user->id,
                'name' => $row->user->name,
                'email' => $row->user->email,
                'phone' => $row->user->phone ?? null,
            ] : null,
            'booking' => $row->booking ? $this->eligibleBooking($row->booking) : null,
            'earnings' => [
                'final_price' => round((float) ($row->professional_final_amount ?? 0), 2),
                'platform_commission' => round((float) ($row->platform_commission ?? 0), 2),
                'professional_final_amount' => round((float) ($row->professional_final_amount ?? 0), 2),
                'service_request_margin' => round((float) ($row->service_request_margin ?? 0), 2),
            ],
            'min_professional_price' => $base,
            'professional_payment_status' => $row->professional_payment_status,
            'payment_transaction_id' => $row->payment_transaction_id,
            'actions' => [
                'can_respond_negotiation' => $row->negotiation_status === 'user_negotiated',
                'can_update_price' => in_array($row->payment_status, [null, 'pending', 'failed'], true),
                'can_set_delivery_date' => $row->canSetDeliveryDate(),
                'can_update_delivery_date' => $row->canUpdateDeliveryDate(),
                'can_start_consultation' => $row->canStartConsultation(),
                'can_mark_completed' => $row->canMarkAsCompleted(),
                'can_complete_consultation' => $row->canCompleteConsultation(),
                'invoice_available' => strtolower((string) $row->payment_status) === 'paid',
            ],
        ]);
    }

    private function eligibleBooking(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'customer_name' => $booking->customer_name,
            'service_name' => $booking->service_name,
            'booking_date' => $booking->booking_date,
            'amount' => $booking->amount !== null ? round((float) $booking->amount, 2) : null,
            'status' => $booking->status,
        ];
    }

    private function ownedAdditional(Professional $professional, int $id): ?AdditionalService
    {
        return AdditionalService::query()->with(['user', 'booking', 'professional'])
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
    }

    private function planState(Professional $professional): array
    {
        $allPlans = Plan::query()->active()->orderBy('order')->get();
        $current = ProfessionalPlanPurchase::getActivePlanForProfessional($professional->id);
        $purchased = ProfessionalPlanPurchase::query()
            ->where('professional_id', $professional->id)
            ->where('payment_status', 'success')
            ->get();
        $hasExpired = $purchased->isNotEmpty() && ! $current;
        if ($current) {
            $currentOrder = $allPlans->firstWhere('name', $current->plan_name)?->order ?? 0;
            $visible = $allPlans->filter(fn (Plan $plan) => $plan->order > $currentOrder)->values();
        } elseif ($hasExpired) {
            $visible = $allPlans;
        } else {
            $visible = $allPlans;
        }

        return [
            'current' => $current,
            'has_expired' => $hasExpired,
            'visible' => $visible,
            'pending' => ProfessionalPlanPurchase::query()
                ->where('professional_id', $professional->id)
                ->where('payment_status', 'pending')
                ->latest()
                ->get()
                ->map(fn (ProfessionalPlanPurchase $purchase) => $this->purchasePayload($purchase))
                ->values(),
            'history' => ProfessionalPlanPurchase::query()
                ->where('professional_id', $professional->id)
                ->latest()
                ->get()
                ->map(fn (ProfessionalPlanPurchase $purchase) => $this->purchasePayload($purchase))
                ->values(),
        ];
    }

    private function planCard(Plan $plan, string $action, string $label): array
    {
        $features = is_array($plan->features) ? $plan->features : [];

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => round((float) $plan->price, 2),
            'formatted_price' => '₹'.number_format((float) $plan->price, 0),
            'lead_limit' => (int) $plan->lead_limit,
            'features' => array_values($features),
            'validity_days' => $plan->validity_days,
            'validity_label' => $plan->validity_days ? $plan->validity_days.' days' : 'No expiry',
            'order' => (int) $plan->order,
            'action' => $action,
            'action_label' => $label,
        ];
    }

    private function purchasePayload(ProfessionalPlanPurchase $purchase): array
    {
        $price = round((float) $purchase->price, 2);
        $expired = $purchase->isExpired();
        $active = $purchase->isActive();

        return [
            'id' => $purchase->id,
            'plan_id' => $purchase->plan_id,
            'plan_name' => $purchase->plan_name,
            'price' => $price,
            'formatted_price' => '₹'.number_format($price, 2),
            'features' => is_array($purchase->features) ? $purchase->features : [],
            'lead_limit' => (int) $purchase->lead_limit,
            'leads_used' => (int) $purchase->leads_used,
            'remaining_leads' => (int) $purchase->remaining_leads,
            'payment_status' => $purchase->payment_status,
            'status' => $active ? 'active' : ($expired ? 'expired' : $purchase->payment_status),
            'status_label' => $active ? 'Active' : ($expired ? 'Expired' : ucfirst((string) $purchase->payment_status)),
            'payment_method' => $purchase->payment_method,
            'payment_id' => $purchase->payment_id,
            'has_receipt' => (bool) $purchase->payment_screenshot,
            'start_date' => optional($purchase->start_date)?->toDateString(),
            'end_date' => optional($purchase->end_date)?->toDateString(),
            'validity_days' => $purchase->plan?->validity_days,
            'created_label' => $purchase->created_at?->format('d M Y'),
            'admin_notes' => $purchase->admin_notes,
            'is_active' => $active,
            'is_expired' => $expired,
        ];
    }

    private function paymentMethods(): array
    {
        return [
            ['id' => 'razorpay', 'label' => 'Pay online', 'hint' => 'Pay securely with Razorpay.'],
            ['id' => 'manual', 'label' => 'Manual payment', 'hint' => 'Upload a payment screenshot for admin approval.'],
        ];
    }

    private function createPurchase(Professional $professional, Plan $plan, string $method, ?string $screenshot = null): ProfessionalPlanPurchase
    {
        return ProfessionalPlanPurchase::query()->create([
            'professional_id' => $professional->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'price' => $plan->price,
            'features' => $plan->features,
            'lead_limit' => $plan->lead_limit,
            'leads_used' => 0,
            'payment_status' => 'pending',
            'payment_method' => $method,
            'payment_screenshot' => $screenshot,
            'start_date' => $method === 'manual' ? null : now(),
            'end_date' => $method === 'manual' || ! $plan->validity_days ? null : now()->addDays($plan->validity_days),
        ]);
    }

    private function validateService(Request $request): array
    {
        return $request->validate([
            'serviceId' => 'required|integer|exists:services,id',
            'serviceDuration' => 'required|integer|min:15|max:240',
            'features' => 'nullable|array|max:20',
            'features.*' => 'string|max:255',
            'serviceTags' => 'nullable|string|max:1000',
            'serviceRequirements' => 'nullable|string|max:5000',
            'subServices' => 'nullable|array|max:2',
            'subServices.*' => 'required|integer|distinct|exists:sub_services,id',
        ]);
    }

    private function validateAvailability(Request $request): array
    {
        $slots = $request->input('weekly_slots');
        if (is_string($slots)) {
            $decoded = json_decode($slots, true);
            $request->merge(['weekly_slots' => is_array($decoded) ? $decoded : []]);
        }

        return $request->validate([
            'months' => 'required|array|min:1|max:12',
            'months.*' => 'required|string|date_format:Y-m|distinct',
            'session_duration' => 'required|integer|min:15|max:240',
            'weekly_slots' => 'required|array|min:1',
            'weekly_slots.*.weekday' => 'required|string|max:20',
            'weekly_slots.*.start_time' => 'required|string',
            'weekly_slots.*.end_time' => 'required|string',
        ]);
    }

    private function replaceSlots(Availability $row, array $slots): void
    {
        $row->slots()->delete();
        foreach ($slots as $slot) {
            AvailabilitySlot::query()->create([
                'availability_id' => $row->id,
                'weekday' => $slot['weekday'],
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
            ]);
        }
    }

    private function servicePayload(ProfessionalService $service): array
    {
        $features = $service->features;
        if (is_string($features)) {
            $decoded = json_decode($features, true);
            $features = is_array($decoded) ? $decoded : [];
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
            'sub_services' => $service->subServices->map(fn ($sub) => ['id' => $sub->id, 'name' => $sub->name])->values(),
            'can_delete' => true,
        ];
    }

    private function ratePayload(Rate $rate): array
    {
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
            'features' => is_array($rate->features) ? array_values($rate->features) : [],
            'legacy_unlinked' => empty($rate->professional_service_id),
        ];
    }

    private function setupSlice(Professional $professional): array
    {
        $id = $professional->id;
        $hasServices = ProfessionalService::query()->where('professional_id', $id)->exists();
        $hasRates = Rate::query()->where('professional_id', $id)->exists();
        $hasAvailability = Availability::query()->where('professional_id', $id)->exists();
        $hasRequested = Schema::hasTable('professional_other_informations')
            && \App\Models\ProfessionalOtherInformation::query()->where('professional_id', $id)->exists();

        return [
            'has_services' => $hasServices,
            'has_rates' => $hasRates,
            'has_availability' => $hasAvailability,
            'has_requested_services' => $hasRequested,
            'complete' => $hasServices && $hasRates && $hasAvailability && $hasRequested,
        ];
    }

    private function eligibilitySlice(Professional $professional): array
    {
        $blockReason = app(ExpertCategoryRegistry::class)->bookingBlockReason($professional);

        return [
            'publicly_visible' => $professional->status === 'accepted' && (bool) $professional->active && $blockReason === null,
            'booking_eligible' => $blockReason === null,
            'booking_block_reason' => $blockReason,
            'mapping_review' => false,
            'preview_banner' => $blockReason ? ['label' => 'Not booking eligible', 'detail' => $blockReason] : null,
        ];
    }

    private function storeUploads(Request $request, string $key, string $folder): array
    {
        $files = $request->file($key, []);
        if (! is_array($files)) {
            $files = $files ? [$files] : [];
        }
        $paths = [];
        foreach ($files as $file) {
            if ($file) {
                $paths[] = $file->store($folder, 'public');
            }
        }

        return $paths;
    }

    private function imageList($value): array
    {
        $paths = is_array($value) ? $value : (is_string($value) && $value !== '' ? [$value] : []);

        return collect($paths)->map(fn ($path) => [
            'path' => $path,
            'url' => $this->mediaUrl(is_string($path) ? $path : null),
        ])->values()->all();
    }

    private function mediaUrl(?string $path): ?string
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

        return asset('storage/'.$path);
    }
}
