<?php

namespace App\Support\Chat;

/**
 * Same personal-information rules used by website booking chat and admin chat.
 */
class ChatPersonalInfoGuard
{
    /**
     * @return array{detected: bool, type?: string, message?: string}
     */
    public static function detect(?string $text): array
    {
        $text = (string) $text;
        if ($text === '') {
            return ['detected' => false];
        }

        $phonePatterns = [
            '/(\+91|0091|91)[\s\-]?[6-9]\d{9}/',
            '/(?<!\d)[6-9]\d{9}(?!\d)/',
            '/(\+\d{1,3})?[\s\-\.]?\(?\d{1,4}\)?[\s\-\.]?\d{1,4}[\s\-\.]?\d{1,4}[\s\-\.]?\d{1,9}/',
            '/\(?\d{3,4}\)?[\s\-\.]?\d{3,4}[\s\-\.]?\d{3,6}/',
            '/whatsapp\s*(me|at|on)?\s*[\+\d\s\-\(\)\.]{8,}/i',
            '/call\s*(me\s*)?(?:at|on)?\s*[\+\d\s\-\(\)\.]{8,}/i',
            '/(phone|mobile|contact|number)\s*[:=]?\s*[\+\d\s\-\(\)\.]{8,}/i',
        ];

        foreach ($phonePatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return [
                    'detected' => true,
                    'type' => 'phone number',
                    'message' => 'Phone numbers are not allowed in messages. Please use the platform\'s communication features only.',
                ];
            }
        }

        if (preg_match('/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/', $text)) {
            return [
                'detected' => true,
                'type' => 'email address',
                'message' => 'Email addresses are not allowed in messages. Please use the platform\'s communication features only.',
            ];
        }

        $socialMediaPatterns = [
            '/(?:instagram|insta)\s*[:@]?\s*[A-Za-z0-9._]+/i',
            '/(?:facebook|fb)\s*[:@]?\s*[A-Za-z0-9._]+/i',
            '/(?:twitter|x\.com)\s*[:@]?\s*[A-Za-z0-9._]+/i',
            '/(?:telegram|tg)\s*[:@]?\s*[A-Za-z0-9._]+/i',
        ];

        foreach ($socialMediaPatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return [
                    'detected' => true,
                    'type' => 'social media handle',
                    'message' => 'Social media handles are not allowed in messages. Please use the platform\'s communication features only.',
                ];
            }
        }

        return ['detected' => false];
    }
}
