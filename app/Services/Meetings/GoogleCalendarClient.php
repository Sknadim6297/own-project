<?php

namespace App\Services\Meetings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin Google Calendar API client using a Workspace service account.
 * Secrets stay in the configured JSON file, never in Git.
 */
class GoogleCalendarClient
{
    public function isConfigured(): bool
    {
        $path = $this->credentialsPath();

        return filled($this->calendarId()) && $path !== null && is_readable($path);
    }

    public function calendarId(): string
    {
        return trim((string) config('meetings.google.calendar_id', ''));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function insertEvent(array $payload): array
    {
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(20)
            ->withQueryParameters([
                'conferenceDataVersion' => 1,
                'sendUpdates' => 'none',
            ])
            ->post($this->eventsUrl(), $payload);

        if ($response->status() === 409) {
            $existingId = (string) ($payload['id'] ?? '');
            $existing = $existingId !== '' ? $this->getEvent($existingId) : null;
            if (is_array($existing)) {
                return $existing;
            }
        }

        if (! $response->successful()) {
            throw new RuntimeException('Google Calendar insert failed: HTTP '.$response->status());
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Google Calendar insert returned an invalid response.');
        }

        return $json;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getEvent(string $eventId): ?array
    {
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(20)
            ->withQueryParameters(['conferenceDataVersion' => 1])
            ->get($this->eventsUrl().'/'.rawurlencode($eventId));

        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new RuntimeException('Google Calendar get failed: HTTP '.$response->status());
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    public function deleteEvent(string $eventId): void
    {
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(20)
            ->withQueryParameters(['sendUpdates' => 'none'])
            ->delete($this->eventsUrl().'/'.rawurlencode($eventId));

        if (in_array($response->status(), [404, 410], true) || $response->successful()) {
            return;
        }

        throw new RuntimeException('Google Calendar delete failed: HTTP '.$response->status());
    }

    private function eventsUrl(): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($this->calendarId()).'/events';
    }

    private function credentialsPath(): ?string
    {
        $path = trim((string) config('meetings.google.credentials_path', ''));
        if ($path === '') {
            return null;
        }
        if (! preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) && ! str_starts_with($path, '/')) {
            $path = base_path($path);
        }

        return $path;
    }

    private function accessToken(): string
    {
        $cacheKey = 'google-calendar-access-token:'.sha1((string) $this->credentialsPath().'|'.(string) config('meetings.google.impersonate'));
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = $this->credentials();
        $now = time();
        $claim = [
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/calendar',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];
        $impersonate = trim((string) config('meetings.google.impersonate', ''));
        if ($impersonate !== '') {
            $claim['sub'] = $impersonate;
        }

        $jwt = $this->encodeJwt($claim, $credentials['private_key']);
        $response = Http::asForm()
            ->timeout(20)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Google Calendar token request failed: HTTP '.$response->status());
        }

        $token = (string) ($response->json('access_token') ?? '');
        if ($token === '') {
            throw new RuntimeException('Google Calendar token response was missing an access token.');
        }

        $ttl = max(60, ((int) ($response->json('expires_in') ?? 3600)) - 60);
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private function credentials(): array
    {
        $path = $this->credentialsPath();
        if ($path === null || ! is_readable($path)) {
            throw new RuntimeException('Google Calendar credentials file is missing.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            throw new RuntimeException('Google Calendar credentials file is invalid.');
        }

        return [
            'client_email' => (string) $decoded['client_email'],
            'private_key' => (string) $decoded['private_key'],
        ];
    }

    /**
     * @param  array<string, mixed>  $claim
     */
    private function encodeJwt(array $claim, string $privateKey): string
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $body = $this->base64UrlEncode(json_encode($claim, JSON_THROW_ON_ERROR));
        $unsigned = $header.'.'.$body;
        $signature = '';
        $ok = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (! $ok) {
            throw new RuntimeException('Google Calendar JWT signing failed.');
        }

        return $unsigned.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
