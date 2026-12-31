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

class MeetingLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public BookingTimedate $timedate,
        public string $meetingLink,
        public string $recipientType = 'customer',
    ) {
    }

    public function envelope(): Envelope
    {
        $subject = match ($this->recipientType) {
            'professional' => EmailBranding::subject('Meeting link ready'),
            'admin' => EmailBranding::subject('Meeting link issued'),
            default => EmailBranding::subject('Your meeting link'),
        };

        $from = EmailBranding::fromAddress();

        return new Envelope(
            subject: $subject,
            from: $from ? new Address($from, EmailBranding::fromName()) : null,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.meeting-link');
    }
}
