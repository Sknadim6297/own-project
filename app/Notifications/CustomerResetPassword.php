<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use App\Support\EmailBranding;

class CustomerResetPassword extends ResetPassword
{
    /**
     * Build the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $url = url(route('password.reset.form', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $brand = EmailBranding::name();
        $layout = EmailBranding::layoutVariables();
        $message = (new MailMessage)
            ->subject(EmailBranding::subject('Password reset'))
            ->view('emails.password-reset', [
                'brand' => $brand,
                'logoUrl' => $layout['logoUrl'],
                'messageIntroLines' => [
                    'Hello,',
                    'We received a request to reset your account password.',
                    'Click the button below to create a new password.',
                ],
                'intro' => 'We received a request to reset your account password. Click the button below to create a new password.',
                'actionText' => 'Reset Password',
                'actionUrl' => $url,
                'expireText' => 'For security reasons, this password reset link will expire in '.config('auth.passwords.users.expire').' minutes.',
                'messageOutroLines' => [
                    'If you did not request a password reset, you can safely ignore this email.',
                    'Regards,',
                    $brand.' Support',
                ],
                'outro' => 'If you did not request a password reset, you can safely ignore this email.',
            ]);

        return EmailBranding::applyFrom($message);
    }
}
