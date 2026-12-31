<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AppointmentCancelled extends Notification
{
    use Queueable;

    public function __construct(
        protected Booking $booking,
        protected User $customer,
        protected ?string $reason,
        protected ?string $entitlementOutcome = null,
        protected string $cancelledBy = 'customer',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $slot = $this->booking->timedates?->sortBy('date')->first();
        $date = $slot?->date ?? $this->booking->booking_date;
        $time = $slot?->time_slot ?? $this->booking->time_slot;

        $outcomeNote = match ($this->entitlementOutcome) {
            'restored' => ' Prepaid session returned to the customer plan.',
            'forfeited' => ' Prepaid session used under the late-cancellation policy.',
            default => '',
        };

        return [
            'type' => 'appointment_cancelled',
            'title' => 'Appointment cancelled',
            'message' => sprintf(
                '%s cancelled the %s appointment on %s at %s.%s',
                $this->cancelledBy === 'customer' ? $this->customer->name : ucfirst($this->cancelledBy),
                $this->booking->service_name ?: 'consultation',
                $date ? \Carbon\Carbon::parse($date)->format('M d, Y') : '—',
                $time ?: '—',
                $outcomeNote
            ),
            'booking_id' => $this->booking->id,
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'service_name' => $this->booking->service_name,
            'session_date' => $date,
            'session_time' => $time,
            'reason' => $this->reason,
            'entitlement_outcome' => $this->entitlementOutcome,
            'cancelled_by' => $this->cancelledBy,
            'professional_id' => $this->booking->professional_id,
            'url' => $notifiable instanceof \App\Models\Professional ? '/professional/booking' : '/user/upcoming-appointment',
            'created_at' => now(),
        ];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable);
    }
}