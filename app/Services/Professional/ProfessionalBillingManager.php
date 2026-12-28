<?php

namespace App\Services\Professional;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\Professional;
use App\Models\ProfessionalPlanPurchase;
use App\Services\Dashboard\OperationalDashboard;
use App\Services\Dashboard\ProfessionalDashboardStats;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Professional billing and earnings payloads.
 * Consultation invoice math matches Professional\BillingController.
 * Headline earnings reuse ProfessionalDashboardStats / OperationalDashboard.
 */
class ProfessionalBillingManager
{
    public function __construct(
        private readonly OperationalDashboard $dashboard,
        private readonly ProfessionalDashboardStats $stats,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function earningsPayload(Request $request, Professional $professional): array
    {
        [$start, $end] = $this->dateRange($request);
        $dashboard = $this->stats->for($professional);
        $marginRate = (float) ($professional->margin ?? 20);
        $billingMargin = $professional->margin;
        $share = (100 - $marginRate) / 100;

        $capturedQuery = $this->dashboard->capturedBookings((int) $professional->id);
        $this->applyCapturedDateRange($capturedQuery, $start, $end);
        $capturedBookings = $capturedQuery->orderByDesc('created_at')->get();

        $consultation = $this->sumConsultationBreakdown($capturedBookings, $billingMargin);
        $dashboardCaptured = $this->dashboard->capturedAmount(
            (int) $professional->id,
            $start,
            $end,
        );
        $dashboardNet = round($dashboardCaptured * $share, 2);

        $additional = $this->additionalServiceEarnings($professional, $start, $end);

        return [
            'currency' => 'INR',
            'dashboard' => $dashboard['earnings'],
            'margins' => $dashboard['margins'],
            'filters' => [
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
            ],
            'filtered' => [
                'captured_gross' => $dashboardCaptured,
                'dashboard_net' => $dashboardNet,
                'consultation' => $consultation,
                'additional_services' => $additional,
            ],
            'consultation_items' => $capturedBookings
                ->map(fn (Booking $booking) => $this->presentBooking($booking, $professional, $billingMargin))
                ->values(),
            'additional_service_items' => $additional['items'],
            'income_chart' => [
                [
                    'key' => 'previous_month',
                    'label' => 'Previous month',
                    'amount' => (float) $dashboard['earnings']['previous_month'],
                ],
                [
                    'key' => 'current_month',
                    'label' => 'Current month',
                    'amount' => (float) $dashboard['earnings']['current_month'],
                ],
            ],
            'rules' => [
                'dashboard_source' => 'ProfessionalDashboardStats',
                'captured_rule' => 'payment_status=paid, or paid_status=paid when payment_status is not failed',
                'unpaid_excluded_from_earnings' => true,
                'failed_excluded_from_earnings' => true,
                'billing_totals_include_unpaid' => true,
                'additional_services_on_dashboard' => false,
                'additional_service_earnings' => 'AdditionalService::calculateProfessionalEarnings for paid services',
            ],
            'flags' => $this->flags(),
            'supports_search' => false,
            'supports_pagination' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Request $request, Professional $professional): array
    {
        $marginPercentage = $professional->margin;
        $query = Booking::with(['customer.customerProfile', 'professional.profile'])
            ->where('professional_id', $professional->id);

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }
        if ($request->filled('plan_type')) {
            $query->where('plan_type', $request->plan_type);
        }
        if ($request->filled('service')) {
            $query->where('service_name', $request->service);
        }
        if ($request->filled('payment_status')) {
            $query->where('paid_status', $request->payment_status);
        }

        $bookings = $query->orderBy('created_at', 'desc')->get();
        $items = $bookings->map(fn (Booking $booking) => $this->presentBooking($booking, $professional, $marginPercentage))->values();
        $financialItems = $items->reject(fn (array $item) => ($item['payment_environment'] ?? null) !== \App\Services\Payments\PaymentEnvironment::LIVE);

        $subscriptionHistory = ProfessionalPlanPurchase::where('professional_id', $professional->id)
            ->latest('created_at')
            ->get()
            ->map(fn (ProfessionalPlanPurchase $purchase) => $this->presentPurchase($purchase))
            ->values();

        $services = Booking::where('professional_id', $professional->id)
            ->select('service_name')
            ->distinct()
            ->whereNotNull('service_name')
            ->pluck('service_name')
            ->values();

        $additionalInvoices = AdditionalService::with(['user', 'professional'])
            ->where('professional_id', $professional->id)
            ->where('consulting_status', 'done')
            ->where('payment_status', 'paid')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (AdditionalService $service) => $this->presentAdditionalInvoice($service))
            ->values();

        return [
            'bookings' => $items,
            'additional_service_invoices' => $additionalInvoices,
            'subscription_payments' => $subscriptionHistory,
            'services' => $services,
            'margin_percentage' => $marginPercentage !== null ? (float) $marginPercentage : null,
            'total_gross_amount' => round((float) $financialItems->sum('customer_amount'), 2),
            'total_margin_deducted' => round((float) $financialItems->sum('margin_amount'), 2),
            'total_net_amount' => round((float) $financialItems->sum('net_amount'), 2),
            'filters' => [
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'plan_type' => $request->input('plan_type'),
                'service' => $request->input('service'),
                'payment_status' => $request->input('payment_status'),
            ],
            'plan_types' => ['monthly', 'quarterly', 'free_hand', 'one_time'],
            'payment_statuses' => ['paid', 'unpaid'],
            'supports_search' => false,
            'supports_pagination' => false,
            'has_any_records' => $items->isNotEmpty() || $subscriptionHistory->isNotEmpty() || $additionalInvoices->isNotEmpty(),
            'flags' => $this->flags(),
        ];
    }

    public function findOwnedBooking(Professional $professional, int $bookingId): Booking
    {
        $booking = Booking::with(['customer.customerProfile', 'professional.profile', 'timedates'])
            ->where('professional_id', $professional->id)
            ->find($bookingId);

        if (! $booking) {
            throw new ProfessionalModuleException('Invoice not found.', 404);
        }

        return $booking;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentBookingDetails(Booking $booking, Professional $professional): array
    {
        $item = $this->presentBooking($booking, $professional, $professional->margin);
        $customer = $booking->customer;
        $profile = $customer?->customerProfile;

        return [
            ...$item,
            'customer' => [
                'id' => $customer?->id,
                'name' => $booking->customer_name ?: ($customer?->name ?: 'Customer'),
                'email' => $booking->customer_email ?: ($customer?->email ?: $profile?->email),
                'phone' => $booking->customer_phone ?: ($customer?->phone ?: $profile?->phone),
            ],
            'booking_date' => $booking->booking_date ? substr((string) $booking->booking_date, 0, 10) : null,
            'time_slot' => $booking->time_slot,
            'session_type' => $booking->session_type,
            'booking_status' => $booking->status,
            'paid_date' => $booking->paid_date ? substr((string) $booking->paid_date, 0, 10) : null,
            'payment_id' => $booking->payment_id,
            'transaction_id' => $booking->transaction_id,
            'payment_method' => $booking->payment_method,
            'base_amount_stored' => $booking->base_amount !== null ? round((float) $booking->base_amount, 2) : null,
            'cgst_amount' => $booking->cgst_amount !== null ? round((float) $booking->cgst_amount, 2) : null,
            'sgst_amount' => $booking->sgst_amount !== null ? round((float) $booking->sgst_amount, 2) : null,
            'igst_amount' => $booking->igst_amount !== null ? round((float) $booking->igst_amount, 2) : null,
            'can_download_professional_invoice' => true,
            'can_download_customer_invoice' => true,
            'can_change_payment' => false,
            'can_change_amounts' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentAdditionalInvoice(AdditionalService $service): array
    {
        $service->loadMissing(['user', 'professional']);
        $gst = $service->calculateGST() ?? [
            'cgst' => (float) ($service->cgst ?? 0),
            'sgst' => (float) ($service->sgst ?? 0),
            'igst' => (float) ($service->igst ?? 0),
            'total_price' => (float) $service->getEffectiveTotalPrice(),
        ];
        $earnings = $service->calculateProfessionalEarnings();

        return [
            'id' => (int) $service->id,
            'invoice_type' => 'additional_service',
            'invoice_no' => 'INV-AS-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT).'-'.date('Y'),
            'service_name' => $service->service_name,
            'booking_id' => (int) $service->booking_id,
            'customer_name' => $service->user?->name,
            'payment_status' => $service->payment_status,
            'consulting_status' => $service->consulting_status,
            'invoice_available' => $service->consulting_status === 'done' && $service->payment_status === 'paid',
            'base_price' => round((float) $service->getEffectiveBasePrice(), 2),
            'cgst' => round((float) ($gst['cgst'] ?? 0), 2),
            'sgst' => round((float) ($gst['sgst'] ?? 0), 2),
            'igst' => round((float) ($gst['igst'] ?? 0), 2),
            'gst_total' => round((float) ($gst['cgst'] ?? 0) + (float) ($gst['sgst'] ?? 0) + (float) ($gst['igst'] ?? 0), 2),
            'total_price' => round((float) ($gst['total_price'] ?? $service->getEffectiveTotalPrice()), 2),
            'earnings' => $earnings,
            'created_at' => optional($service->created_at)?->toIso8601String(),
            'created_label' => optional($service->created_at)?->timezone('Asia/Kolkata')?->format('j M Y'),
        ];
    }

    /**
     * @param  mixed  $marginPercentage
     * @return array<string, mixed>
     */
    public function presentBooking(Booking $booking, Professional $professional, $marginPercentage): array
    {
        if (empty($booking->month)) {
            $booking->month = Carbon::parse($booking->created_at)->format('F Y');
        }

        $breakdown = $this->consultationBreakdown($booking, $marginPercentage);

        return [
            'id' => (int) $booking->id,
            'invoice_type' => 'consultation',
            'professional_invoice_no' => 'TZPRO-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'customer_invoice_no' => 'TZCUS-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'customer_name' => $booking->customer_name,
            'service_name' => $booking->service_name,
            'plan_type' => $booking->plan_type,
            'month' => $booking->month,
            'amount' => round((float) $booking->amount, 2),
            'transaction_number' => $booking->transaction_number,
            'paid_status' => $booking->paid_status,
            'payment_environment' => $booking->payment_environment,
            'is_mock_payment' => (bool) $booking->is_mock_payment,
            'is_sandbox_payment' => (bool) $booking->is_sandbox_payment,
            'payment_status' => $booking->payment_status,
            'captured' => $this->isCaptured($booking),
            'created_at' => optional($booking->created_at)?->toIso8601String(),
            'created_label' => optional($booking->created_at)?->timezone('Asia/Kolkata')?->format('j M Y'),
            'invoice_date' => optional($booking->created_at)?->format('d M Y'),
            ...$breakdown,
        ];
    }

    /**
     * Website BillingController consultation math.
     *
     * @param  mixed  $marginPercentage
     * @return array<string, float>
     */
    public function consultationBreakdown(Booking $booking, $marginPercentage): array
    {
        $amount = (float) $booking->amount;
        $baseAmount = $booking->base_amount ?? ($amount / 1.18);
        $baseAmount = (float) $baseAmount;
        $customerGST = $amount - $baseAmount;
        $platformFee = ($baseAmount * (float) ($marginPercentage ?? 0)) / 100;
        $platformFeeCGST = $platformFee * 0.09;
        $platformFeeSGST = $platformFee * 0.09;
        $totalPlatformCut = $platformFee + $platformFeeCGST + $platformFeeSGST;
        $professionalEarning = $amount - $totalPlatformCut;

        return [
            'customer_amount' => round($amount, 2),
            'base_amount_calc' => round($baseAmount, 2),
            'customer_gst' => round($customerGST, 2),
            'platform_fee' => round($platformFee, 2),
            'platform_cgst' => round($platformFeeCGST, 2),
            'platform_sgst' => round($platformFeeSGST, 2),
            'total_platform_cut' => round($totalPlatformCut, 2),
            'professional_earning' => round($professionalEarning, 2),
            'margin_amount' => round($totalPlatformCut, 2),
            'net_amount' => round($professionalEarning, 2),
        ];
    }

    public function isCaptured(Booking $booking): bool
    {
        if ($booking->payment_status === 'paid') {
            return true;
        }

        return $booking->paid_status === 'paid'
            && ($booking->payment_status === null || $booking->payment_status !== 'failed');
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function dateRange(Request $request): array
    {
        $start = null;
        $end = null;
        if ($request->filled('start_date')) {
            $start = Carbon::parse($request->start_date)->startOfDay();
        }
        if ($request->filled('end_date')) {
            $end = Carbon::parse($request->end_date)->endOfDay();
        }
        if ($start && ! $end) {
            $end = now()->endOfDay();
        }
        if ($end && ! $start) {
            $start = Carbon::create(2000, 1, 1)->startOfDay();
        }

        return [$start, $end];
    }

    private function applyCapturedDateRange($query, ?Carbon $from, ?Carbon $to): void
    {
        if (! $from || ! $to) {
            return;
        }

        $query->where(function ($dates) use ($from, $to) {
            $dates->whereBetween('paid_date', [$from->toDateString(), $to->toDateString()])
                ->orWhere(function ($fallback) use ($from, $to) {
                    $fallback->whereNull('paid_date')
                        ->whereBetween('created_at', [$from, $to]);
                });
        });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Booking>  $bookings
     * @param  mixed  $marginPercentage
     * @return array<string, float|int>
     */
    private function sumConsultationBreakdown($bookings, $marginPercentage): array
    {
        $totals = [
            'count' => $bookings->count(),
            'gross' => 0.0,
            'base' => 0.0,
            'gst' => 0.0,
            'platform_fee' => 0.0,
            'platform_tax' => 0.0,
            'deductions' => 0.0,
            'net' => 0.0,
        ];

        foreach ($bookings as $booking) {
            $row = $this->consultationBreakdown($booking, $marginPercentage);
            $totals['gross'] += $row['customer_amount'];
            $totals['base'] += $row['base_amount_calc'];
            $totals['gst'] += $row['customer_gst'];
            $totals['platform_fee'] += $row['platform_fee'];
            $totals['platform_tax'] += $row['platform_cgst'] + $row['platform_sgst'];
            $totals['deductions'] += $row['total_platform_cut'];
            $totals['net'] += $row['professional_earning'];
        }

        foreach ($totals as $key => $value) {
            if ($key !== 'count') {
                $totals[$key] = round((float) $value, 2);
            }
        }

        return $totals;
    }

    /**
     * @return array<string, mixed>
     */
    private function additionalServiceEarnings(Professional $professional, ?Carbon $start, ?Carbon $end): array
    {
        $query = AdditionalService::with(['user', 'professional'])
            ->where('professional_id', $professional->id)
            ->where('payment_status', 'paid');

        if ($start) {
            $query->where('created_at', '>=', $start);
        }
        if ($end) {
            $query->where('created_at', '<=', $end);
        }

        $items = $query->orderByDesc('created_at')->get()
            ->map(fn (AdditionalService $service) => $this->presentAdditionalInvoice($service))
            ->values();

        return [
            'count' => $items->count(),
            'gross' => round((float) $items->sum(fn ($item) => (float) ($item['earnings']['final_price'] ?? 0)), 2),
            'gst' => round((float) $items->sum('gst_total'), 2),
            'platform_commission' => round((float) $items->sum(fn ($item) => (float) ($item['earnings']['platform_commission'] ?? 0)), 2),
            'net' => round((float) $items->sum(fn ($item) => (float) ($item['earnings']['professional_final_amount'] ?? 0)), 2),
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPurchase(ProfessionalPlanPurchase $purchase): array
    {
        return [
            'id' => (int) $purchase->id,
            'plan_name' => $purchase->plan_name,
            'price' => round((float) $purchase->price, 2),
            'formatted_price' => $purchase->formatted_price,
            'payment_status' => $purchase->payment_status,
            'payment_id' => $purchase->payment_id,
            'payment_method' => $purchase->payment_method,
            'has_receipt' => filled($purchase->payment_screenshot),
            'start_date' => optional($purchase->start_date)?->format('d M Y'),
            'end_date' => optional($purchase->end_date)?->format('d M Y'),
            'created_label' => optional($purchase->created_at)?->format('d M Y'),
            'invoice_available' => false,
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
            'refer_and_earn_financial_settlement_enabled' => (bool) config('refer-and-earn.financial_settlement_enabled', false),
            'professionals_can_change_payment_status' => false,
            'professionals_can_change_invoice_amounts' => false,
        ];
    }
}
