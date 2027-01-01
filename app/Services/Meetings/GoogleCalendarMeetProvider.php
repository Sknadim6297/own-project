<?php

namespace App\Services\Meetings;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Services\Meetings\Contracts\MeetingLinkProvider;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class GoogleCalendarMeetProvider implements MeetingLinkProvider
{
    public function __construct(
        private readonly GoogleCalendarClient $client,
    ) {
    }

    public function name(): string
    {
        return 'google';
    }

    public function create(
        Booking $booking,
        BookingTimedate $timedate,
        Carbon $startsAt,
        Carbon $endsAt,
        string $timezone
    ): MeetingLinkResult {
        $eventId = $this->eventId($timedate, $startsAt);

        if ($this->mockEnabled()) {
            $url = 'https://meet.google.com/mock-'.substr(hash('sha256', $eventId), 0, 10);
            Cache::put($this->mockCacheKey($eventId), [
                'status' => 'confirmed',
                'hangoutLink' => $url,
                'timedate_id' => $timedate->id,
            ], now()->addDays(14));

            return new MeetingLinkResult($url, $this->name(), $eventId);
        }

        if (! $this->client->isConfigured()) {
            throw new RuntimeException('Google Calendar is not configured.');
        }

        $payload = [
            'id' => $eventId,
            'summary' => $this->summary($booking),
            'description' => $this->description($booking, $timedate),
            'start' => [
                'dateTime' => $startsAt->copy()->timezone($timezone)->toRfc3339String(),
                'timeZone' => $timezone,
            ],
            'end' => [
                'dateTime' => $endsAt->copy()->timezone($timezone)->toRfc3339String(),
                'timeZone' => $timezone,
            ],
            'conferenceData' => [
                'createRequest' => [
                    'requestId' => $eventId,
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                ],
            ],
        ];

        $event = $this->client->insertEvent($payload);
        $url = $this->meetUrl($event);
        if ($url === null) {
            for ($i = 0; $i < 3 && $url === null; $i++) {
                usleep(400000);
                $fresh = $this->client->getEvent($eventId);
                $url = is_array($fresh) ? $this->meetUrl($fresh) : null;
            }
        }
        if ($url === null) {
            throw new RuntimeException('Google Calendar event did not return a Meet link.');
        }

        return new MeetingLinkResult($url, $this->name(), (string) ($event['id'] ?? $eventId));
    }

    public function cancel(BookingTimedate $timedate): void
    {
        $eventId = trim((string) ($timedate->google_calendar_event_id ?? ''));
        if ($eventId === '') {
            return;
        }

        if ($this->mockEnabled()) {
            Cache::put($this->mockCacheKey($eventId), [
                'status' => 'cancelled',
                'timedate_id' => $timedate->id,
            ], now()->addDays(14));

            return;
        }

        if (! $this->client->isConfigured()) {
            throw new RuntimeException('Google Calendar is not configured.');
        }

        $this->client->deleteEvent($eventId);
    }

    public function mockEnabled(): bool
    {
        return app()->environment('local') && (bool) config('meetings.google.mock', false);
    }

    public function mockEventStatus(string $eventId): ?string
    {
        $row = Cache::get($this->mockCacheKey($eventId));

        return is_array($row) ? (string) ($row['status'] ?? '') : null;
    }

    public function eventId(BookingTimedate $timedate, Carbon $startsAt): string
    {
        $slot = strtolower(BookingTimedate::normalizeTimeSlot((string) $timedate->time_slot));
        $hash = substr(hash('sha256', $timedate->id.'|'.$startsAt->format('Y-m-d H:i').'|'.$slot), 0, 12);

        return 'yktd'.$timedate->id.'d'.$startsAt->format('Ymd').$hash;
    }

    private function mockCacheKey(string $eventId): string
    {
        return 'google-meet-mock:'.$eventId;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function meetUrl(array $event): ?string
    {
        $hangout = trim((string) ($event['hangoutLink'] ?? ''));
        if ($hangout !== '') {
            return $hangout;
        }

        foreach ((array) ($event['conferenceData']['entryPoints'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            if (($entry['entryPointType'] ?? '') === 'video' && filled($entry['uri'] ?? null)) {
                return (string) $entry['uri'];
            }
        }

        return null;
    }

    private function summary(Booking $booking): string
    {
        $service = trim((string) ($booking->service_name ?: 'Consultation'));

        return 'YuktiOne #'.$booking->id.' — '.$service;
    }

    private function description(Booking $booking, BookingTimedate $timedate): string
    {
        $professional = $booking->professional?->name ?: 'Professional';

        return implode("\n", [
            'YuktiOne online consultation',
            'Booking: #'.$booking->id,
            'Customer: '.($booking->customer_name ?: 'Customer'),
            'Professional: '.$professional,
            'Date: '.substr((string) $timedate->date, 0, 10),
            'Slot: '.$timedate->time_slot,
        ]);
    }
}
