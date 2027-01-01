<?php

namespace App\Services\Meetings;

use App\Services\Meetings\Contracts\MeetingLinkProvider;

class MeetingLinkProviderResolver
{
    public function __construct(
        private readonly JitsiMeetingLinkProvider $jitsi,
        private readonly GoogleCalendarMeetProvider $google,
        private readonly GoogleCalendarClient $client,
    ) {
    }

    public function active(): MeetingLinkProvider
    {
        if ($this->googleRequested() && ($this->google->mockEnabled() || $this->client->isConfigured())) {
            return $this->google;
        }

        return $this->jitsi;
    }

    public function fallback(): MeetingLinkProvider
    {
        return $this->jitsi;
    }

    public function googleRequested(): bool
    {
        return strtolower((string) config('meetings.provider', 'jitsi')) === 'google';
    }
}
