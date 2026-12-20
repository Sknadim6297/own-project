<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\McqAnswer;
use App\Models\Professional;
use App\Models\ProfessionalPlanPurchase;
use App\Services\ReferAndEarn\ReferralPurchaseQualification;
use App\Services\YuktiRewards\YuktiCustomerRewardHooks;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfessionalWorkspaceApiController extends Controller
{
    public function bookings(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $query = Booking::query()
            ->with(['timedates', 'service', 'subService'])
            ->where('professional_id', $professional->id)
            ->orderByDesc('id');

        if ($request->filled('search_name')) {
            $search = (string) $request->query('search_name');
            $query->where(function ($inner) use ($search) {
                $inner->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }
        if ($request->filled('plan_type')) {
            $query->where('plan_type', (string) $request->query('plan_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('search_date_from')) {
            $query->whereDate('booking_date', '>=', (string) $request->query('search_date_from'));
        }
        if ($request->filled('search_date_to')) {
            $query->whereDate('booking_date', '<=', (string) $request->query('search_date_to'));
        }

        $page = $query->paginate(15);
        $bookings = collect($page->items())->map(fn (Booking $booking) => $this->bookingListItem($booking))->values();
        $base = Booking::query()->where('professional_id', $professional->id);

        return response()->json([
            'status' => 'success',
            'bookings' => $bookings,
            'plan_types' => (clone $base)->whereNotNull('plan_type')->distinct()->pluck('plan_type')->filter()->values(),
            'statuses' => (clone $base)->whereNotNull('status')->distinct()->pluck('status')->filter()->values(),
            'has_any_bookings' => (clone $base)->exists(),
            'counts' => [
                'total_bookings' => (clone $base)->count(),
                'pending_sessions' => BookingTimedate::query()
                    ->whereHas('booking', fn ($q) => $q->where('professional_id', $professional->id))
                    ->where('status', 'pending')
                    ->count(),
            ],
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function earnings(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $margin = (float) ($professional->margin ?? 0);
        $shareFactor = max(0, 100 - $margin) / 100;

        $paid = Booking::query()
            ->where('professional_id', $professional->id)
            ->where('payment_status', 'paid')
            ->orderByDesc('id');

        if ($request->filled('start_date')) {
            $paid->whereDate('created_at', '>=', (string) $request->query('start_date'));
        }
        if ($request->filled('end_date')) {
            $paid->whereDate('created_at', '<=', (string) $request->query('end_date'));
        }

        $bookings = $paid->get();
        $gross = (float) $bookings->sum('amount');
        $base = (float) $bookings->sum('base_amount');
        $gst = (float) $bookings->sum(fn (Booking $booking) => (float) $booking->cgst_amount + (float) $booking->sgst_amount + (float) $booking->igst_amount);
        $platformFee = round($gross * ($margin / 100), 2);
        $net = round($gross * $shareFactor, 2);

        $additional = collect();
        if (Schema::hasTable('additional_services')) {
            $additionalQuery = AdditionalService::query()
                ->where('professional_id', $professional->id)
                ->where('payment_status', 'paid')
                ->orderByDesc('id');
            if ($request->filled('start_date')) {
                $additionalQuery->whereDate('created_at', '>=', (string) $request->query('start_date'));
            }
            if ($request->filled('end_date')) {
                $additionalQuery->whereDate('created_at', '<=', (string) $request->query('end_date'));
            }
            $additional = $additionalQuery->get();
        }

        $additionalGross = (float) $additional->sum('total_price');
        $additionalGst = (float) $additional->sum(fn (AdditionalService $row) => (float) $row->cgst + (float) $row->sgst + (float) $row->igst);
        $additionalCommission = (float) $additional->sum('platform_commission');
        $additionalNet = (float) $additional->sum('professional_final_amount');

        $allPaid = Booking::query()
            ->where('professional_id', $professional->id)
            ->where('payment_status', 'paid');
        $monthStart = Carbon::now()->startOfMonth();
        $previousMonthStart = Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = Carbon::now()->subMonthNoOverflow()->endOfMonth();
        $currentMonth = round(((float) (clone $allPaid)->where('created_at', '>=', $monthStart)->sum('amount')) * $shareFactor, 2);
        $previousMonth = round(((float) (clone $allPaid)->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])->sum('amount')) * $shareFactor, 2);
        $dashboardAmount = round(((float) (clone $allPaid)->sum('amount')) * $shareFactor, 2);
        $changePercent = $previousMonth > 0 ? round((($currentMonth - $previousMonth) / $previousMonth) * 100, 1) : 0.0;

        $chart = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonthsNoOverflow($i);
            $amount = round(((float) Booking::query()
                ->where('professional_id', $professional->id)
                ->where('payment_status', 'paid')
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->sum('amount')) * $shareFactor, 2);
            $chart[] = [
                'key' => $month->format('Y-m'),
                'label' => $month->format('M'),
                'amount' => $amount,
            ];
        }

        return response()->json([
            'status' => 'success',
            'currency' => 'INR',
            'dashboard' => [
                'amount' => $dashboardAmount,
                'currency' => 'INR',
                'current_month' => $currentMonth,
                'previous_month' => $previousMonth,
                'change_percent' => $changePercent,
                'has_previous_month' => $previousMonth > 0,
            ],
            'margins' => [
                'main' => $margin,
                'service_request' => (float) ($professional->service_request_margin ?? $margin),
                'negotiation_offset' => (float) ($professional->service_request_offset ?? 0),
            ],
            'filters' => [
                'start_date' => $request->query('start_date'),
                'end_date' => $request->query('end_date'),
            ],
            'filtered' => [
                'captured_gross' => round($gross + $additionalGross, 2),
                'dashboard_net' => $net,
                'consultation' => [
                    'count' => $bookings->count(),
                    'gross' => round($gross, 2),
                    'base' => round($base, 2),
                    'gst' => round($gst, 2),
                    'platform_fee' => $platformFee,
                    'platform_tax' => 0,
                    'deductions' => $platformFee,
                    'net' => $net,
                ],
                'additional_services' => [
                    'count' => $additional->count(),
                    'gross' => round($additionalGross, 2),
                    'gst' => round($additionalGst, 2),
                    'platform_commission' => round($additionalCommission, 2),
                    'net' => round($additionalNet, 2),
                ],
            ],
            'consultation_items' => $bookings->map(fn (Booking $booking) => $this->consultationInvoice($booking, $margin))->values(),
            'additional_service_items' => $additional->map(fn (AdditionalService $row) => $this->additionalInvoice($row))->values(),
            'income_chart' => $chart,
            'flags' => $this->flags(),
            'supports_search' => false,
            'supports_pagination' => false,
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

    private function ownedBooking(Professional $professional, int $bookingId): ?Booking
    {
        return Booking::query()
            ->with(['timedates', 'service', 'subService'])
            ->where('professional_id', $professional->id)
            ->where('id', $bookingId)
            ->first();
    }

    /**
     * @return list<array{index: int, name: string, available: bool}>
     */
    private function customerDocuments(Booking $booking): array
    {
        return collect(explode(',', (string) ($booking->customer_document ?? '')))
            ->map(fn ($path) => trim($path))
            ->filter()
            ->values()
            ->map(fn (string $path, int $index) => [
                'index' => $index,
                'name' => basename($path),
                'available' => true,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingDetails(Booking $booking): array
    {
        $paid = strtolower((string) $booking->payment_status) === 'paid';

        return array_merge($this->bookingListItem($booking), [
            'customer_phone' => $booking->customer_phone,
            'booking_status' => $booking->status,
            'payment' => [
                'amount' => $booking->amount !== null ? round((float) $booking->amount, 2) : null,
                'base_amount' => $booking->base_amount !== null ? round((float) $booking->base_amount, 2) : null,
                'cgst_amount' => $booking->cgst_amount !== null ? round((float) $booking->cgst_amount, 2) : null,
                'sgst_amount' => $booking->sgst_amount !== null ? round((float) $booking->sgst_amount, 2) : null,
                'igst_amount' => $booking->igst_amount !== null ? round((float) $booking->igst_amount, 2) : null,
                'paid_amount' => $booking->getAttribute('paid_amount') !== null ? round((float) $booking->getAttribute('paid_amount'), 2) : null,
                'payment_status' => $booking->payment_status,
                'paid_status' => $booking->paid_status,
                'payment_method' => $booking->payment_method,
                'transaction_id' => $booking->transaction_id,
                'payment_id' => $booking->payment_id,
            ],
            'history' => [
                'reschedule_count' => (int) ($booking->reschedule_count ?? 0),
                'original_date' => $booking->original_date,
                'original_time_slot' => $booking->original_time_slot,
                'reschedule_reason' => $booking->reschedule_reason,
                'remarks_for_professional' => $booking->remarks_for_professional,
            ],
            'sessions' => $booking->timedates->map(function (BookingTimedate $slot) use ($paid) {
                $parts = array_values(array_filter(array_map('trim', explode(',', (string) $slot->time_slot))));

                return [
                    'id' => $slot->id,
                    'date' => (string) $slot->date,
                    'time_slot' => $parts !== [] ? $parts : [(string) $slot->time_slot],
                    'status' => (string) ($slot->status ?: 'pending'),
                    'remarks' => $slot->remarks,
                    'meeting_link' => $slot->meeting_link,
                    'can_update' => $paid,
                ];
            })->values(),
            'allowed_session_statuses' => ['pending', 'completed'],
        ]);
    }

    private function downloadStoredDocument(Request $request, int $bookingId, string $kind, int $index = 0): StreamedResponse|JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $path = $kind === 'professional'
            ? (string) $booking->professional_documents
            : (collect(explode(',', (string) ($booking->customer_document ?? '')))->map(fn ($item) => trim($item))->filter()->values()->get($index) ?? '');

        if ($path === '' || ! Storage::disk('public')->exists($path)) {
            return response()->json(['status' => 'error', 'message' => 'Document not found.'], 404);
        }

        return Storage::disk('public')->download($path, basename($path));
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingListItem(Booking $booking): array
    {
        $next = $booking->timedates
            ->sortBy('date')
            ->first(fn (BookingTimedate $slot) => strtolower((string) $slot->status) === 'pending');

        $status = (string) ($booking->status ?: 'pending');

        return [
            'id' => $booking->id,
            'customer_name' => $booking->customer_name,
            'customer_email' => $booking->customer_email,
            'service_name' => $booking->service_name ?: $booking->service?->name,
            'sub_service_name' => $booking->sub_service_name ?: $booking->subService?->name,
            'plan_type' => $booking->plan_type,
            'session_type' => $booking->session_type,
            'booking_date' => $booking->booking_date,
            'time_slot' => $booking->time_slot,
            'next_session_date' => $next?->date,
            'next_session_slot' => $next?->time_slot,
            'amount' => $booking->amount !== null ? round((float) $booking->amount, 2) : null,
            'payment_status' => $booking->payment_status,
            'status' => $status,
            'status_label' => ucfirst(str_replace('_', ' ', $status)),
            'meeting_link' => $booking->getAttribute('meeting_link'),
            'remarks' => $booking->remarks,
            'professional_document' => [
                'name' => 'Professional document',
                'available' => filled($booking->professional_documents),
            ],
            'customer_documents' => $this->customerDocuments($booking),
            'chat_available' => strtolower((string) $booking->payment_status) === 'paid',
        ];
    }

    public function bookingShow(Request $request, int $bookingId): JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'booking' => $this->bookingDetails($booking),
        ]);
    }

    public function questionnaire(Request $request, int $bookingId): JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'success' => false, 'message' => 'Booking not found.'], 404);
        }

        $answers = McqAnswer::query()->with('serviceMcq')->where('booking_id', $booking->id)->get();
        if ($answers->isEmpty() && $booking->service_id) {
            $answers = McqAnswer::query()
                ->with('serviceMcq')
                ->where('user_id', $booking->user_id)
                ->where('service_id', $booking->service_id)
                ->orderByDesc('created_at')
                ->get();
        }

        $formatted = $answers->map(function (McqAnswer $answer) {
            $question = $answer->serviceMcq?->question ?: ($answer->question ?: 'Question not found');
            $value = $answer->selected_answer ?: ($answer->other_answer ?: ($answer->answer ?: 'No answer provided'));

            return [
                'question' => $question,
                'answer' => $value,
                'question_type' => $answer->serviceMcq?->question_type ?: 'text',
            ];
        })->values();

        if ($formatted->isEmpty()) {
            return response()->json([
                'status' => 'success',
                'success' => false,
                'message' => 'No MCQ questionnaire answers found for this booking. The customer may not have filled out the questionnaire yet.',
                'answers' => [],
                'booking_details' => [
                    'customer_name' => $booking->customer_name,
                    'service_name' => $booking->service_name,
                    'answers_count' => 0,
                ],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'success' => true,
            'answers' => $formatted,
            'booking_details' => [
                'customer_name' => $booking->customer_name,
                'service_name' => $booking->service_name,
                'answers_count' => $formatted->count(),
            ],
        ]);
    }

    public function updateBookingStatus(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $validated = $request->validate([
            'booking_id' => 'required|integer',
            'date' => 'required|date',
            'slot' => 'required|string',
            'remarks' => 'nullable|string',
            'status' => 'required|in:completed,pending',
        ]);

        $booking = $this->ownedBooking($professional, (int) $validated['booking_id']);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $timedate = BookingTimedate::query()
            ->where('booking_id', $booking->id)
            ->where('date', $validated['date'])
            ->first();
        if (! $timedate) {
            return response()->json(['status' => 'error', 'message' => 'Time slot not found.'], 404);
        }

        $slots = array_map('trim', explode(',', (string) $timedate->time_slot));
        if (! in_array($validated['slot'], $slots, true)) {
            return response()->json(['status' => 'error', 'message' => 'Slot not found in booking.'], 422);
        }

        $timedate->status = $validated['status'];
        $timedate->remarks = $validated['remarks'] ?? null;
        $timedate->save();

        if ($validated['status'] === 'completed') {
            McqAnswer::query()
                ->where('user_id', $booking->user_id)
                ->where('service_id', $booking->service_id)
                ->whereNull('booking_id')
                ->update(['booking_id' => $booking->id]);

            try {
                $booking->load('timedates');
                $allCompleted = $booking->timedates->isNotEmpty()
                    && $booking->timedates->every(fn ($td) => (string) $td->status === 'completed');
                if ($allCompleted && (string) $booking->payment_status === 'paid') {
                    app(YuktiCustomerRewardHooks::class)->onExpertBookingFullyCompleted((int) $booking->id);
                }
            } catch (\Throwable $e) {
                Log::error('Expert referral hook failed after session completion.', [
                    'booking_id' => $booking->id,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        try {
            $booking->load('timedates');
            $allCompleted = $booking->timedates->isNotEmpty()
                && $booking->timedates->every(fn ($td) => (string) $td->status === 'completed');
            if ($allCompleted && (string) $booking->payment_status === 'paid') {
                app(ReferralPurchaseQualification::class)->recordCompletedBooking((int) $booking->id);
            }
        } catch (\Throwable $e) {
            Log::warning('Refer & Earn booking completion evidence could not be recorded.', [
                'booking_id' => $booking->id,
                'exception_type' => $e::class,
            ]);
        }

        $booking->refresh()->load(['timedates', 'service', 'subService']);

        return response()->json([
            'status' => 'success',
            'message' => 'Booking status updated successfully.',
            'booking' => $this->bookingDetails($booking),
            'counts' => [
                'total_bookings' => Booking::query()->where('professional_id', $professional->id)->count(),
                'pending_sessions' => BookingTimedate::query()
                    ->whereHas('booking', fn ($q) => $q->where('professional_id', $professional->id))
                    ->where('status', 'pending')
                    ->count(),
            ],
        ]);
    }

    public function uploadDocument(Request $request, int $bookingId): JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $request->validate(['document' => 'required|mimes:pdf|max:2048']);
        $file = $request->file('document');
        $filename = time().'_'.uniqid().'_'.str_replace(' ', '_', $file->getClientOriginalName());
        $path = $file->storeAs('uploads/documents', $filename, 'public');
        $booking->professional_documents = $path;
        $booking->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Document uploaded successfully.',
            'booking' => $this->bookingDetails($booking->fresh(['timedates', 'service', 'subService'])),
        ]);
    }

    public function downloadProfessionalDocument(Request $request, int $bookingId): StreamedResponse|JsonResponse
    {
        return $this->downloadStoredDocument($request, $bookingId, 'professional');
    }

    public function downloadCustomerDocument(Request $request, int $bookingId, int $index): StreamedResponse|JsonResponse
    {
        return $this->downloadStoredDocument($request, $bookingId, 'customer', $index);
    }

    public function billing(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $margin = (float) ($professional->margin ?? 0);
        $query = Booking::query()->where('professional_id', $professional->id)->orderByDesc('id');
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', (string) $request->query('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', (string) $request->query('end_date'));
        }
        if ($request->filled('plan_type')) {
            $query->where('plan_type', (string) $request->query('plan_type'));
        }
        if ($request->filled('service')) {
            $query->where('service_name', (string) $request->query('service'));
        }
        if ($request->filled('payment_status')) {
            $query->where('paid_status', (string) $request->query('payment_status'));
        }

        $bookings = $query->get();
        $items = $bookings->map(fn (Booking $booking) => $this->consultationInvoice($booking, $margin))->values();
        $additional = collect();
        if (Schema::hasTable('additional_services')) {
            $additional = AdditionalService::query()
                ->where('professional_id', $professional->id)
                ->where('payment_status', 'paid')
                ->orderByDesc('id')
                ->get()
                ->map(fn (AdditionalService $row) => $this->additionalInvoice($row))
                ->values();
        }

        $subscriptions = collect();
        if (Schema::hasTable('professional_plan_purchases')) {
            $subscriptions = ProfessionalPlanPurchase::query()
                ->where('professional_id', $professional->id)
                ->latest('created_at')
                ->get()
                ->map(function (ProfessionalPlanPurchase $purchase) {
                    $price = round((float) ($purchase->price ?? $purchase->amount ?? 0), 2);

                    return [
                        'id' => $purchase->id,
                        'plan_name' => $purchase->plan_name,
                        'price' => $price,
                        'formatted_price' => '₹'.number_format($price, 2),
                        'payment_status' => $purchase->payment_status,
                        'payment_id' => $purchase->payment_id ?? null,
                        'payment_method' => $purchase->payment_method ?? null,
                        'has_receipt' => false,
                        'start_date' => optional($purchase->start_date)?->toDateString(),
                        'end_date' => optional($purchase->end_date)?->toDateString(),
                        'created_label' => $purchase->created_at?->format('d M Y'),
                        'invoice_available' => false,
                    ];
                })->values();
        }

        return response()->json([
            'status' => 'success',
            'bookings' => $items,
            'additional_service_invoices' => $additional,
            'subscription_payments' => $subscriptions,
            'services' => Booking::query()->where('professional_id', $professional->id)->whereNotNull('service_name')->distinct()->pluck('service_name')->filter()->values(),
            'margin_percentage' => $margin,
            'total_gross_amount' => round((float) $items->sum('amount'), 2),
            'total_margin_deducted' => round((float) $items->sum('margin_amount'), 2),
            'total_net_amount' => round((float) $items->sum('net_amount'), 2),
            'filters' => [
                'start_date' => $request->query('start_date'),
                'end_date' => $request->query('end_date'),
                'plan_type' => $request->query('plan_type'),
                'service' => $request->query('service'),
                'payment_status' => $request->query('payment_status'),
            ],
            'plan_types' => Booking::query()->where('professional_id', $professional->id)->whereNotNull('plan_type')->distinct()->pluck('plan_type')->filter()->values(),
            'payment_statuses' => Booking::query()->where('professional_id', $professional->id)->whereNotNull('paid_status')->distinct()->pluck('paid_status')->filter()->values(),
            'supports_search' => false,
            'supports_pagination' => false,
            'has_any_records' => $items->isNotEmpty() || $additional->isNotEmpty() || $subscriptions->isNotEmpty(),
            'flags' => $this->flags(),
        ]);
    }

    public function invoiceShow(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $id);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }

        $invoice = $this->consultationInvoice($booking, (float) ($professional->margin ?? 0));

        return response()->json([
            'status' => 'success',
            'invoice' => array_merge($invoice, [
                'customer' => [
                    'id' => $booking->user_id,
                    'name' => $booking->customer_name ?: 'Customer',
                    'email' => $booking->customer_email,
                    'phone' => $booking->customer_phone,
                ],
                'booking_date' => $booking->booking_date,
                'time_slot' => $booking->time_slot,
                'session_type' => $booking->session_type,
                'booking_status' => $booking->status,
                'paid_date' => $booking->updated_at?->toDateString(),
                'payment_id' => $booking->payment_id,
                'transaction_id' => $booking->transaction_id,
                'payment_method' => $booking->payment_method,
                'base_amount_stored' => $booking->base_amount !== null ? round((float) $booking->base_amount, 2) : null,
                'cgst_amount' => $booking->cgst_amount !== null ? round((float) $booking->cgst_amount, 2) : null,
                'sgst_amount' => $booking->sgst_amount !== null ? round((float) $booking->sgst_amount, 2) : null,
                'igst_amount' => $booking->igst_amount !== null ? round((float) $booking->igst_amount, 2) : null,
                'can_download_professional_invoice' => strtolower((string) $booking->payment_status) === 'paid',
                'can_download_customer_invoice' => strtolower((string) $booking->payment_status) === 'paid',
                'can_change_payment' => false,
                'can_change_amounts' => false,
            ]),
        ]);
    }

    public function additionalServiceShow(Request $request, int $id): JsonResponse
    {
        $professional = $this->professional($request);
        if (! Schema::hasTable('additional_services')) {
            return response()->json(['status' => 'error', 'message' => 'Additional service not found.'], 404);
        }

        $row = AdditionalService::query()
            ->with(['booking'])
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $row) {
            return response()->json(['status' => 'error', 'message' => 'Additional service not found.'], 404);
        }

        $invoice = $this->additionalInvoice($row);
        $base = round((float) ($row->base_price ?? $row->total_price), 2);

        return response()->json([
            'status' => 'success',
            'service' => array_merge($invoice, [
                'reason' => $row->reason,
                'base_price' => $base,
                'original_professional_price' => $base,
                'effective_base_price' => $base,
                'effective_total_price' => round((float) $row->total_price, 2),
                'final_price' => round((float) ($row->final_price ?? $row->total_price), 2),
                'status_label' => ucfirst((string) ($row->consulting_status ?: $row->payment_status ?: 'pending')),
                'can_set_delivery_date' => false,
                'can_mark_completed' => false,
                'admin_status' => $row->admin_status ?? null,
                'consulting_status' => $row->consulting_status,
                'negotiation_status' => $row->negotiation_status,
                'user_negotiated_price' => $row->user_negotiated_price !== null ? round((float) $row->user_negotiated_price, 2) : null,
                'user_negotiation_reason' => $row->user_negotiation_reason,
                'admin_final_negotiated_price' => $row->admin_final_negotiated_price !== null ? round((float) $row->admin_final_negotiated_price, 2) : null,
                'admin_negotiation_response' => $row->admin_negotiation_response,
                'price_history' => [],
                'delivery_date' => $row->delivery_date,
                'customer' => null,
                'booking' => $row->booking ? [
                    'id' => $row->booking->id,
                    'customer_name' => $row->booking->customer_name,
                    'service_name' => $row->booking->service_name,
                    'booking_date' => $row->booking->booking_date,
                    'amount' => $row->booking->amount !== null ? round((float) $row->booking->amount, 2) : null,
                    'status' => $row->booking->status,
                ] : null,
                'min_professional_price' => $base,
                'actions' => [
                    'can_respond_negotiation' => false,
                    'can_update_price' => false,
                    'can_set_delivery_date' => false,
                    'can_update_delivery_date' => false,
                    'can_start_consultation' => false,
                    'can_mark_completed' => false,
                    'can_complete_consultation' => false,
                    'invoice_available' => $invoice['invoice_available'],
                ],
            ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function consultationInvoice(Booking $booking, float $margin): array
    {
        $amount = round((float) $booking->amount, 2);
        $platformFee = round($amount * ($margin / 100), 2);
        $earning = round($amount - $platformFee, 2);

        return [
            'id' => $booking->id,
            'invoice_type' => 'consultation',
            'professional_invoice_no' => 'PINV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'customer_invoice_no' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'customer_name' => $booking->customer_name,
            'service_name' => $booking->service_name,
            'plan_type' => $booking->plan_type,
            'month' => $booking->month,
            'amount' => $amount,
            'transaction_number' => $booking->transaction_id,
            'paid_status' => $booking->paid_status,
            'payment_status' => $booking->payment_status,
            'captured' => strtolower((string) $booking->payment_status) === 'paid',
            'created_at' => $booking->created_at?->toIso8601String(),
            'created_label' => $booking->created_at?->format('d M Y'),
            'invoice_date' => $booking->created_at?->toDateString(),
            'customer_amount' => $amount,
            'base_amount_calc' => round((float) $booking->base_amount, 2),
            'customer_gst' => round((float) $booking->cgst_amount + (float) $booking->sgst_amount + (float) $booking->igst_amount, 2),
            'platform_fee' => $platformFee,
            'platform_cgst' => 0,
            'platform_sgst' => 0,
            'total_platform_cut' => $platformFee,
            'professional_earning' => $earning,
            'margin_amount' => $platformFee,
            'net_amount' => $earning,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function additionalInvoice(AdditionalService $row): array
    {
        return [
            'id' => $row->id,
            'invoice_type' => 'additional_service',
            'invoice_no' => 'AS-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT),
            'service_name' => $row->service_name,
            'booking_id' => (int) $row->booking_id,
            'customer_name' => null,
            'payment_status' => $row->payment_status,
            'consulting_status' => $row->consulting_status,
            'invoice_available' => strtolower((string) $row->payment_status) === 'paid',
            'base_price' => round((float) $row->base_price, 2),
            'cgst' => round((float) $row->cgst, 2),
            'sgst' => round((float) $row->sgst, 2),
            'igst' => round((float) $row->igst, 2),
            'gst_total' => round((float) $row->cgst + (float) $row->sgst + (float) $row->igst, 2),
            'total_price' => round((float) $row->total_price, 2),
            'earnings' => [
                'final_price' => $row->professional_final_amount,
                'platform_commission' => round((float) $row->platform_commission, 2),
                'professional_final_amount' => round((float) $row->professional_final_amount, 2),
                'service_request_margin' => $row->service_request_margin ?? 0,
            ],
            'created_at' => $row->created_at?->toIso8601String(),
            'created_label' => $row->created_at?->format('d M Y'),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function flags(): array
    {
        return [
            'withdrawals_supported' => false,
            'payouts_supported' => false,
            'wallet_supported' => false,
            'settlement_supported' => false,
            'refer_and_earn_financial_settlement_enabled' => false,
            'professionals_can_change_payment_status' => false,
            'professionals_can_change_invoice_amounts' => false,
        ];
    }
}
