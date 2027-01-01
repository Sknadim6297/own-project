<?php

namespace App\Services\Professional;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\Professional;
use App\Models\User;
use App\Support\Booking\AdditionalServiceLifecycle;
use Illuminate\Http\Request;

class ProfessionalAdditionalServiceManager
{
    public const SERVICE_STATUSES = [
        'completed',
        'in_progress',
        'ready_to_start',
        'awaiting_delivery_date',
        'awaiting_payment',
        'rejected',
        'under_negotiation',
        'price_updated',
        'pending_review',
        'awaiting_admin',
        'pending',
    ];

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Request $request, Professional $professional): array
    {
        $filters = $this->filters($request);
        $query = AdditionalService::with(['user', 'booking'])
            ->forProfessional($professional->id);

        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($inner) use ($search) {
                $inner->where('service_name', 'like', "%{$search}%")
                    ->orWhere('id', 'like', "%{$search}%")
                    ->orWhere('booking_id', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($filters['customer_id']) {
            $query->where('user_id', $filters['customer_id']);
        }
        if ($filters['payment_status']) {
            $query->where('payment_status', $filters['payment_status']);
        }
        if ($filters['service_status']) {
            $this->applyServiceStatusFilter($query, $filters['service_status']);
        }
        if ($filters['date_range'] === 'custom' && $filters['from_date'] && $filters['to_date']) {
            $query->whereDate('created_at', '>=', $filters['from_date'])
                ->whereDate('created_at', '<=', $filters['to_date']);
        } elseif (in_array($filters['date_range'], ['today', 'week', 'month'], true)) {
            $startDate = match ($filters['date_range']) {
                'today' => now()->copy()->startOfDay(),
                'week' => now()->copy()->subDays(7)->startOfDay(),
                'month' => now()->copy()->subMonth()->startOfDay(),
            };
            $query->where('created_at', '>=', $startDate);
        }

        $page = $query->latest()->paginate(10)->withQueryString();
        $customers = User::query()
            ->whereIn('id', AdditionalService::forProfessional($professional->id)->select('user_id')->distinct())
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'services' => $page->getCollection()->map(fn (AdditionalService $service) => $this->presentListItem($service))->values()->all(),
            'customers' => $customers,
            'filters' => $filters,
            'service_statuses' => self::SERVICE_STATUSES,
            'payment_statuses' => ['pending', 'paid', 'failed'],
            'has_any_services' => AdditionalService::forProfessional($professional->id)->exists(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createOptions(Request $request, Professional $professional): array
    {
        $bookingId = (int) $request->input('booking_id', 0);
        $selected = null;
        if ($bookingId > 0) {
            $selected = Booking::with('user')
                ->where('id', $bookingId)
                ->where('professional_id', $professional->id)
                ->where('status', '!=', 'cancelled')
                ->first();
            if (! $selected) {
                throw new ProfessionalModuleException('Booking not found or you do not have permission to access it.', 403);
            }
        }

        return [
            'bookings' => $this->eligibleBookings($professional, (string) $request->input('search', '')),
            'selected_booking' => $selected ? $this->presentBooking($selected) : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function eligibleBookings(Professional $professional, string $search = ''): array
    {
        return Booking::with('user')
            ->where('professional_id', $professional->id)
            ->where('status', '!=', 'cancelled')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('service_name', 'like', "%{$search}%")
                        ->orWhere('id', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (Booking $booking) => $this->presentBooking($booking))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function quote(float $basePrice): array
    {
        $service = new AdditionalService();
        $gst = $service->calculateGST($basePrice) ?? [
            'base_price' => $basePrice,
            'cgst' => 0,
            'sgst' => 0,
            'igst' => 0,
            'total_price' => $basePrice,
        ];

        return [
            'base_price' => round((float) $gst['base_price'], 2),
            'cgst' => round((float) $gst['cgst'], 2),
            'sgst' => round((float) $gst['sgst'], 2),
            'igst' => round((float) $gst['igst'], 2),
            'total_price' => round((float) $gst['total_price'], 2),
        ];
    }

    public function findOwned(Professional $professional, int $id): AdditionalService
    {
        $service = AdditionalService::with(['user', 'booking', 'professional'])
            ->where('id', $id)
            ->where('professional_id', $professional->id)
            ->first();

        if (! $service) {
            throw new ProfessionalModuleException('Additional service not found.', 404);
        }

        return $service;
    }

    public function recentDuplicate(Professional $professional, int $bookingId, string $serviceName, float $basePrice): ?AdditionalService
    {
        return AdditionalService::query()
            ->where('professional_id', $professional->id)
            ->where('booking_id', $bookingId)
            ->where('service_name', $serviceName)
            ->where('base_price', $basePrice)
            ->where('created_at', '>=', now()->subSeconds(8))
            ->latest('id')
            ->first();
    }

    public function minimumProfessionalPrice(AdditionalService $service): float
    {
        return round(((float) $service->base_price) * 0.5, 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function presentListItem(AdditionalService $service): array
    {
        $status = $this->statusBadge($service);

        return [
            'id' => (int) $service->id,
            'service_name' => $service->service_name,
            'customer_name' => $service->user?->name,
            'booking_id' => (int) $service->booking_id,
            'final_price' => round((float) $service->final_price, 2),
            'payment_status' => $service->payment_status,
            'display_status' => AdditionalServiceLifecycle::displayStatus($service),
            'schedule' => AdditionalServiceLifecycle::schedulePayload($service),
            'status_label' => $status['label'],
            'status_hint' => $status['hint'],
            'created_at' => optional($service->created_at)?->toIso8601String(),
            'can_remove' => AdditionalServiceLifecycle::canRemove($service),
            'can_set_delivery_date' => $service->canSetDeliveryDate(),
            'can_mark_completed' => $service->canBeCompletedByProfessional(),
            'invoice_available' => $service->consulting_status === 'done' && $service->payment_status === 'paid',
            'removed_at' => optional($service->removed_at)?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetails(AdditionalService $service): array
    {
        $service->loadMissing(['user', 'booking', 'professional']);
        $effectiveBase = (float) $service->getEffectiveBasePrice();
        $gst = $service->calculateGST() ?? [
            'cgst' => (float) ($service->cgst ?? 0),
            'sgst' => (float) ($service->sgst ?? 0),
            'igst' => (float) ($service->igst ?? 0),
            'total_price' => (float) $service->getEffectiveTotalPrice(),
        ];
        $earnings = $service->calculateProfessionalEarnings();
        $status = $this->statusBadge($service);
        $history = [];
        if ($service->price_history) {
            $decoded = is_array($service->price_history) ? $service->price_history : json_decode((string) $service->price_history, true);
            $history = is_array($decoded) ? $decoded : [];
        }

        return [
            ...$this->presentListItem($service),
            'reason' => $service->reason,
            'base_price' => round((float) $service->base_price, 2),
            'original_professional_price' => round((float) $service->original_professional_price, 2),
            'effective_base_price' => round($effectiveBase, 2),
            'effective_total_price' => round((float) $service->getEffectiveTotalPrice(), 2),
            'cgst' => round((float) ($gst['cgst'] ?? $service->cgst ?? 0), 2),
            'sgst' => round((float) ($gst['sgst'] ?? $service->sgst ?? 0), 2),
            'igst' => round((float) ($gst['igst'] ?? $service->igst ?? 0), 2),
            'gst_total' => round((float) ($gst['cgst'] ?? 0) + (float) ($gst['sgst'] ?? 0) + (float) ($gst['igst'] ?? 0), 2),
            'admin_status' => $service->admin_status,
            'professional_status' => $service->professional_status,
            'user_status' => $service->user_status,
            'consulting_status' => $service->consulting_status,
            'negotiation_status' => $service->negotiation_status,
            'user_negotiated_price' => $service->user_negotiated_price !== null ? round((float) $service->user_negotiated_price, 2) : null,
            'user_negotiation_reason' => $service->user_negotiation_reason,
            'admin_final_negotiated_price' => $service->admin_final_negotiated_price !== null ? round((float) $service->admin_final_negotiated_price, 2) : null,
            'admin_negotiation_response' => $service->admin_negotiation_response,
            'admin_reason' => $service->admin_reason,
            'price_modification_reason' => $service->price_modification_reason,
            'price_history' => $history,
            'delivery_date' => optional($service->delivery_date)?->toDateString(),
            'delivery_date_reason' => $service->delivery_date_reason,
            'delivery_date_set' => (bool) $service->delivery_date_set,
            'customer_confirmed_at' => optional($service->customer_confirmed_at)?->toIso8601String(),
            'professional_completed_at' => optional($service->professional_completed_at)?->toIso8601String(),
            'professional_payment_status' => $service->professional_payment_status,
            'professional_payment_processed_at' => optional($service->professional_payment_processed_at)?->toIso8601String(),
            'payment_transaction_id' => $service->payment_transaction_id,
            'customer' => $service->user ? [
                'id' => (int) $service->user->id,
                'name' => $service->user->name,
                'email' => $service->user->email,
                'phone' => $service->user->phone,
            ] : null,
            'booking' => $service->booking ? $this->presentBooking($service->booking) : null,
            'earnings' => [
                'final_price' => round((float) $earnings['final_price'], 2),
                'platform_commission' => round((float) $earnings['platform_commission'], 2),
                'professional_final_amount' => round((float) $earnings['professional_final_amount'], 2),
                'service_request_margin' => round((float) $earnings['service_request_margin'], 2),
            ],
            'min_professional_price' => $this->minimumProfessionalPrice($service),
            'status_label' => $status['label'],
            'actions' => [
                'can_remove' => AdditionalServiceLifecycle::canRemove($service),
                'can_respond_negotiation' => $service->negotiation_status === 'user_negotiated',
                'can_update_price' => $service->admin_status === 'approved' && $service->negotiation_status !== 'user_negotiated',
                'can_set_delivery_date' => $service->canSetDeliveryDate(),
                'can_update_delivery_date' => $service->canUpdateDeliveryDate() && (bool) $service->delivery_date,
                'can_start_consultation' => $service->canStartConsultation(),
                'can_mark_completed' => $service->canBeCompletedByProfessional(),
                'can_complete_consultation' => $service->canCompleteConsultation(),
                'invoice_available' => $service->consulting_status === 'done' && $service->payment_status === 'paid',
            ],
        ];
    }

    /**
     * @return array{search: string, customer_id: ?int, payment_status: ?string, service_status: ?string, date_range: ?string, from_date: ?string, to_date: ?string}
     */
    private function filters(Request $request): array
    {
        $serviceStatus = (string) $request->input('service_status', '');
        $paymentStatus = (string) $request->input('payment_status', '');
        $dateRange = (string) $request->input('date_range', '');

        return [
            'search' => trim((string) $request->input('search', '')),
            'customer_id' => $request->filled('customer_id') ? (int) $request->input('customer_id') : null,
            'payment_status' => in_array($paymentStatus, ['pending', 'paid', 'failed'], true) ? $paymentStatus : null,
            'service_status' => in_array($serviceStatus, self::SERVICE_STATUSES, true) ? $serviceStatus : null,
            'date_range' => in_array($dateRange, ['today', 'week', 'month', 'custom'], true) ? $dateRange : null,
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
        ];
    }

    private function applyServiceStatusFilter($query, string $status): void
    {
        $query->where(function ($statusQuery) use ($status) {
            switch ($status) {
                case 'completed':
                    $statusQuery->where('consulting_status', 'done')->whereNotNull('customer_confirmed_at');
                    break;
                case 'in_progress':
                    $statusQuery->where('consulting_status', 'in_progress');
                    break;
                case 'ready_to_start':
                    $statusQuery->where('admin_status', 'approved')->where('payment_status', 'paid')->where('delivery_date_set', true);
                    break;
                case 'awaiting_delivery_date':
                    $statusQuery->where('admin_status', 'approved')
                        ->where('payment_status', 'paid')
                        ->where(function ($inner) {
                            $inner->where('delivery_date_set', false)->orWhereNull('delivery_date_set');
                        });
                    break;
                case 'awaiting_payment':
                    $statusQuery->where('admin_status', 'approved')
                        ->where(function ($inner) {
                            $inner->where('payment_status', '!=', 'paid')->orWhereNull('payment_status');
                        });
                    break;
                case 'rejected':
                    $statusQuery->where('admin_status', 'rejected');
                    break;
                case 'under_negotiation':
                    $statusQuery->where('admin_status', 'pending')->where('negotiation_status', 'user_negotiated');
                    break;
                case 'price_updated':
                    $statusQuery->where('admin_status', 'pending')->where('negotiation_status', 'admin_responded');
                    break;
                case 'pending_review':
                    $statusQuery->where('admin_status', 'pending')
                        ->whereNotIn('negotiation_status', ['user_negotiated', 'admin_responded'])
                        ->where('professional_status', 'pending');
                    break;
                case 'awaiting_admin':
                    $statusQuery->where('admin_status', 'pending')
                        ->whereNotIn('negotiation_status', ['user_negotiated', 'admin_responded'])
                        ->where('professional_status', 'approved');
                    break;
                case 'pending':
                    $statusQuery->where('admin_status', 'pending')
                        ->whereNotIn('negotiation_status', ['user_negotiated', 'admin_responded'])
                        ->where(function ($inner) {
                            $inner->whereNull('professional_status')
                                ->orWhereNotIn('professional_status', ['pending', 'approved']);
                        });
                    break;
            }
        });
    }

    /**
     * @return array{label: string, hint: ?string}
     */
    private function statusBadge(AdditionalService $service): array
    {
        if ($service->consulting_status === 'done' && $service->customer_confirmed_at) {
            return ['label' => 'Completed', 'hint' => null];
        }
        if ($service->consulting_status === 'in_progress') {
            return ['label' => 'In Progress', 'hint' => null];
        }
        if ($service->admin_status === 'approved') {
            if ($service->payment_status === 'paid') {
                return $service->delivery_date_set
                    ? ['label' => 'Ready to Start', 'hint' => 'Delivery date set']
                    : ['label' => 'Awaiting Delivery Date', 'hint' => 'Set a delivery date to proceed'];
            }

            return ['label' => 'Awaiting Payment', 'hint' => 'Customer payment is pending'];
        }
        if ($service->admin_status === 'rejected') {
            return ['label' => 'Rejected', 'hint' => $service->admin_reason];
        }
        if ($service->admin_status === 'pending') {
            if ($service->negotiation_status === 'user_negotiated') {
                return ['label' => 'Under Negotiation', 'hint' => 'Awaiting review'];
            }
            if ($service->negotiation_status === 'admin_responded') {
                return ['label' => 'Price Updated', 'hint' => 'Awaiting customer response'];
            }
            if ($service->professional_status === 'pending') {
                return ['label' => 'Pending Review', 'hint' => 'Awaiting approval'];
            }
            if ($service->professional_status === 'approved') {
                return ['label' => 'Awaiting Admin', 'hint' => 'Under review'];
            }
        }

        return ['label' => 'Pending', 'hint' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBooking(Booking $booking): array
    {
        return [
            'id' => (int) $booking->id,
            'customer_name' => $booking->customer_name ?: $booking->user?->name,
            'service_name' => $booking->service_name,
            'booking_date' => $booking->booking_date,
            'amount' => $booking->amount !== null ? round((float) $booking->amount, 2) : null,
            'status' => $booking->status,
        ];
    }
}
