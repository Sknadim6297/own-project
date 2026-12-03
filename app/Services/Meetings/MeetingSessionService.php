<?php

namespace App\Services\Meetings;

use App\Mail\MeetingLinkMail;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingReminder;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\User;
use App\Notifications\MeetingLinkReadyNotification;
use App\Notifications\MeetingReminderNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class MeetingSessionService
{
    public function __construct(
        private readonly MeetingLinkGenerator $generator,
    ) {
    }

    /**
     * Ensure every pending/confirmed timedate on a paid booking has a saved meeting link,
     * then notify parties and schedule reminders.
     */
    public function provisionBooking(Booking $booking, bool $notify = true): void
    {
        $booking->loadMissing(['timedates', 'professional']);

        foreach ($booking->timedates as $timedate) {
            if (BookingTimedate::isReleasedStatus($timedate->status)) {
                continue;
            }

            $this->ensureLink($timedate, $notify);
        }
    }

    public function ensureLink(BookingTimedate $timedate, bool $notify = true): string
    {
        $timedate->loadMissing('booking.professional');
        $booking = $timedate->booking;
        if (! $booking) {
            throw new \RuntimeException('Timedate has no booking.');
        }

        $existing = trim((string) ($timedate->meeting_link ?? ''));
        if ($existing !== '') {
            $this->scheduleReminders($timedate);

            return $existing;
        }

        $link = $this->generator->generate($booking, $timedate);
        $timedate->meeting_link = $link;
        $timedate->save();

        // Mirror onto booking when the column exists (legacy dashboards).
        if (Schema::hasColumn('bookings', 'meeting_link') && empty($booking->meeting_link)) {
            $booking->meeting_link = $link;
            $booking->save();
        }

        $this->scheduleReminders($timedate);

        if ($notify) {
            $this->notifyLinkReady($booking, $timedate, $link);
        }

        return $link;
    }

    public function assignManualLink(BookingTimedate $timedate, string $url, bool $notify = true): string
    {
        $timedate->loadMissing('booking.professional');
        $booking = $timedate->booking;
        if (! $booking) {
            throw new \RuntimeException('Timedate has no booking.');
        }

        $timedate->meeting_link = $url;
        $timedate->save();

        if (Schema::hasColumn('bookings', 'meeting_link')) {
            $booking->meeting_link = $url;
            $booking->save();
        }

        $this->scheduleReminders($timedate);

        if ($notify) {
            $this->notifyLinkReady($booking, $timedate, $url);
        }

        return $url;
    }

    public function scheduleReminders(BookingTimedate $timedate): void
    {
        if (! Schema::hasTable('booking_reminders')) {
            return;
        }

        if (BookingTimedate::isReleasedStatus($timedate->status)) {
            $this->cancelRemindersForTimedate($timedate);

            return;
        }

        $start = $this->sessionStartsAt($timedate);
        if ($start === null) {
            return;
        }

        $timedate->loadMissing('booking.professional');
        $booking = $timedate->booking;
        if (! $booking) {
            return;
        }

        $recipients = $this->recipients($booking);
        $offsets = config('meetings.reminder_offsets_minutes', [1440, 60]);

        foreach ($recipients as $recipient) {
            foreach ($offsets as $offset) {
                $offset = (int) $offset;
                $remindAt = $start->copy()->subMinutes($offset);
                if ($remindAt->lte(now($this->timezone()))) {
                    // Too late for this offset — skip rather than send immediately on provisioning.
                    continue;
                }

                foreach (['email', 'database'] as $channel) {
                    if ($channel === 'database' && $recipient['type'] === 'admin') {
                        // Admin badge uses email + admin dashboard listing; skip DB channel for admin rows.
                        continue;
                    }
                    if ($channel === 'database' && empty($recipient['notifiable'])) {
                        continue;
                    }
                    if ($channel === 'email' && empty($recipient['email'])) {
                        continue;
                    }

                    BookingReminder::query()->updateOrCreate(
                        [
                            'booking_timedate_id' => $timedate->id,
                            'recipient_type' => $recipient['type'],
                            'channel' => $channel,
                            'offset_minutes' => $offset,
                        ],
                        [
                            'booking_id' => $booking->id,
                            'recipient_email' => $recipient['email'],
                            'remind_at' => $remindAt,
                            'cancelled_at' => null,
                            // Keep sent_at if already delivered for this unique key.
                        ]
                    );
                }
            }
        }
    }

    public function cancelRemindersForTimedate(BookingTimedate $timedate): void
    {
        if (! Schema::hasTable('booking_reminders')) {
            return;
        }

        BookingReminder::query()
            ->where('booking_timedate_id', $timedate->id)
            ->whereNull('sent_at')
            ->whereNull('cancelled_at')
            ->update(['cancelled_at' => now()]);
    }

    public function cancelRemindersForBooking(Booking $booking): void
    {
        if (! Schema::hasTable('booking_reminders')) {
            return;
        }

        BookingReminder::query()
            ->where('booking_id', $booking->id)
            ->whereNull('sent_at')
            ->whereNull('cancelled_at')
            ->update(['cancelled_at' => now()]);
    }

    public function rescheduleReminders(BookingTimedate $timedate): void
    {
        $this->scheduleReminders($timedate);
    }

    /**
     * Dispatch due reminders. Returns counts for logging/tests.
     *
     * @return array{sent:int, skipped:int}
     */
    public function sendDueReminders(?Carbon $now = null): array
    {
        if (! Schema::hasTable('booking_reminders')) {
            return ['sent' => 0, 'skipped' => 0];
        }

        $now = $now ?? now($this->timezone());
        $sent = 0;
        $skipped = 0;

        $due = BookingReminder::query()
            ->with(['timedate.booking.professional', 'booking'])
            ->whereNull('sent_at')
            ->whereNull('cancelled_at')
            ->where('remind_at', '<=', $now)
            ->orderBy('id')
            ->limit(200)
            ->get();

        foreach ($due as $reminder) {
            $timedate = $reminder->timedate;
            $booking = $reminder->booking ?? $timedate?->booking;

            if (! $timedate || ! $booking || BookingTimedate::isReleasedStatus($timedate->status) || empty($timedate->meeting_link)) {
                $reminder->cancelled_at = now();
                $reminder->save();
                $skipped++;

                continue;
            }

            try {
                if ($reminder->channel === 'email' && filled($reminder->recipient_email)) {
                    Mail::to($reminder->recipient_email)->send(
                        new \App\Mail\MeetingReminderMail($booking, $timedate, $reminder->recipient_type, (int) $reminder->offset_minutes)
                    );
                }

                if ($reminder->channel === 'database') {
                    $notifiable = $this->notifiableFor($booking, $reminder->recipient_type);
                    if ($notifiable) {
                        $notifiable->notify(new MeetingReminderNotification($booking, $timedate, (int) $reminder->offset_minutes));
                    }
                }

                $reminder->sent_at = now();
                $reminder->save();
                $sent++;
            } catch (\Throwable $e) {
                Log::error('Meeting reminder send failed', [
                    'reminder_id' => $reminder->id,
                    'error' => $e->getMessage(),
                ]);
                $skipped++;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    public function sessionStartsAt(BookingTimedate $timedate): ?Carbon
    {
        $tz = $this->timezone();
        $date = substr((string) $timedate->date, 0, 10);
        if ($date === '' || $date === '0000-00-00') {
            return null;
        }

        $slot = (string) $timedate->time_slot;
        $startPart = trim(explode('-', str_replace(' to ', ' - ', $slot))[0] ?? '');

        try {
            if ($startPart !== '') {
                return Carbon::parse($date.' '.$startPart, $tz);
            }

            return Carbon::parse($date.' 09:00', $tz);
        } catch (\Throwable) {
            return null;
        }
    }

    private function notifyLinkReady(Booking $booking, BookingTimedate $timedate, string $link): void
    {
        foreach ($this->recipients($booking) as $recipient) {
            try {
                if (! empty($recipient['email'])) {
                    Mail::to($recipient['email'])->send(
                        new MeetingLinkMail($booking, $timedate, $link, $recipient['type'])
                    );
                }

                if (! empty($recipient['notifiable']) && $recipient['type'] !== 'admin') {
                    $recipient['notifiable']->notify(
                        new MeetingLinkReadyNotification($booking, $timedate, $link)
                    );
                }
            } catch (\Throwable $e) {
                Log::error('Meeting link notify failed', [
                    'booking_id' => $booking->id,
                    'recipient' => $recipient['type'],
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return list<array{type:string,email:?string,notifiable:?object}>
     */
    private function recipients(Booking $booking): array
    {
        $rows = [];

        $customerEmail = $booking->customer_email ?: optional(User::query()->find($booking->user_id))->email;
        $customer = $booking->user_id ? User::query()->find($booking->user_id) : null;
        $rows[] = [
            'type' => 'customer',
            'email' => $customerEmail,
            'notifiable' => $customer,
        ];

        $professional = $booking->professional ?: Professional::query()->find($booking->professional_id);
        $rows[] = [
            'type' => 'professional',
            'email' => $professional?->email,
            'notifiable' => $professional,
        ];

        foreach (Admin::query()->whereNotNull('email')->pluck('email')->filter() as $adminEmail) {
            $rows[] = [
                'type' => 'admin',
                'email' => $adminEmail,
                'notifiable' => null,
            ];
        }

        return $rows;
    }

    private function notifiableFor(Booking $booking, string $type): ?object
    {
        return match ($type) {
            'customer' => $booking->user_id ? User::query()->find($booking->user_id) : null,
            'professional' => $booking->professional ?: Professional::query()->find($booking->professional_id),
            default => null,
        };
    }

    private function timezone(): string
    {
        return (string) config('meetings.timezone', 'Asia/Kolkata');
    }
}
