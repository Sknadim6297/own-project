<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Support\EmailBranding;

class OtpVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public $otp;
    public $customerName;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($otp, $customerName = null)
    {
        $this->otp = $otp;
        $this->customerName = $customerName;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return EmailBranding::applyFrom(
            $this->subject(EmailBranding::subject('Verification code'))
                ->view('emails.otp-verification')
        );
    }
}
