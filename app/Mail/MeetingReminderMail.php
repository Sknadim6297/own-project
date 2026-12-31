<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use App\Support\EmailBranding;
use Illuminate\Mail\Mailables\Address;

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
        $when = $this->offsetMinutes >= 1440 ? 'tomorrow' : 'soon';
        $from = EmailBranding::fromAddress();

        return new Envelope(
            subject: EmailBranding::subject('Meeting reminder ('.$when.')'),
            from: $from ? new Address($from, EmailBranding::fromName()) : null,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.meeting-reminder');
    }
}
