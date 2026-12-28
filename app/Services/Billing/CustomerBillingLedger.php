<?php

namespace App\Services\Billing;

use App\Services\Payments\PaymentEnvironment;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\EventBooking;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CustomerBillingLedger
{
    private const TIMEZONE = 'Asia/Kolkata';

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, services: Collection<int, string>, items: LengthAwarePaginator<int, array<string, mixed>>}
     */
    public function paginate(User $user, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $items = $this->collectItems((int) $user->id, $filters);
        $financial = $items->filter(fn (array $row) => ($row['payment_environment'] ?? null) === PaymentEnvironment::LIVE);

        $total = $items->count();
        $offset = max(0, ($page - 1) * $perPage);
        $slice = $items->slice($offset, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => request()?->url(), 'query' => request()?->query() ?? []]
        );

        return [
            'summary' => [
                'total_paid' => round((float) $financial->sum('amount'), 2),
                'transaction_count' => $financial->count(),
                'unique_services' => $financial->pluck('service_name')->filter()->unique()->count(),
                'professionals' => $financial->pluck('professional.id')->filter()->unique()->count(),
                'currency' => 'INR',
                'sandbox_total' => round((float) $items->filter(fn (array $row) => ($row['payment_environment'] ?? null) === PaymentEnvironment::SANDBOX)->sum('amount'), 2),
                'unknown_total' => round((float) $items->filter(fn (array $row) => ($row['payment_environment'] ?? null) === PaymentEnvironment::UNKNOWN)->sum('amount'), 2),
            ],
            'services' => $items->pluck('service_name')->filter()->unique()->values(),
            'items' => $paginator,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allRowsForUser(int $userId, array $filters = []): array
    {
        return $this->collectItems($userId, $filters)->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $userId, string $kind, int $id, bool $detailed = false): ?array
    {
        $kind = $this->normalizeKind($kind);
        if ($kind === 'consultation') {
            $booking = Booking::query()->where('user_id', $userId)->with('professional:id,name')->find($id);

            return $booking ? $this->fromBooking($booking, $detailed) : null;
        }

        if ($kind === 'additional_service') {
            $service = AdditionalService::query()
                ->where('user_id', $userId)
                ->with('professional:id,name')
                ->find($id);

            return $service && $this->additionalVisible($service)
                ? $this->fromAdditionalService($service, $detailed)
                : null;
        }

        $eventBooking = EventBooking::query()->where('user_id', $userId)->find($id);

        return $eventBooking && $this->programmeVisible($eventBooking)
            ? $this->fromProgramme($eventBooking, $detailed)
            : null;
    }

    public static function normalizeKind(string $kind): string
    {
        return match ($kind) {
            'consultation', 'booking' => 'consultation',
            'additional_service', 'additional', 'additional-service' => 'additional_service',
            'programme', 'programme_event', 'event', 'event_booking' => 'programme',
            default => $kind,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function collectItems(int $userId, array $filters): Collection
    {
        $rows = collect();

        $bookingQuery = Booking::query()->where('user_id', $userId)->with('professional:id,name');
        $this->applyDateFilters($bookingQuery, $filters, 'created_at');
        if (! empty($filters['service'])) {
            $bookingQuery->where('service_name', $filters['service']);
        }
        if (! empty($filters['plan_type'])) {
            $bookingQuery->where('plan_type', $filters['plan_type']);
        }
        foreach ($bookingQuery->orderByDesc('created_at')->orderByDesc('id')->get() as $booking) {
            $rows->push($this->fromBooking($booking, false));
        }

        if (Schema::hasTable('additional_services')) {
            $additionalQuery = AdditionalService::query()
                ->where('user_id', $userId)
                ->where('payment_status', 'paid')
                ->with('professional:id,name');
            $this->applyDateFilters($additionalQuery, $filters, 'created_at');
            if (! empty($filters['service'])) {
                $additionalQuery->where('service_name', $filters['service']);
            }
            foreach ($additionalQuery->orderByDesc('created_at')->orderByDesc('id')->get() as $service) {
                if (! $this->additionalVisible($service)) {
                    continue;
                }
                $rows->push($this->fromAdditionalService($service, false));
            }
        }

        if (Schema::hasTable('event_bookings')) {
            $eventQuery = EventBooking::query()
                ->where('user_id', $userId)
                ->whereIn('payment_status', ['success', 'paid']);
            $this->applyDateFilters($eventQuery, $filters, 'created_at');
            if (! empty($filters['service'])) {
                $eventQuery->where('event_name', 'like', '%'.$filters['service'].'%');
            }
            foreach ($eventQuery->orderByDesc('created_at')->orderByDesc('id')->get() as $eventBooking) {
                if (! $this->programmeVisible($eventBooking)) {
                    continue;
                }
                $rows->push($this->fromProgramme($eventBooking, false));
            }
        }

        return $rows
            ->sortByDesc(fn (array $row) => ($row['created_at'] ?? '').'#'.str_pad((string) ($row['id'] ?? 0), 12, '0', STR_PAD_LEFT))
            ->values()
            ->unique(fn (array $row) => ($row['kind'] ?? '').':'.($row['id'] ?? 0))
            ->values();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyDateFilters($query, array $filters, string $column): void
    {
        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $query->whereBetween($column, [
                Carbon::parse($filters['start_date'])->startOfDay(),
                Carbon::parse($filters['end_date'])->endOfDay(),
            ]);
        } elseif (! empty($filters['start_date'])) {
            $query->where($column, '>=', Carbon::parse($filters['start_date'])->startOfDay());
        } elseif (! empty($filters['end_date'])) {
            $query->where($column, '<=', Carbon::parse($filters['end_date'])->endOfDay());
        }
    }

  private function additionalVisible(AdditionalService $service): bool
    {
        return $service->payment_status === 'paid';
    }

    private function programmeVisible(EventBooking $booking): bool
    {
        if (! in_array((string) $booking->payment_status, ['success', 'paid'], true)) {
            return false;
        }

        return (float) ($booking->total_price ?? 0) > 0 || filled($booking->order_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function fromBooking(Booking $booking, bool $detailed): array
    {
        $environment = app(\App\Services\Payments\VerifiedPaymentEnvironmentClassifier::class)->forBooking($booking);
        $mock = $environment === PaymentEnvironment::MOCK;
        $sandbox = $environment === PaymentEnvironment::SANDBOX;
        $financial = PaymentEnvironment::isLiveFinancial($environment);

        $payload = [
            'kind' => 'consultation',
            'id' => (int) $booking->id,
            'service_type' => 'Consultation',
            'invoice_no' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'reference' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'service_name' => $booking->service_name,
            'plan_type' => $booking->plan_type,
            'session_type' => $booking->session_type,
            'amount' => $booking->amount !== null ? round((float) $booking->amount, 2) : null,
            'currency' => 'INR',
            'payment_status' => $booking->payment_status,
            'paid_status' => $booking->paid_status,
            'payment_environment' => $environment,
            'is_mock_payment' => $mock,
            'is_sandbox_payment' => $sandbox,
            'is_financial' => $financial,
            'sandbox_payment_label' => $sandbox ? 'Sandbox test payment' : (PaymentEnvironment::isUnknown($environment) ? 'Unverified payment environment' : null),
            'status' => $booking->status,
            'invoice_available' => true,
            'created_at' => optional($booking->created_at)?->timezone(self::TIMEZONE)?->toIso8601String(),
            'created_label' => optional($booking->created_at)?->timezone(self::TIMEZONE)?->format('j M Y'),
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

    /**
     * @return array<string, mixed>
     */
    private function fromAdditionalService(AdditionalService $service, bool $detailed): array
    {
        $amount = round((float) $service->getEffectiveTotalPrice(), 2);
        $environment = app(\App\Services\Payments\VerifiedPaymentEnvironmentClassifier::class)->forAdditionalService($service);
        $sandbox = $environment === PaymentEnvironment::SANDBOX;
        $financial = PaymentEnvironment::isLiveFinancial($environment);

        $invoiceReady = $service->consulting_status === 'done';

        $payload = [
            'kind' => 'additional_service',
            'id' => (int) $service->id,
            'service_type' => 'Additional service',
            'invoice_no' => 'INV-AS-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT),
            'reference' => 'INV-AS-'.str_pad((string) $service->id, 6, '0', STR_PAD_LEFT),
            'service_name' => $service->service_name,
            'plan_type' => null,
            'session_type' => null,
            'amount' => $amount,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'paid_status' => 'paid',
            'payment_environment' => $environment,
            'is_mock_payment' => false,
            'is_sandbox_payment' => $sandbox,
            'is_financial' => $financial,
            'sandbox_payment_label' => $sandbox ? 'Sandbox test payment' : (PaymentEnvironment::isUnknown($environment) ? 'Unverified payment environment' : null),
            'status' => $service->consulting_status,
            'invoice_available' => $invoiceReady && PaymentEnvironment::isLiveFinancial($environment),
            'created_at' => optional($service->created_at)?->timezone(self::TIMEZONE)?->toIso8601String(),
            'created_label' => optional($service->created_at)?->timezone(self::TIMEZONE)?->format('j M Y'),
            'professional' => $service->professional ? [
                'id' => (int) $service->professional->id,
                'name' => (string) $service->professional->name,
            ] : null,
        ];

        if ($detailed) {
            $payload['booking_date'] = null;
            $payload['time_slot'] = null;
            $payload['sub_service_name'] = null;
            $payload['delivery_date'] = $service->delivery_date;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function fromProgramme(EventBooking $booking, bool $detailed): array
    {
        $amount = round((float) ($booking->total_price ?? 0), 2);
        $environment = app(\App\Services\Payments\VerifiedPaymentEnvironmentClassifier::class)->forEventBooking($booking);
        $sandbox = $environment === PaymentEnvironment::SANDBOX;
        $financial = PaymentEnvironment::isLiveFinancial($environment) && $amount > 0;

        $payload = [
            'kind' => 'programme',
            'id' => (int) $booking->id,
            'service_type' => 'Programme / event',
            'invoice_no' => 'EVT-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'reference' => filled($booking->order_id) ? (string) $booking->order_id : 'EVT-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'service_name' => $booking->event_name ?: 'Programme booking',
            'plan_type' => null,
            'session_type' => $booking->type,
            'amount' => $amount,
            'currency' => 'INR',
            'payment_status' => $booking->payment_status,
            'paid_status' => $booking->payment_status,
            'payment_environment' => $environment,
            'is_mock_payment' => false,
            'is_sandbox_payment' => $sandbox,
            'is_financial' => $financial,
            'sandbox_payment_label' => $sandbox ? 'Sandbox test payment' : (PaymentEnvironment::isUnknown($environment) ? 'Unverified payment environment' : null),
            'status' => $booking->payment_status,
            'invoice_available' => false,
            'created_at' => optional($booking->created_at)?->timezone(self::TIMEZONE)?->toIso8601String(),
            'created_label' => optional($booking->created_at)?->timezone(self::TIMEZONE)?->format('j M Y'),
            'professional' => null,
        ];

        if ($detailed) {
            $payload['booking_date'] = optional($booking->event_date)?->format('Y-m-d');
            $payload['time_slot'] = null;
            $payload['sub_service_name'] = $booking->location;
            $payload['persons'] = (int) $booking->persons;
        }

        return $payload;
    }

}