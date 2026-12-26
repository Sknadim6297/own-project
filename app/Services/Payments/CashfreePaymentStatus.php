<?php

namespace App\Services\Payments;

use App\Models\CashfreePaymentOrder;
use Illuminate\Support\Facades\Schema;

class CashfreePaymentStatus
{
    public const SUCCESSFUL = 'Payment Successful';

    public const PENDING = 'Payment Pending';

    public const FAILED = 'Payment Failed';

    public const REVIEW = 'Payment Received, Booking Under Review';

    /**
     * @return array{code: string, label: string, can_pay: bool, message: string}
     */
    public static function present(?string $orderStatus, ?string $bookingPaymentStatus = null, ?string $intentStatus = null): array
    {
        $orderStatus = strtolower((string) $orderStatus);
        $bookingPaymentStatus = strtolower((string) $bookingPaymentStatus);
        $intentStatus = strtolower((string) $intentStatus);

        if (in_array($bookingPaymentStatus, ['paid', 'success'], true) || $orderStatus === 'finalized' || $intentStatus === 'confirmed') {
            return [
                'code' => 'successful',
                'label' => self::SUCCESSFUL,
                'can_pay' => false,
                'message' => 'Payment successful. This purchase is already confirmed.',
            ];
        }

        if (in_array($orderStatus, ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'], true)
            || $intentStatus === 'captured_unconfirmed') {
            return [
                'code' => 'review',
                'label' => self::REVIEW,
                'can_pay' => false,
                'message' => 'Payment was received. Your booking is under review. Please do not pay again.',
            ];
        }

        if (in_array($intentStatus, ['failed'], true) || in_array($bookingPaymentStatus, ['failed'], true)) {
            return [
                'code' => 'failed',
                'label' => self::FAILED,
                'can_pay' => true,
                'message' => 'Payment failed. You can try again if the checkout is still unpaid.',
            ];
        }

        return [
            'code' => 'pending',
            'label' => self::PENDING,
            'can_pay' => false,
            'message' => 'Payment is still pending. Please wait for confirmation before paying again.',
        ];
    }

    public static function forMerchantOrder(string $merchantOrderId, ?string $bookingPaymentStatus = null, ?string $intentStatus = null): array
    {
        $order = null;
        if ($merchantOrderId !== '' && Schema::hasTable('cashfree_payment_orders')) {
            $order = CashfreePaymentOrder::query()->where('merchant_order_id', $merchantOrderId)->first();
        }

        return self::present($order?->status, $bookingPaymentStatus, $intentStatus);
    }

    public static function capturedUnresolvedFor(string $column, int $id): ?CashfreePaymentOrder
    {
        if ($id < 1 || ! Schema::hasTable('cashfree_payment_orders')) {
            return null;
        }

        return CashfreePaymentOrder::query()
            ->whereIn('status', ['captured', 'recovery_required', 'refund_review', 'awaiting_customer'])
            ->where('intent_snapshot->'.$column, $id)
            ->latest('id')
            ->first();
    }
}
