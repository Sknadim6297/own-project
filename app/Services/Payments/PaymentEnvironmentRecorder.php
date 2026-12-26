<?php

namespace App\Services\Payments;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\EventBooking;
use App\Models\ProfessionalPlanPurchase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class PaymentEnvironmentRecorder
{
    public function recordBooking(Booking $booking, string $environment): void
    {
        if (! Schema::hasColumn('bookings', 'payment_environment')) {
            return;
        }

        $booking->payment_environment = $environment;
        if (Schema::hasColumn('bookings', 'is_sandbox_payment')) {
            $booking->is_sandbox_payment = PaymentEnvironment::syncSandboxFlag($environment);
        }
        if (Schema::hasColumn('bookings', 'is_mock_payment')) {
            if ($environment === PaymentEnvironment::MOCK) {
                $booking->is_mock_payment = true;
            } elseif ($environment === PaymentEnvironment::LIVE) {
                $booking->is_mock_payment = false;
            }
        }
        $booking->save();
    }

    public function recordAdditionalService(AdditionalService $service, string $environment): void
    {
        $this->persist($service, 'additional_services', $environment);
    }

    public function recordEventBooking(EventBooking $booking, string $environment): void
    {
        $this->persist($booking, 'event_bookings', $environment);
    }

    public function recordPlanPurchase(ProfessionalPlanPurchase $purchase, string $environment): void
    {
        if (! Schema::hasColumn('professional_plan_purchases', 'payment_environment')) {
            return;
        }

        $purchase->payment_environment = $environment;
        if (Schema::hasColumn('professional_plan_purchases', 'is_sandbox_payment')) {
            $purchase->is_sandbox_payment = PaymentEnvironment::syncSandboxFlag($environment);
        }
        $purchase->save();
    }

    public function environmentForCurrentCashfreeCheckout(): ?string
    {
        return PaymentEnvironment::fromGatewayEvidence((string) config('services.cashfree.env', 'sandbox'));
    }

    private function persist(Model $model, string $table, string $environment): void
    {
        if (! Schema::hasColumn($table, 'payment_environment')) {
            return;
        }

        $model->payment_environment = $environment;
        $model->save();
    }
}