<?php

namespace App\Services\Payments;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\CashfreePaymentOrder;
use App\Models\EventBooking;
use App\Models\ProfessionalPlanPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PaymentEnvironmentBackfill
{
    public function __construct(
        private readonly VerifiedPaymentEnvironmentClassifier $classifier,
    ) {
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function run(): array
    {
        $counts = [
            'bookings' => $this->emptyCounts(),
            'additional_services' => $this->emptyCounts(),
            'event_bookings' => $this->emptyCounts(),
            'professional_plan_purchases' => $this->emptyCounts(),
            'cashfree_payment_orders' => $this->emptyCounts(),
        ];

        if (Schema::hasTable('professional_plan_purchases') && Schema::hasColumn('professional_plan_purchases', 'is_sandbox_payment')) {
            DB::table('professional_plan_purchases')->where('is_sandbox_payment', true)->update(['is_sandbox_payment' => false]);
        }

        if (Schema::hasTable('cashfree_payment_orders')) {
            CashfreePaymentOrder::query()->orderBy('id')->chunkById(200, function ($orders) use (&$counts) {
                foreach ($orders as $order) {
                    $env = $this->classifier->fromIntentSnapshot(is_array($order->intent_snapshot) ? $order->intent_snapshot : null);
                    if ($env === null) {
                        $counts['cashfree_payment_orders']['unresolved']++;

                        continue;
                    }
                    if (! Schema::hasColumn('cashfree_payment_orders', 'gateway_environment')) {
                        continue;
                    }
                    $order->gateway_environment = $env === PaymentEnvironment::LIVE ? 'production' : $env;
                    $order->save();
                    $counts['cashfree_payment_orders'][$env]++;
                }
            });
        }

        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'payment_environment')) {
            Booking::query()->orderBy('id')->chunkById(300, function ($rows) use (&$counts) {
                foreach ($rows as $booking) {
                    $env = $this->classifier->forBooking($booking, false);
                    $this->persistBooking($booking, $env);
                    $counts['bookings'][$env]++;
                }
            });
        }

        if (Schema::hasTable('additional_services') && Schema::hasColumn('additional_services', 'payment_environment')) {
            AdditionalService::query()->orderBy('id')->chunkById(300, function ($rows) use (&$counts) {
                foreach ($rows as $service) {
                    $env = $this->classifier->forAdditionalService($service, false);
                    $service->payment_environment = $env;
                    $service->save();
                    $counts['additional_services'][$env]++;
                }
            });
        }

        if (Schema::hasTable('event_bookings') && Schema::hasColumn('event_bookings', 'payment_environment')) {
            EventBooking::query()->orderBy('id')->chunkById(300, function ($rows) use (&$counts) {
                foreach ($rows as $eventBooking) {
                    $env = $this->classifier->forEventBooking($eventBooking, false);
                    $eventBooking->payment_environment = $env;
                    $eventBooking->save();
                    $counts['event_bookings'][$env]++;
                }
            });
        }

        if (Schema::hasTable('professional_plan_purchases') && Schema::hasColumn('professional_plan_purchases', 'payment_environment')) {
            ProfessionalPlanPurchase::query()->orderBy('id')->chunkById(200, function ($rows) use (&$counts) {
                foreach ($rows as $purchase) {
                    $env = $this->classifier->forPlanPurchase($purchase, false);
                    $purchase->payment_environment = $env;
                    if (Schema::hasColumn('professional_plan_purchases', 'is_sandbox_payment')) {
                        $purchase->is_sandbox_payment = PaymentEnvironment::syncSandboxFlag($env);
                    }
                    $purchase->save();
                    $counts['professional_plan_purchases'][$env]++;
                }
            });
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
  private function emptyCounts(): array
    {
        return [
            PaymentEnvironment::LIVE => 0,
            PaymentEnvironment::SANDBOX => 0,
            PaymentEnvironment::MOCK => 0,
            PaymentEnvironment::UNKNOWN => 0,
            'unresolved' => 0,
        ];
    }

    private function persistBooking(Booking $booking, string $env): void
    {
        $booking->payment_environment = $env;
        if (Schema::hasColumn('bookings', 'is_sandbox_payment')) {
            $booking->is_sandbox_payment = PaymentEnvironment::syncSandboxFlag($env);
        }
        if (Schema::hasColumn('bookings', 'is_mock_payment')) {
            if ($env === PaymentEnvironment::MOCK) {
                $booking->is_mock_payment = true;
            } elseif ($env === PaymentEnvironment::LIVE) {
                $booking->is_mock_payment = false;
            }
        }
        $booking->save();
    }
}