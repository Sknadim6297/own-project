<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Support\EmailBranding;

class PaymentFailureMail extends Mailable
{
    use Queueable, SerializesModels;

    public $paymentData;
    public $userDetails;
    public $recipientType;

    /**
     * Create a new message instance.
     */
    public function __construct($paymentData, $userDetails, $recipientType = 'admin')
    {
        $this->paymentData = $paymentData;
        $this->userDetails = $userDetails;
        $this->recipientType = $recipientType;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $bookingType = $this->paymentData['booking_type'] ?? '';
        $isAppointment = $bookingType === 'appointment' || isset($this->paymentData['service_name']);

        return EmailBranding::applyFrom(
            $this->subject(EmailBranding::paymentFailureSubject($this->recipientType))
                ->view('emails.payment-failure')
                ->with([
                    'paymentData' => $this->paymentData,
                    'userDetails' => $this->userDetails,
                    'recipientType' => $this->recipientType,
                    'isAppointment' => $isAppointment,
                    'isEvent' => ! $isAppointment,
                ])
        );
    }
}
