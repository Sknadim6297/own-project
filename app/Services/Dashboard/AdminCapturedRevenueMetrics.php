<?php

namespace App\Services\Dashboard;

use App\Models\Booking;
use App\Models\CashfreePaymentOrder;
use App\Models\ConsultationGatewayEvent;
use App\Models\SessionPlanPurchase;
use App\Services\Payments\PaymentEnvironment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Admin dashboard gross captured revenue — verified live gateway collections only.
 * Excludes sandbox/mock, failed/pending, and prepaid session draw-down bookings.
 * Session packages are counted once via Cashfree order or SessionPlanPurchase, not per session.
 */
final class AdminCapturedRevenueMetrics
{
    public const PERIOD_LABEL = 'All time · live gateway captured';

    /**
     * @return array{
     *     amount: float,
     *     formatted: string,
     *     period_label: string,
     *     hint: string,
     *     href: string,
     *     order_count: int,
     *     booking_line_count: int,
     *     plan_line_count: int
     * }
     */
    public function summary(?Carbon $from = null, ?Carbon $to = null): array
    {
        $merchantOrderIds = [];
        $orderTotal = $this->sumFinalizedLiveCashfreeOrders($from, $to, $merchantOrderIds);
        $bookingTotal = $this->sumCapturedLiveBookings($from, $to, $merchantOrderIds);
        $planTotal = $this->sumCapturedLiveSessionPlans($from, $to, $merchantOrderIds);

        $amount = round($orderTotal['amount'] + $bookingTotal['amount'] + $planTotal['amount'], 2);

        return [
            'amount' => $amount,
            'formatted' => '₹'.number_format($amount, 2),
            'period_label' => self::PERIOD_LABEL,
            'hint' => 'Gross live online captures (Cashfree finalized). Excludes sandbox, mock, unpaid, failed, prepaid session bookings, refunds and professional settlements.',
            'href' => route('admin.customer.billing', ['live_captured' => 1]),
            'order_count' => $orderTotal['count'],
            'booking_line_count' => $bookingTotal['count'],
            'plan_line_count' => $planTotal['count'],
        ];
    }

    public function grossAmount(?Carbon $from = null, ?Carbon $to = null): float
    {
        return $this->summary($from, $to)['amount'];
    }

    /**
     * Unified ledger lines that reconcile with {@see summary()} totals (orders, then bookings, then plans).
     *
     * @return array{lines: list<array{kind: string, label: string, customer: string, amount: float, merchant_order_id: ?string, occurred_at: ?string}>, total: float, formatted_total: string}
     */
    public function transactionLedger(?Carbon $from = null, ?Carbon $to = null): array
    {
        $merchantOrderIds = [];
        $lines = [];

        $orderTotal = $this->sumFinalizedLiveCashfreeOrders($from, $to, $merchantOrderIds, $lines);
        $bookingTotal = $this->sumCapturedLiveBookings($from, $to, $merchantOrderIds, $lines);
        $planTotal = $this->sumCapturedLiveSessionPlans($from, $to, $merchantOrderIds, $lines);

        $total = round($orderTotal['amount'] + $bookingTotal['amount'] + $planTotal['amount'], 2);

        return [
            'lines' => $lines,
            'total' => $total,
            'formatted_total' => '₹'.number_format($total, 2),
        ];
    }

    /**
     * Bookings that match the live-captured rules (list view; plan-only revenue may not appear here).
     */
    public function scopeLiveCapturedBookings(Builder $query): Builder
    {
        $this->applyLiveFinancialScope($query);
        $this->applyCapturedPaymentScope($query);
        $this->excludePrepaidSessionDraws($query);

        if (Schema::hasColumn($query->getModel()->getTable(), 'gateway_merchant_order_id')) {
            $liveOrderIds = $this->finalizedLiveMerchantOrderIds();
            if ($liveOrderIds !== []) {
                $query->where(function (Builder $outer) use ($liveOrderIds) {
                    $outer->whereNull('gateway_merchant_order_id')
                        ->orWhereNotIn('gateway_merchant_order_id', $liveOrderIds);
                });
            }
        }

        return $query->where('amount', '>', 0);
    }

    /**
     * @param  list<string>  $merchantOrderIds  mutated: ids already counted
     * @return array{amount: float, count: int}
     */
    /**
     * @param  list<array{kind: string, label: string, customer: string, amount: float, merchant_order_id: ?string, occurred_at: ?string}>|null  $ledgerLines
     */
    private function sumFinalizedLiveCashfreeOrders(?Carbon $from, ?Carbon $to, array &$merchantOrderIds, ?array &$ledgerLines = null): array
    {
        if (! Schema::hasTable('cashfree_payment_orders')) {
            return ['amount' => 0.0, 'count' => 0];
        }

        $orders = CashfreePaymentOrder::query()
            ->where('status', 'finalized')
            ->whereIn('gateway_environment', ['production', 'live'])
            ->when($from && $to, function ($query) use ($from, $to) {
                $query->where(function ($dates) use ($from, $to) {
                    $dates->whereBetween('finalized_at', [$from, $to])
                        ->orWhere(function ($fallback) use ($from, $to) {
                            $fallback->whereNull('finalized_at')
                                ->whereBetween('created_at', [$from, $to]);
                        });
                });
            })
            ->get([
                'merchant_order_id',
                'expected_amount_paise',
                'intent_snapshot',
                'gateway_payment_id',
                'captured_at',
                'finalized_at',
                'user_id',
            ]);

        $amount = 0.0;
        $count = 0;
        foreach ($orders as $order) {
            if ($this->intentIsFixture($order->intent_snapshot)) {
                continue;
            }
            $id = (string) $order->merchant_order_id;
            if ($id === '' || in_array($id, $merchantOrderIds, true)) {
                continue;
            }
            $paise = $this->verifiedCapturedPaise($order);
            if ($paise === null || $paise <= 0) {
                continue;
            }
            $merchantOrderIds[] = $id;
            $lineAmount = round($paise / 100, 2);
            $amount += $lineAmount;
            $count++;
            if ($ledgerLines !== null) {
                $ledgerLines[] = [
                    'kind' => 'cashfree_order',
                    'label' => 'Live Cashfree capture',
                    'customer' => $this->userLabel((int) ($order->user_id ?? 0)),
                    'amount' => $lineAmount,
                    'merchant_order_id' => $id,
                    'occurred_at' => ($order->captured_at ?? $order->finalized_at)?->toDateTimeString(),
                ];
            }
        }

        return ['amount' => round($amount, 2), 'count' => $count];
    }

    /**
     * @param  list<string>  $merchantOrderIds
     * @return array{amount: float, count: int}
     */
    /**
     * @param  list<array{kind: string, label: string, customer: string, amount: float, merchant_order_id: ?string, occurred_at: ?string}>|null  $ledgerLines
     */
    private function sumCapturedLiveBookings(?Carbon $from, ?Carbon $to, array &$merchantOrderIds, ?array &$ledgerLines = null): array
    {
        $query = Booking::query();
        $this->scopeLiveCapturedBookings($query);

        if ($from && $to) {
            $query->where(function (Builder $dates) use ($from, $to) {
                $dates->whereBetween('paid_date', [$from->toDateString(), $to->toDateString()])
                    ->orWhere(function (Builder $fallback) use ($from, $to) {
                        $fallback->whereNull('paid_date')
                            ->whereBetween('created_at', [$from, $to]);
                    });
            });
        }

        $rows = $query->get(['id', 'amount', 'gateway_merchant_order_id', 'customer_name', 'service_name', 'paid_date', 'created_at']);

        $amount = 0.0;
        $count = 0;
        foreach ($rows as $row) {
            $gid = (string) ($row->gateway_merchant_order_id ?? '');
            if ($gid !== '' && in_array($gid, $merchantOrderIds, true)) {
                continue;
            }
            if ($gid !== '') {
                $merchantOrderIds[] = $gid;
            }
            $lineAmount = round((float) $row->amount, 2);
            $amount += $lineAmount;
            $count++;
            if ($ledgerLines !== null) {
                $ledgerLines[] = [
                    'kind' => 'booking',
                    'label' => $row->service_name ?: 'Consultation booking',
                    'customer' => (string) ($row->customer_name ?? '—'),
                    'amount' => $lineAmount,
                    'merchant_order_id' => $gid !== '' ? $gid : null,
                    'occurred_at' => $row->paid_date
                        ? Carbon::parse($row->paid_date)->toDateString()
                        : $row->created_at?->toDateTimeString(),
                ];
            }
        }

        return ['amount' => round($amount, 2), 'count' => $count];
    }

    /**
     * @param  list<string>  $merchantOrderIds
     * @return array{amount: float, count: int}
     */
    /**
     * @param  list<array{kind: string, label: string, customer: string, amount: float, merchant_order_id: ?string, occurred_at: ?string}>|null  $ledgerLines
     */
    private function sumCapturedLiveSessionPlans(?Carbon $from, ?Carbon $to, array &$merchantOrderIds, ?array &$ledgerLines = null): array
    {
        if (! Schema::hasTable('session_plan_purchases')) {
            return ['amount' => 0.0, 'count' => 0];
        }

        $query = SessionPlanPurchase::query()
            ->with('customer:id,name,email')
            ->where('paid_amount', '>', 0)
            ->where('is_mock_payment', false)
            ->where('is_sandbox_payment', false);

        if (Schema::hasColumn('session_plan_purchases', 'payment_environment')) {
            $query->where('payment_environment', PaymentEnvironment::LIVE);
        }

        if ($from && $to) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        $rows = $query->get(['id', 'paid_amount', 'gateway_merchant_order_id', 'plan_name', 'user_id', 'created_at']);

        $amount = 0.0;
        $count = 0;
        foreach ($rows as $row) {
            $gid = (string) ($row->gateway_merchant_order_id ?? '');
            if ($gid !== '' && in_array($gid, $merchantOrderIds, true)) {
                continue;
            }
            if ($gid !== '') {
                $merchantOrderIds[] = $gid;
            }
            $lineAmount = round((float) $row->paid_amount, 2);
            $amount += $lineAmount;
            $count++;
            if ($ledgerLines !== null) {
                $customer = $row->customer?->name ?: $this->userLabel((int) $row->user_id);
                $ledgerLines[] = [
                    'kind' => 'session_plan',
                    'label' => $row->plan_name ?: 'Session plan purchase',
                    'customer' => $customer,
                    'amount' => $lineAmount,
                    'merchant_order_id' => $gid !== '' ? $gid : null,
                    'occurred_at' => $row->created_at?->toDateTimeString(),
                ];
            }
        }

        return ['amount' => round($amount, 2), 'count' => $count];
    }

    /**
     * @return list<string>
     */
    private function finalizedLiveMerchantOrderIds(): array
    {
        if (! Schema::hasTable('cashfree_payment_orders')) {
            return [];
        }

        return CashfreePaymentOrder::query()
            ->where('status', 'finalized')
            ->whereIn('gateway_environment', ['production', 'live'])
            ->pluck('merchant_order_id')
            ->filter()
            ->values()
            ->all();
    }

    private function applyLiveFinancialScope(Builder $query): void
    {
        if (Schema::hasColumn($query->getModel()->getTable(), 'payment_environment')) {
            PaymentEnvironment::scopeLiveFinancial($query);

            return;
        }

        $query->where($query->qualifyColumn('is_mock_payment'), false)
            ->where($query->qualifyColumn('is_sandbox_payment'), false);
    }

    private function applyCapturedPaymentScope(Builder $query): void
    {
        $query->where(function (Builder $payment) use ($query) {
            $payment->where('payment_status', 'paid')
                ->orWhere(function (Builder $legacy) use ($query) {
                    $legacy->where('paid_status', 'paid')
                        ->where(function (Builder $status) use ($query) {
                            $status->whereNull($query->qualifyColumn('payment_status'))
                                ->orWhere($query->qualifyColumn('payment_status'), '!=', 'failed');
                        });
                });
        });
    }

    private function excludePrepaidSessionDraws(Builder $query): void
    {
        if (! Schema::hasColumn($query->getModel()->getTable(), 'is_prepaid_session')) {
            return;
        }

        $query->where(function (Builder $inner) use ($query) {
            $inner->where($query->qualifyColumn('is_prepaid_session'), false)
                ->orWhereNull($query->qualifyColumn('is_prepaid_session'));
        });
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    private function intentIsFixture(?array $snapshot): bool
    {
        return is_array($snapshot) && ! empty($snapshot['fixture']);
    }

    /**
     * Use gateway-captured paise when a success event exists; otherwise require capture metadata on the order.
     */
    private function verifiedCapturedPaise(CashfreePaymentOrder $order): ?int
    {
        if ($order->gateway_payment_id === null || $order->gateway_payment_id === ''
            || $order->captured_at === null) {
            return null;
        }

        $merchantOrderId = (string) $order->merchant_order_id;
        if ($merchantOrderId !== '' && Schema::hasTable('consultation_gateway_events')) {
            $event = ConsultationGatewayEvent::query()
                ->where('gateway_merchant_order_id', $merchantOrderId)
                ->whereIn('gateway_status', ['captured', 'success', 'paid'])
                ->whereNotNull('amount_paise')
                ->latest('id')
                ->first();
            if ($event !== null) {
                return (int) $event->amount_paise;
            }
        }

        $expected = (int) $order->expected_amount_paise;

        return $expected > 0 ? $expected : null;
    }

    private function userLabel(int $userId): string
    {
        if ($userId <= 0) {
            return '—';
        }

        $name = \App\Models\User::query()->whereKey($userId)->value('name');

        return $name ? (string) $name : 'User #'.$userId;
    }
}