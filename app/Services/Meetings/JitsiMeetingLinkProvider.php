<?php

namespace App\Services\Meetings;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Services\Meetings\Contracts\MeetingLinkProvider;
use Carbon\Carbon;

class JitsiMeetingLinkProvider implements MeetingLinkProvider
{
    public function __construct(
        private readonly MeetingLinkGenerator $generator,
    ) {
    }

    public function name(): string
    {
        return 'jitsi';
    }

    public function create(
        Booking $booking,
        BookingTimedate $timedate,
        Carbon $startsAt,
        Carbon $endsAt,
        string $timezone
    ): MeetingLinkResult {
        return new MeetingLinkResult(
            $this->generator->generate($booking, $timedate),
            $this->name()
        );
    }

    public function cancel(BookingTimedate $timedate): void
    {
        // Jitsi rooms expire on their own; nothing to cancel remotely.
    }
}
