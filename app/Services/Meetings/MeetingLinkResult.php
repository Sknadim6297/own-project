<?php

namespace App\Services\Meetings;

final class MeetingLinkResult
{
    public function __construct(
        public readonly string $url,
        public readonly string $provider,
        public readonly ?string $googleCalendarEventId = null,
    ) {
    }
}
