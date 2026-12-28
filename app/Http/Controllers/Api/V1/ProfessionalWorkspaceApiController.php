<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\Professional;
use App\Models\ProfessionalPlanPurchase;
use App\Services\Professional\ProfessionalBookingManager;
use App\Services\Professional\ProfessionalModuleException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalWorkspaceApiController extends Controller
{
    public function bookings(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        return response()->json([
            'status' => 'success',
            ...app(ProfessionalBookingManager::class)->listPayload($request, $professional),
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

    private function bookingManager(): ProfessionalBookingManager
    {
        return app(ProfessionalBookingManager::class);
    }

    private function moduleError(ProfessionalModuleException $exception): JsonResponse
    {
        $status = in_array($exception->status, [403, 404, 422], true) ? $exception->status : 500;

        return response()->json(['status' => 'error', 'success' => false, 'message' => $exception->getMessage()], $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingDetails(Booking $booking): array
    {
        $unread = BookingChat::query()
            ->where('booking_id', $booking->id)
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->count();

        return [
            ...$this->bookingManager()->presentDetails($booking),
            'chat_unread_count' => $unread,
        ];
    }

    private function downloadStoredDocument(Request $request, int $bookingId, string $kind, ?int $index = null): BinaryFileResponse|Response|JsonResponse
    {
        try {
            return $this->bookingManager()->downloadDocument($this->professional($request), $bookingId, $kind, $index);
        } catch (ProfessionalModuleException $exception) {
            return $this->moduleError($exception);
        }
    }

    public function bookingShow(Request $request, int $bookingId): JsonResponse
    {
        try {
            $booking = $this->bookingManager()->findOwned($this->professional($request), $bookingId);
        } catch (ProfessionalModuleException $exception) {
            return $this->moduleError($exception);
        }

        return response()->json([
            'status' => 'success',
            'booking' => $this->bookingDetails($booking),
        ]);
    }

    public function questionnaire(Request $request, int $bookingId): JsonResponse
    {
        try {
            $result = $this->bookingManager()->questionnaire($this->professional($request), $bookingId);
        } catch (ProfessionalModuleException $exception) {
            return $this->moduleError($exception);
        }

        return response()->json(['status' => 'success', ...$result]);
    }

    public function updateBookingStatus(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $manager = $this->bookingManager();

        try {
            $result = $manager->updateStatus($request, $professional);
            $booking = $manager->findOwned($professional, (int) $request->input('booking_id'));
        } catch (ProfessionalModuleException $exception) {
            return $this->moduleError($exception);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['message'],
            'booking' => $this->bookingDetails($booking),
            'counts' => $result['counts'],
        ]);
    }

    public function uploadDocument(Request $request, int $bookingId): JsonResponse
    {
        $professional = $this->professional($request);
        $manager = $this->bookingManager();

        try {
            $result = $manager->uploadDocument($request, $professional, $bookingId);
            $booking = $manager->findOwned($professional, $bookingId);
        } catch (ProfessionalModuleException $exception) {
            return $this->moduleError($exception);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['message'],
            'booking' => $this->bookingDetails($booking),
        ]);
    }

    public function downloadProfessionalDocument(Request $request, int $bookingId): BinaryFileResponse|Response|JsonResponse
    {
        return $this->downloadStoredDocument($request, $bookingId, 'professional');
    }

    public function downloadCustomerDocument(Request $request, int $bookingId, int $index): BinaryFileResponse|Response|JsonResponse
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
