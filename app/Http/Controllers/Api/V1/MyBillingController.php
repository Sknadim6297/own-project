<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\User;
use App\Services\Billing\CustomerBillingLedger;
use App\Services\Payments\PaymentEnvironment;
use Illuminate\Support\Facades\Schema;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Customer billing / invoices — unified consultation, additional service and programme rows.
 */
class MyBillingController extends Controller
{
    public function __construct(private readonly CustomerBillingLedger $ledger)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        $data = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'service' => ['nullable', 'string', 'max:255'],
            'plan_type' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = (int) ($data['per_page'] ?? 20);
        $page = (int) ($data['page'] ?? 1);
        $result = $this->ledger->paginate($user, $data, $page, $perPage);
        /** @var \Illuminate\Pagination\LengthAwarePaginator<int, array<string, mixed>> $items */
        $items = $result['items'];

        return response()->json([
            'status' => 'success',
            'summary' => $result['summary'],
            'services' => $result['services'],
            'items' => $items->getCollection()->values(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->showKind($request, 'consultation', $id);
    }

    public function showKind(Request $request, string $kind, int $id): JsonResponse
    {
        $user = $this->customer($request);
        $kind = CustomerBillingLedger::normalizeKind($kind);
        $item = $this->ledger->find((int) $user->id, $kind, $id, true);

        if (! $item) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'item' => $item,
        ]);
    }

    public function invoicePdf(Request $request, int $id): Response|JsonResponse
    {
        return $this->invoicePdfKind($request, 'consultation', $id);
    }

    public function invoicePdfKind(Request $request, string $kind, int $id): Response|JsonResponse
    {
        $user = $this->customer($request);
        $kind = CustomerBillingLedger::normalizeKind($kind);
        $item = $this->ledger->find((int) $user->id, $kind, $id, false);

        if (! $item || ! ($item['invoice_available'] ?? false)) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not available for this record.'], 404);
        }

        if ($kind === 'consultation') {
            return $this->consultationInvoicePdf($user, $id);
        }

        if ($kind === 'additional_service') {
            return $this->additionalServiceInvoicePdf($user, $id);
        }

        return response()->json(['status' => 'error', 'message' => 'Invoice not available for this record.'], 404);
    }

    private function consultationInvoicePdf(User $user, int $id): Response|JsonResponse
    {
        $booking = Booking::query()
            ->where('user_id', $user->id)
            ->with(['professional.profile', 'customer.customerProfile'])
            ->find($id);

        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }
        if ($denied = $this->invoiceDeniedUnlessLive($booking->payment_environment ?? null)) {
            return $denied;
        }

        $pdf = Pdf::loadView('customer.billing.invoice', [
            'booking' => $booking,
            'invoice_no' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'invoice_date' => optional($booking->created_at)?->format('d M Y'),
        ]);

        return $pdf->download('invoice-'.$booking->id.'.pdf');
    }

    private function additionalServiceInvoicePdf(User $user, int $id): Response|JsonResponse
    {
        $service = AdditionalService::with(['professional', 'booking'])
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->where('consulting_status', 'done')
            ->where('payment_status', 'paid')
            ->first();

        if (! $service) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }
        if ($denied = $this->invoiceDeniedUnlessLive($service->payment_environment ?? null)) {
            return $denied;
        }

        $invoiceNumber = 'INV-AS-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT).'-'.date('Y');
        $invoiceDate = now()->format('d M, Y');
        $pricing = [
            'base_price' => $service->getEffectiveBasePrice(),
            'cgst' => $service->cgst ?? 0,
            'sgst' => $service->sgst ?? 0,
            'igst' => $service->igst ?? 0,
            'total_price' => $service->getEffectiveTotalPrice(),
        ];
        $negotiationDetails = null;
        if ($service->negotiation_status !== 'none') {
            $negotiationDetails = [
                'negotiation_status' => $service->negotiation_status,
                'original_price' => $service->base_price,
                'user_negotiated_price' => $service->user_negotiated_price,
                'admin_final_price' => $service->admin_final_negotiated_price,
            ];
        }

        $pdf = Pdf::loadView('customer.additional-services.invoice-pdf', [
            'service' => $service,
            'customer' => $user,
            'professional' => $service->professional,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => $invoiceDate,
            'pricing' => $pricing,
            'negotiation_details' => $negotiationDetails,
        ]);

        return $pdf->download('invoice-'.$invoiceNumber.'.pdf');
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    private function invoiceDeniedUnlessLive(?string $environment): ?JsonResponse
    {
        if (! Schema::hasColumn('bookings', 'payment_environment')) {
            return null;
        }

        if (! PaymentEnvironment::isLiveFinancial($environment)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invoice is only available for verified live payments.',
            ], 404);
        }

        return null;
    }
}