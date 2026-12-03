<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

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
        $brand = config('yuktione.name', 'YuktiOne');
        $subject = match ($this->recipientType) {
            'professional' => 'Meeting link ready — '.$brand,
            'admin' => 'Meeting link issued — '.$brand.' Admin',
            default => 'Your meeting link — '.$brand,
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.meeting-link');
    }
}
