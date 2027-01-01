<?php

namespace App\Services\Meetings\Contracts;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Services\Meetings\MeetingLinkResult;
use Carbon\Carbon;

interface MeetingLinkProvider
{
    public function name(): string;

    public function create(
        Booking $booking,
        BookingTimedate $timedate,
        Carbon $startsAt,
        Carbon $endsAt,
        string $timezone
    ): MeetingLinkResult;

    public function cancel(BookingTimedate $timedate): void;
}
