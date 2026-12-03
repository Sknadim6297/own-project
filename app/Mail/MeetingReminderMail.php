<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MeetingReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public BookingTimedate $timedate,
        public string $recipientType = 'customer',
        public int $offsetMinutes = 60,
    ) {
    }

    public function envelope(): Envelope
    {
        $brand = config('yuktione.name', 'YuktiOne');
        $when = $this->offsetMinutes >= 1440 ? 'tomorrow' : 'soon';

        return new Envelope(
            subject: 'Meeting reminder ('.$when.') — '.$brand,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.meeting-reminder');
    }
}
