<?php


namespace App\Mail;

use App\Models\Professional;
use App\Support\EmailBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ProfessionalApproved extends Mailable
{
    use Queueable, SerializesModels;

    public $professional;

    /**
     * Create a new message instance.
     *
     * @param \App\Models\Professional $professional
     * @return void
     */
    public function __construct(Professional $professional)
    {
        $this->professional = $professional;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $profile = $this->professional->profile;
        $profileTitle = trim((string) $profile?->specialization)
            ?: trim((string) $profile?->consultationService?->name)
            ?: 'expert';
        $category = trim((string) $profile?->expertCategory?->name);
        $name = trim((string) $this->professional->name);
        $firstName = preg_split('/\s+/u', $name, 2)[0] ?: 'there';

        $subjectTitle = "Your {$profileTitle} profile is approved — complete your profile to go live";

        return EmailBranding::applyFrom(
            $this->view('emails.approved')
                ->with(compact('firstName', 'profileTitle', 'category'))
                ->subject(EmailBranding::subject($subjectTitle))
        );
    }
}
