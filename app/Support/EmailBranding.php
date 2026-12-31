<?php

namespace App\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Centralized customer-facing email branding (YuktiOne).
 */
final class EmailBranding
{
    public static function name(): string
    {
        return (string) config('yuktione.name', 'YuktiOne');
    }

    public static function publicUrl(): string
    {
        return rtrim((string) config('yuktione.mail.public_url', 'https://yuktione.in'), '/');
    }

    public static function supportEmail(): string
    {
        return (string) config('yuktione.email', 'info@yuktione.in');
    }

    public static function logoAssetPath(): string
    {
        return (string) config('yuktione.mail.logo', 'frontend/assets/Yuktione_logo.png');
    }

    public static function logoUrl(): string
    {
        return asset(self::logoAssetPath());
    }

    public static function fromName(): string
    {
        return (string) config('mail.from.name', self::name());
    }

    public static function fromAddress(): ?string
    {
        $address = config('mail.from.address');

        return is_string($address) && $address !== '' ? $address : null;
    }

    /**
     * Standard subject line suffix, e.g. "Booking confirmed — YuktiOne".
     */
    public static function subject(string $title): string
    {
        $title = trim($title);

        return $title === '' ? self::name() : $title.' — '.self::name();
    }

    /**
     * @return array{brand: string, brandUrl: string, supportEmail: string, logoUrl: string}
     */
    public static function layoutVariables(): array
    {
        return [
            'brand' => self::name(),
            'brandUrl' => self::publicUrl(),
            'supportEmail' => self::supportEmail(),
            'logoUrl' => self::logoUrl(),
        ];
    }

    public static function applyFrom(Mailable|MailMessage $message): Mailable|MailMessage
    {
        $address = self::fromAddress();
        if ($address !== null) {
            $message->from($address, self::fromName());
        }

        return $message;
    }

    public static function paymentFailureSubject(string $recipientType): string
    {
        return match ($recipientType) {
            'customer' => self::subject('Payment failed for your booking'),
            'professional' => self::subject('Customer payment failed — action needed'),
            default => self::subject('Payment failure alert'),
        };
    }

    public static function bookingSummarySubject(string $emailType): string
    {
        return match ($emailType) {
            'professional' => self::subject('New booking received'),
            'admin' => self::subject('New booking alert'),
            default => self::subject('Booking confirmation'),
        };
    }

    public static function eventBookingSummarySubject(string $emailType): string
    {
        return match ($emailType) {
            'admin' => self::subject('New event booking alert'),
            default => self::subject('Event booking confirmation'),
        };
    }
}