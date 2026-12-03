<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MeetingLinkReadyNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Booking $booking,
        public BookingTimedate $timedate,
        public string $meetingLink,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $date = substr((string) $this->timedate->date, 0, 10);

        return [
            'type' => 'meeting_link_ready',
            'title' => 'Meeting link ready',
            'message' => sprintf(
                'Your YuktiOne meeting link is ready for %s at %s.',
                $date,
                $this->timedate->time_slot
            ),
            'booking_id' => $this->booking->id,
            'timedate_id' => $this->timedate->id,
            'meeting_link' => $this->meetingLink,
            'service_name' => $this->booking->service_name,
            'url' => '/user/upcoming-appointment',
        ];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable);
    }
}
