<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use App\Support\EmailBranding;

class ProfessionalResetPassword extends ResetPassword
{
    /**
     * Build the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $url = url(route('professional.password.reset.form', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $brand = EmailBranding::name();
        $layout = EmailBranding::layoutVariables();
        $message = (new MailMessage)
            ->subject(EmailBranding::subject('Professional password reset'))
            ->view('emails.password-reset', [
                'brand' => $brand,
                'logoUrl' => $layout['logoUrl'],
                'intro' => 'You are receiving this email because we received a password reset request for your '.$brand.' professional account.',
                'actionText' => 'Reset Password',
                'actionUrl' => $url,
                'expireText' => 'This password reset link will expire in '.config('auth.passwords.professionals.expire').' minutes.',
                'outro' => 'If you use the '.$brand.' app, open Professional reset password and enter this reset code: '.$this->token.'. If you did not request a password reset, no further action is required.',
            ]);

        return EmailBranding::applyFrom($message);
    }
}