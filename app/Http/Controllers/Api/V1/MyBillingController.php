<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Customer billing / invoices — same booking payment rows as /customer/billing.
 */
class MyBillingController extends Controller
{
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

        $base = Booking::query()->where('user_id', $user->id);

        if (! empty($data['start_date']) && ! empty($data['end_date'])) {
            $base->whereBetween('created_at', [
                Carbon::parse($data['start_date'])->startOfDay(),
                Carbon::parse($data['end_date'])->endOfDay(),
            ]);
        } elseif (! empty($data['start_date'])) {
            $base->where('created_at', '>=', Carbon::parse($data['start_date'])->startOfDay());
        } elseif (! empty($data['end_date'])) {
            $base->where('created_at', '<=', Carbon::parse($data['end_date'])->endOfDay());
        }

        if (! empty($data['service'])) {
            $base->where('service_name', $data['service']);
        }
        if (! empty($data['plan_type'])) {
            $base->where('plan_type', $data['plan_type']);
        }

        $allForSummary = (clone $base)->realFinancial()->get(['id', 'amount', 'service_name', 'professional_id']);
        $perPage = (int) ($data['per_page'] ?? 20);
        $page = (clone $base)
            ->with('professional:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'summary' => [
                'total_paid' => round((float) $allForSummary->sum('amount'), 2),
                'transaction_count' => $allForSummary->count(),
                'unique_services' => $allForSummary->pluck('service_name')->filter()->unique()->count(),
                'professionals' => $allForSummary->pluck('professional_id')->filter()->unique()->count(),
                'currency' => 'INR',
            ],
            'services' => Booking::query()
                ->where('user_id', $user->id)
                ->distinct()
                ->pluck('service_name')
                ->filter()
                ->values(),
            'items' => $page->getCollection()->map(fn (Booking $booking) => $this->item($booking))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $this->customer($request);
        $booking = Booking::query()
            ->where('user_id', $user->id)
            ->with(['professional.profile', 'customer.customerProfile'])
            ->find($id);

        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'item' => $this->item($booking, detailed: true),
        ]);
    }

    public function invoicePdf(Request $request, int $id): Response|JsonResponse
    {
        $user = $this->customer($request);
        $booking = Booking::query()
            ->where('user_id', $user->id)
            ->with(['professional.profile', 'customer.customerProfile'])
            ->find($id);

        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found.'], 404);
        }

        $pdf = Pdf::loadView('customer.billing.invoice', [
            'booking' => $booking,
            'invoice_no' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'invoice_date' => optional($booking->created_at)?->format('d M Y'),
        ]);

        return $pdf->download('invoice-'.$booking->id.'.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Booking $booking, bool $detailed = false): array
    {
        $payload = [
            'id' => (int) $booking->id,
            'invoice_no' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'service_name' => $booking->service_name,
            'plan_type' => $booking->plan_type,
            'session_type' => $booking->session_type,
            'amount' => $booking->amount !== null ? round((float) $booking->amount, 2) : null,
            'currency' => 'INR',
            'payment_status' => $booking->payment_status,
            'paid_status' => $booking->paid_status,
            'is_mock_payment' => (bool) $booking->is_mock_payment,
            'status' => $booking->status,
            'created_at' => optional($booking->created_at)?->timezone('Asia/Kolkata')?->toIso8601String(),
            'created_label' => optional($booking->created_at)?->timezone('Asia/Kolkata')?->format('j M Y'),
            'professional' => $booking->professional ? [
                'id' => (int) $booking->professional->id,
                'name' => (string) $booking->professional->name,
            ] : null,
        ];

        if ($detailed) {
            $payload['booking_date'] = $booking->booking_date
                ? substr((string) $booking->booking_date, 0, 10)
                : null;
            $payload['time_slot'] = $booking->time_slot;
            $payload['sub_service_name'] = $booking->sub_service_name;
        }

        return $payload;
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
