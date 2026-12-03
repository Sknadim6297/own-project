<?php

namespace App\Services\Meetings;

use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Support\Str;

/**
 * Generates unique video room URLs with free/open-source Jitsi Meet.
 */
class MeetingLinkGenerator
{
    public function generate(Booking $booking, BookingTimedate $timedate): string
    {
        $base = (string) config('meetings.link_base', 'https://meet.jit.si');
        $token = Str::lower(Str::random(10));
        $room = sprintf('YuktiOne-B%d-S%d-%s', (int) $booking->id, (int) $timedate->id, $token);

        return $base.'/'.$room;
    }
}
