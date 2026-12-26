<?php

namespace App\Services\Payments;

final class CashfreeMerchantOrders
{
    public static function additionalService(int $serviceId): string
    {
        return substr('yas_'.$serviceId.'_'.time(), 0, 45);
    }

    public static function eventBooking(int $userId): string
    {
        return substr('yev_'.$userId.'_'.bin2hex(random_bytes(4)), 0, 45);
    }

    public static function professionalPlan(int $purchaseId): string
    {
        return substr('ypp_'.$purchaseId.'_'.time(), 0, 45);
    }

    public static function adminBooking(int $customerId): string
    {
        return substr('yab_'.$customerId.'_'.bin2hex(random_bytes(4)), 0, 45);
    }

    public static function reRequestedService(int $serviceId): string
    {
        return substr('yrr_'.$serviceId.'_'.time(), 0, 45);
    }
}