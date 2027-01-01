<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BookingChatController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Customer\AdditionalServiceController;
use App\Http\Controllers\Customer\UpcomingAppointmentController;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\Professional;
use App\Models\User;
use App\Support\Booking\AdditionalServiceLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sanctum access to website customer flows that already exist for the session guard:
 * additional services, booking chat, and appointment reschedule.
 * Payment methods delegate to the existing controllers and keep Cashfree checks.
 */
class CustomerCareController extends Controller
{
    public function additionalServices(Request $request): JsonResponse
    {
        $user = $this->asCustomer($request);
        $query = AdditionalService::with('professional')->forUser($user->id);

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }
        if ($request->input('status') === 'pending') {
            $query->where('payment_status', 'pending');
        } elseif ($request->input('status') === 'paid') {
            $query->where('payment_status', 'paid');
        } elseif ($request->input('status') === 'in_progress') {
            $query->where('consulting_status', 'in_progress');
        } elseif ($request->input('status') === 'completed') {
            $query->where('consulting_status', 'done')->whereNotNull('customer_confirmed_at');
        }
        if ($request->filled('professional')) {
            $query->where('professional_id', $request->input('professional'));
        }

        $page = $query->orderByDesc('created_at')->paginate(10);

        return response()->json([
            'status' => 'success',
            'services' => $page->getCollection()->map(fn (AdditionalService $row) => $this->servicePayload($row))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function additionalService(Request $request, int $id): JsonResponse
    {
        $user = $this->asCustomer($request);
        $row = AdditionalService::with('professional')
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Additional service not found.'], 404);
        }

        return response()->json(['status' => 'success', 'service' => $this->servicePayload($row)]);
    }

    public function negotiate(Request $request, int $id)
    {
        $this->asCustomer($request);

        return app(AdditionalServiceController::class)->negotiate($request, $id);
    }

    public function confirmConsultation(Request $request, int $id)
    {
        $this->asCustomer($request);

        return app(AdditionalServiceController::class)->confirmConsultation($id);
    }

    public function paymentOrder(Request $request, int $id)
    {
        $this->asCustomer($request);

        return app(AdditionalServiceController::class)->createPaymentOrder($id);
    }

    public function paymentSuccess(Request $request, int $id)
    {
        $this->asCustomer($request);

        return app(AdditionalServiceController::class)->handlePaymentSuccess($request, $id);
    }

    public function paymentFailed(Request $request, int $id)
    {
        $this->asCustomer($request);

        return app(AdditionalServiceController::class)->handlePaymentFailure($request, $id);
    }

    public function conversations(Request $request): JsonResponse
    {
        $user = $this->asCustomer($request);
        $bookings = Booking::with('professional')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();
        $ids = $bookings->pluck('id');
        $latest = BookingChat::query()
            ->whereIn('booking_id', $ids)
            ->orderByDesc('id')
            ->get()
            ->unique('booking_id')
            ->keyBy('booking_id');
        $unread = BookingChat::query()
            ->whereIn('booking_id', $ids)
            ->where('sender_type', 'professional')
            ->where('is_read', false)
            ->selectRaw('booking_id, COUNT(*) as unread_count')
            ->groupBy('booking_id')
            ->pluck('unread_count', 'booking_id');

        return response()->json([
            'status' => 'success',
            'total_unread' => (int) $unread->sum(),
            'conversations' => $bookings->map(function (Booking $booking) use ($latest, $unread) {
                $last = $latest->get($booking->id);

                return [
                    'booking_id' => $booking->id,
                    'service_name' => $booking->service_name,
                    'status' => $booking->status,
                    'professional' => $booking->professional ? [
                        'id' => $booking->professional->id,
                        'name' => $booking->professional->name,
                    ] : null,
                    'last_message' => $last ? [
                        'message' => $last->message,
                        'sender_type' => $last->sender_type,
                        'created_at' => optional($last->created_at)->toIso8601String(),
                    ] : null,
                    'unread_count' => (int) ($unread[$booking->id] ?? 0),
                ];
            })->values(),
        ]);
    }

    public function messages(Request $request, int $bookingId)
    {
        $user = $this->asCustomer($request);
        $booking = Booking::with(['user', 'professional', 'service'])->find($bookingId);
        if (! $booking || (int) $booking->user_id !== (int) $user->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (BookingChat::where('booking_id', $bookingId)->count() === 0) {
            $professionalName = $booking->professional ? $booking->professional->name : 'Professional';
            $customerName = $booking->user ? $booking->user->name : 'Customer';
            $serviceName = $booking->service_name ?? ($booking->service->name ?? 'Service');
            BookingChat::create([
                'booking_id' => $bookingId,
                'sender_id' => 0,
                'sender_type' => 'system',
                'message' => "Hi! You are chatting regarding Booking #{$bookingId} for {$serviceName} between {$customerName} and {$professionalName}.",
                'is_system_message' => true,
                'is_read' => true,
            ]);
        }

        return app(BookingChatController::class)->getMessages($bookingId);
    }

    public function sendMessage(Request $request, int $bookingId)
    {
        $this->asCustomer($request);

        return app(BookingChatController::class)->sendMessage($request, $bookingId);
    }

    public function reschedule(Request $request, Booking $booking)
    {
        $this->asCustomer($request);

        return app(UpcomingAppointmentController::class)->reschedule($request, $booking);
    }

    private function asCustomer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(response()->json([
                'status' => 'error',
                'message' => 'Please sign in with a customer account.',
            ], 403));
        }
        Auth::guard('user')->setUser($user);

        return $user;
    }

    private function servicePayload(AdditionalService $row): array
    {
        $professional = $row->professional;
        $offset = (float) ($professional->service_request_offset ?? 10);
        $base = (float) $row->getEffectiveBasePrice();
        $min = round($base * (1 - ($offset / 100)), 2);

        return [
            'id' => $row->id,
            'service_name' => $row->service_name,
            'reason' => $row->reason,
            'booking_id' => $row->booking_id,
            'professional' => $professional ? [
                'id' => $professional->id,
                'name' => $professional->name,
            ] : null,
            'base_price' => $row->base_price !== null ? round((float) $row->base_price, 2) : null,
            'effective_base_price' => round($base, 2),
            'final_price' => round((float) $row->final_price, 2),
            'display_status' => AdditionalServiceLifecycle::displayStatus($row),
            'schedule' => AdditionalServiceLifecycle::schedulePayload($row),
            'payment_status' => $row->payment_status,
            'can_pay_online' => $row->customerCanPayOnline(),
            'consulting_status' => $row->consulting_status,
            'negotiation_status' => $row->negotiation_status,
            'user_negotiated_price' => $row->user_negotiated_price !== null ? round((float) $row->user_negotiated_price, 2) : null,
            'user_negotiation_reason' => $row->user_negotiation_reason,
            'admin_final_negotiated_price' => $row->admin_final_negotiated_price !== null ? round((float) $row->admin_final_negotiated_price, 2) : null,
            'admin_negotiation_response' => $row->admin_negotiation_response,
            'can_negotiate' => $row->canBeNegotiated(),
            'min_negotiated_price' => $min,
            'max_discount_percent' => $offset,
            'can_confirm' => $row->consulting_status === 'done' && ! $row->customer_confirmed_at,
            'customer_confirmed_at' => optional($row->customer_confirmed_at)->toIso8601String(),
            'delivery_date' => $row->delivery_date,
            'created_at' => optional($row->created_at)->toIso8601String(),
        ];
    }
}
