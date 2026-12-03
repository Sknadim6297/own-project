<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MeetingReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Booking $booking,
        public BookingTimedate $timedate,
        public int $offsetMinutes = 60,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $lead = $this->offsetMinutes >= 1440 ? 'in about 24 hours' : 'in about 1 hour';
        $date = substr((string) $this->timedate->date, 0, 10);

        return [
            'type' => 'meeting_reminder',
            'title' => 'Upcoming meeting',
            'message' => sprintf(
                'Your YuktiOne session (%s at %s) starts %s.',
                $date,
                $this->timedate->time_slot,
                $lead
            ),
            'booking_id' => $this->booking->id,
            'timedate_id' => $this->timedate->id,
            'meeting_link' => $this->timedate->meeting_link,
            'offset_minutes' => $this->offsetMinutes,
            'service_name' => $this->booking->service_name,
            'url' => '/user/upcoming-appointment',
        ];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable);
    }
}
