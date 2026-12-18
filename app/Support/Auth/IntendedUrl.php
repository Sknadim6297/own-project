<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;

/**
 * Guard-aware post-login destinations.
 * Stores separate intended URLs for customer (`user`) and professional guards
 * so one login cannot consume the other guard's destination.
 */
class IntendedUrl
{
    public const USER_KEY = 'url.intended.user';

    public const PROFESSIONAL_KEY = 'url.intended.professional';

    public static function sessionKey(string $guard): string
    {
        return match ($guard) {
            'professional' => self::PROFESSIONAL_KEY,
            default => self::USER_KEY,
        };
    }

    public static function remember(Request $request, string $guard): void
    {
        if ($request->expectsJson()) {
            return;
        }

        $path = '/'.ltrim($request->getRequestUri(), '/');
        $pathOnly = parse_url($path, PHP_URL_PATH) ?: '/';

        if (self::isAuthEntryPath($pathOnly)) {
            return;
        }

        if (! self::isCompatiblePath($pathOnly, $guard)) {
            return;
        }

        self::put($request->fullUrl(), $guard);
    }

    /**
     * Capture a safe return destination from login/register query or body params.
     * Accepts return_to, intended, or redirect — all sanitized against open redirects.
     */
    public static function captureFromRequest(Request $request, string $guard = 'user'): void
    {
        foreach (['return_to', 'intended', 'redirect'] as $key) {
            $candidate = $request->query($key) ?? $request->input($key);
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            if (self::put($candidate, $guard)) {
                return;
            }
        }
    }

    /**
     * Store a validated internal destination for the guard. Returns false if rejected.
     */
    public static function put(?string $url, string $guard = 'user'): bool
    {
        $safe = self::sanitize($url, $guard);
        if ($safe === null) {
            return false;
        }

        session([
            self::sessionKey($guard) => $safe,
            'url.intended' => $safe,
        ]);

        return true;
    }

    /**
     * Consume a safe intended destination for the given guard, or null.
     */
    public static function pull(string $guard): ?string
    {
        $key = self::sessionKey($guard);
        $candidates = [
            session()->pull($key),
        ];

        $shared = session('url.intended');
        if (is_string($shared) && $shared !== '') {
            $sharedSafe = self::sanitize($shared, $guard);
            if ($sharedSafe !== null) {
                session()->forget('url.intended');
                $candidates[] = $shared;
            }
        }

        foreach ($candidates as $candidate) {
            $safe = self::sanitize(is_string($candidate) ? $candidate : null, $guard);
            if ($safe !== null) {
                // Clear the other representation once consumed.
                session()->forget([$key, 'url.intended']);

                return $safe;
            }
        }

        session()->forget($key);

        return null;
    }

    public static function defaultFor(string $guard): string
    {
        return match ($guard) {
            'professional' => route('professional.dashboard'),
            // Customer login lands on the public home page, not the panel dashboard.
            'user' => route('home'),
            default => route('home'),
        };
    }

    public static function resolve(string $guard, ?string $fallback = null): string
    {
        return self::pull($guard) ?? $fallback ?? self::defaultFor($guard);
    }

    /**
     * Allow only same-application destinations compatible with the guard.
     */
    public static function sanitize(?string $url, string $guard): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $pathWithQuery = self::toInternalPath($url);
        if ($pathWithQuery === null) {
            return null;
        }

        $pathOnly = parse_url($pathWithQuery, PHP_URL_PATH) ?: '/';

        if (self::isAuthEntryPath($pathOnly)) {
            return null;
        }

        if (! self::isCompatiblePath($pathOnly, $guard)) {
            return null;
        }

        return url($pathWithQuery);
    }

    public static function isCompatiblePath(string $pathOnly, string $guard): bool
    {
        $path = '/'.ltrim($pathOnly, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/') ?: '/';
        }

        if (str_starts_with($path, '/admin')) {
            return false;
        }

        if ($guard === 'professional') {
            if (str_starts_with($path, '/user')) {
                return false;
            }

            // Professional panel only (not public /professionals*).
            return (bool) preg_match('#^/professional(/|$)#', $path);
        }

        // Customer (`user`) guard: block professional panel routes.
        if (preg_match('#^/professional(/|$)#', $path)) {
            return false;
        }

        return true;
    }

    public static function isAuthEntryPath(string $pathOnly): bool
    {
        $path = '/'.ltrim($pathOnly, '/');
        $blocked = [
            '/login',
            '/register',
            '/force-login',
            '/forgot-password',
            '/reset-password',
            '/terms/accept',
            '/terms/decline',
            '/admin/login',
            '/professional/login',
            '/professional/register',
            '/professional/forgot-password',
            '/professional/reset-password',
        ];

        foreach ($blocked as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    private static function toInternalPath(string $url): ?string
    {
        // Protocol-relative and scheme-less host forms must never be treated as paths.
        if (str_starts_with($url, '//') || str_starts_with($url, '\\\\')) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        // Userinfo / unexpected ports are fine; host must still match an allowed host.
        $host = strtolower((string) $parts['host']);
        if (! in_array($host, self::allowedHosts(), true)) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }

        $basePath = '/'.trim((string) request()->getBaseUrl(), '/');
        if ($basePath !== '/' && ($path === $basePath || str_starts_with($path, $basePath.'/'))) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        if (! empty($parts['query'])) {
            $path .= '?'.$parts['query'];
        }

        return $path;
    }

    /**
     * Hosts whose paths may be accepted from an absolute intended URL.
     *
     * Production: only APP_URL and the current request host (plus localhost↔127.0.0.1
     * when one of those bases is already loopback).
     *
     * Local/testing: when APP_URL or the request is itself loopback or a private LAN
     * address, also accept the classic loopback aliases so XAMPP/LAN/device testing
     * can share the same session cookie across 127.0.0.1 and the LAN origin.
     *
     * @return list<string>
     */
    private static function allowedHosts(): array
    {
        $hosts = [];
        $trustedDevelopmentBase = false;

        foreach ([config('app.url'), request()->getSchemeAndHttpHost()] as $base) {
            $host = parse_url((string) $base, PHP_URL_HOST);
            if (! is_string($host) || $host === '') {
                continue;
            }

            $host = strtolower($host);
            $hosts[] = $host;

            if (self::isLoopbackHost($host)) {
                $hosts[] = 'localhost';
                $hosts[] = '127.0.0.1';
            }

            if (self::isTrustedDevelopmentHost($host)) {
                $trustedDevelopmentBase = true;
            }
        }

        if ($trustedDevelopmentBase && self::allowsDevelopmentHostAliases()) {
            $hosts[] = 'localhost';
            $hosts[] = '127.0.0.1';
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Loopback / private-LAN host aliases are only expanded in local and testing.
     */
    private static function allowsDevelopmentHostAliases(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    private static function isLoopbackHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Hosts that may opt into loopback alias expansion during local/testing work.
     */
    private static function isTrustedDevelopmentHost(string $host): bool
    {
        if (self::isLoopbackHost($host)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPrivateIp($host);
        }

        // Common local DNS names used with XAMPP / device testing.
        return str_ends_with($host, '.local')
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.localhost');
    }

    private static function isPrivateIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // IPv6 unique-local / link-local.
            return (bool) preg_match('/^(fc|fd|fe80)/i', $ip);
        }

        return (bool) preg_match(
            '/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[0-1])\.)/',
            $ip
        );
    }
}
