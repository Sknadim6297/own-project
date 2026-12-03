<?php

namespace App\Console\Commands;

use App\Services\Meetings\MeetingSessionService;
use Illuminate\Console\Command;

class SendBookingMeetingReminders extends Command
{
    protected $signature = 'bookings:send-meeting-reminders';

    protected $description = 'Send due booking meeting reminder emails and dashboard badges';

    public function handle(MeetingSessionService $meetings): int
    {
        $result = $meetings->sendDueReminders();
        $this->info('Meeting reminders sent: '.$result['sent'].'; skipped: '.$result['skipped']);

        return self::SUCCESS;
    }
}
