<?php

namespace App\Services;

use App\Models\YuktiOneSetting;

class CategoryEnquiryWhatsApp
{
    public const SETTING_NUMBER = 'category_enquiry_whatsapp_number';

    public const SETTING_MESSAGE = 'category_enquiry_whatsapp_message';

    public function waMeNumber(): string
    {
        $raw = YuktiOneSetting::getValue(
            self::SETTING_NUMBER,
            (string) config('yuktione.category_enquiry_whatsapp.number', '919064188500')
        );

        return self::normalizeWaMeNumber($raw);
    }

    public function messageTemplate(): string
    {
        return (string) YuktiOneSetting::getValue(
            self::SETTING_MESSAGE,
            (string) config('yuktione.category_enquiry_whatsapp.message')
        );
    }

    public function urlForCategory(string $categoryLabel): string
    {
        $message = sprintf($this->messageTemplate(), $categoryLabel);

        return 'https://wa.me/'.$this->waMeNumber().'?text='.rawurlencode($message);
    }

    public function displayNumber(): string
    {
        return self::formatForDisplay($this->waMeNumber());
    }

    public static function normalizeWaMeNumber(string $input): string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        return $digits;
    }

    public static function formatForDisplay(string $waMeDigits): string
    {
        $digits = self::normalizeWaMeNumber($waMeDigits);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $local = substr($digits, 2);

            return '+91 '.substr($local, 0, 5).' '.substr($local, 5);
        }

        if ($digits !== '') {
            return '+'.$digits;
        }

        return '';
    }
}