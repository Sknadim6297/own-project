<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\AppointmentCancelled;
use Illuminate\Support\Facades\Log;

class BookingCancellationNotifier
{
    public function notifyAfterCustomerCancel(Booking $booking, ?string $reason, ?array $entitlement): void
    {
        $booking->loadMissing(['professional', 'timedates']);
        $customer = User::query()->find($booking->user_id);
        if (! $customer) {
            return;
        }

        $outcome = is_array($entitlement) ? ($entitlement['outcome'] ?? null) : null;

        try {
            if ($booking->professional) {
                $booking->professional->notify(new AppointmentCancelled(
                    $booking,
                    $customer,
                    $reason,
                    $outcome,
                    'customer'
                ));
            }
            $customer->notify(new AppointmentCancelled(
                $booking,
                $customer,
                $reason,
                $outcome,
                'customer'
            ));
        } catch (\Throwable $e) {
            Log::warning('Booking cancellation notification failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function notifyAfterStaffCancel(Booking $booking, string $actorType, ?string $reason, ?string $outcome): void
    {
        $booking->loadMissing(['professional', 'timedates']);
        $customer = User::query()->find($booking->user_id);
        if (! $customer) {
            return;
        }

        try {
            if ($booking->professional) {
                $booking->professional->notify(new AppointmentCancelled(
                    $booking,
                    $customer,
                    $reason,
                    $outcome,
                    $actorType
                ));
            }
            $customer->notify(new AppointmentCancelled(
                $booking,
                $customer,
                $reason,
                $outcome,
                $actorType
            ));
        } catch (\Throwable $e) {
            Log::warning('Staff booking cancellation notification failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}