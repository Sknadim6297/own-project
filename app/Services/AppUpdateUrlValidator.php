<?php

namespace App\Services;

/**
 * Trusted HTTPS destinations for store / APK update links (no silent APK install).
 */
class AppUpdateUrlValidator
{
    /**
     * @return array{ok: bool, url: ?string, message: ?string}
     */
    public static function validate(?string $raw, bool $strictProduction = true): array
    {
        $raw = is_string($raw) ? trim($raw) : '';
        if ($raw === '') {
            return ['ok' => true, 'url' => null, 'message' => null];
        }

        if (strlen($raw) > 500) {
            return ['ok' => false, 'url' => null, 'message' => 'Update URL is too long.'];
        }

        if (! filter_var($raw, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'url' => null, 'message' => 'Update URL is not a valid URL.'];
        }

        $parts = parse_url($raw);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['ok' => false, 'url' => null, 'message' => 'Update URL is incomplete.'];
        }

        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'https') {
            return ['ok' => false, 'url' => null, 'message' => 'Update URL must use HTTPS.'];
        }

        if (! empty($parts['user']) || ! empty($parts['pass'])) {
            return ['ok' => false, 'url' => null, 'message' => 'Update URL must not include credentials.'];
        }

        $host = strtolower((string) $parts['host']);
        if ($strictProduction && self::isUnsafeHost($host)) {
            return ['ok' => false, 'url' => null, 'message' => 'Update URL host is not allowed.'];
        }

        if (! self::isTrustedHost($host)) {
            return [
                'ok' => false,
                'url' => null,
                'message' => 'Update URL must be Play Store, App Store, or an official YuktiOne HTTPS destination.',
            ];
        }

        return ['ok' => true, 'url' => $raw, 'message' => null];
    }

    public static function isTrustedDestination(?string $url): bool
    {
        $result = self::validate($url, strictProduction: true);

        return $result['ok'] && is_string($result['url']) && $result['url'] !== '';
    }

    private static function isUnsafeHost(string $host): bool
    {
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '0.0.0.0' || str_ends_with($host, '.local')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }

    private static function isTrustedHost(string $host): bool
    {
        $allowedExact = [
            'play.google.com',
            'apps.apple.com',
            'itunes.apple.com',
            'yuktione.in',
            'www.yuktione.in',
        ];

        if (in_array($host, $allowedExact, true)) {
            return true;
        }

        // Official CDN / download subdomains under yuktione.in (HTTPS APK hosting).
        return str_ends_with($host, '.yuktione.in');
    }
}
