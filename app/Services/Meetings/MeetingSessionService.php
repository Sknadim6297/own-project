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
use App\Services\Booking\SessionPlanPurchaseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class MeetingSessionService
{
    public function __construct(
        private readonly MeetingLinkProviderResolver $providers,
        private readonly GoogleCalendarMeetProvider $google,
        private readonly JitsiMeetingLinkProvider $jitsi,
    ) {
    }

    /**
     * Ensure every pending/confirmed timedate on a paid booking has a saved meeting link,
     * then notify parties and schedule reminders.
     */
    public function provisionBooking(Booking $booking, bool $notify = true): void
    {
        $booking->loadMissing(['timedates', 'professional']);

        if (! $this->allowsAutomaticMeet($booking)) {
            return;
        }

        foreach ($booking->timedates as $timedate) {
            if (BookingTimedate::isReleasedStatus($timedate->status)) {
                continue;
            }

            $this->ensureLink($timedate, $notify);
        }
    }

    public function allowsAutomaticMeet(Booking $booking): bool
    {
        if ((bool) $booking->is_mock_payment) {
            return false;
        }

        if (strtolower((string) $booking->session_type) === 'offline') {
            return false;
        }

        // Admin offline/manual bookings are confirmed without an online gateway reference.
        if (($booking->created_by ?? '') === 'admin'
            && empty($booking->gateway_merchant_order_id)
            && empty($booking->razorpay_order_id)
            && ! $booking->is_prepaid_session) {
            return false;
        }

        return true;
    }

    public function ensureLink(BookingTimedate $timedate, bool $notify = true): string
    {
        $timedate->loadMissing('booking.professional');
        $booking = $timedate->booking;
        if (! $booking) {
            throw new \RuntimeException('Timedate has no booking.');
        }

        $lock = Cache::lock('meeting-link:'.$timedate->id, 20);
        $lock->block(10);

        try {
            $timedate->refresh();
            $existing = trim((string) ($timedate->meeting_link ?? ''));
            if ($existing !== '') {
                $this->scheduleReminders($timedate);

                return $existing;
            }

            $result = $this->createLink($booking, $timedate);
            $timedate->meeting_link = $result->url;
            if (Schema::hasColumn('booking_timedates', 'meeting_provider')) {
                $timedate->meeting_provider = $result->provider;
            }
            if (Schema::hasColumn('booking_timedates', 'google_calendar_event_id')) {
                $timedate->google_calendar_event_id = $result->googleCalendarEventId;
            }
            $timedate->save();

            // Mirror onto booking when the column exists (legacy dashboards).
            if (Schema::hasColumn('bookings', 'meeting_link') && empty($booking->meeting_link)) {
                $booking->meeting_link = $result->url;
                $booking->save();
            }

            $this->scheduleReminders($timedate);

            if ($notify) {
                $this->notifyLinkReady($booking, $timedate, $result->url);
            }

            return $result->url;
        } finally {
            optional($lock)->release();
        }
    }

    public function assignManualLink(BookingTimedate $timedate, string $url, bool $notify = true): string
    {
        $timedate->loadMissing('booking.professional');
        $booking = $timedate->booking;
        if (! $booking) {
            throw new \RuntimeException('Timedate has no booking.');
        }

        $this->cancelProviderEvent($timedate);

        $timedate->meeting_link = $url;
        if (Schema::hasColumn('booking_timedates', 'meeting_provider')) {
            $timedate->meeting_provider = 'manual';
        }
        if (Schema::hasColumn('booking_timedates', 'google_calendar_event_id')) {
            $timedate->google_calendar_event_id = null;
        }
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
        $this->cancelProviderEvent($timedate);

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
        $booking->loadMissing('timedates');
        foreach ($booking->timedates as $timedate) {
            $this->cancelProviderEvent($timedate);
        }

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
     * Cancel the previous Calendar event and issue a new meeting link for the new slot.
     */
    public function rescheduleTimedate(BookingTimedate $timedate, bool $notify = false): string
    {
        $timedate->loadMissing('booking.professional');
        $booking = $timedate->booking;
        if (! $booking) {
            throw new \RuntimeException('Timedate has no booking.');
        }

        if (! $this->allowsAutomaticMeet($booking)) {
            $this->scheduleReminders($timedate);

            return trim((string) ($timedate->meeting_link ?? ''));
        }

        $previousLink = trim((string) ($timedate->meeting_link ?? ''));
        $this->cancelProviderEvent($timedate);

        $timedate->meeting_link = null;
        if (Schema::hasColumn('booking_timedates', 'meeting_provider')) {
            $timedate->meeting_provider = null;
        }
        if (Schema::hasColumn('booking_timedates', 'google_calendar_event_id')) {
            $timedate->google_calendar_event_id = null;
        }
        $timedate->save();

        if (Schema::hasColumn('bookings', 'meeting_link') && $previousLink !== '' && (string) $booking->meeting_link === $previousLink) {
            $booking->meeting_link = null;
            $booking->save();
        }

        return $this->ensureLink($timedate->fresh(), $notify);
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

        $slot = BookingTimedate::normalizeTimeSlot((string) $timedate->time_slot);
        $startPart = trim(explode(' - ', $slot)[0] ?? '');
        if ($startPart === '') {
            $startPart = trim(explode('-', str_replace(' to ', ' - ', (string) $timedate->time_slot))[0] ?? '');
        }

        try {
            if ($startPart !== '') {
                return Carbon::parse($date.' '.$startPart, $tz);
            }

            return Carbon::parse($date.' 09:00', $tz);
        } catch (\Throwable) {
            return null;
        }
    }

    public function sessionEndsAt(BookingTimedate $timedate, ?Carbon $startsAt = null): ?Carbon
    {
        $startsAt ??= $this->sessionStartsAt($timedate);
        if ($startsAt === null) {
            return null;
        }

        $tz = $this->timezone();
        $date = substr((string) $timedate->date, 0, 10);
        $slot = BookingTimedate::normalizeTimeSlot((string) $timedate->time_slot);
        if (str_contains($slot, ' - ')) {
            $endPart = trim(explode(' - ', $slot, 2)[1] ?? '');
            if ($endPart !== '') {
                try {
                    $end = Carbon::parse($date.' '.$endPart, $tz);
                    if ($end->gt($startsAt)) {
                        return $end;
                    }
                } catch (\Throwable) {
                    // Fall through to rate duration.
                }
            }
        }

        $minutes = $this->rateDurationMinutes($timedate);
        if ($minutes > 0) {
            return $startsAt->copy()->addMinutes($minutes);
        }

        return $startsAt->copy()->addHour();
    }

    private function createLink(Booking $booking, BookingTimedate $timedate): MeetingLinkResult
    {
        $timezone = $this->timezone();
        $start = $this->sessionStartsAt($timedate) ?? Carbon::parse(substr((string) $timedate->date, 0, 10).' 09:00', $timezone);
        $end = $this->sessionEndsAt($timedate, $start) ?? $start->copy()->addHour();
        $provider = $this->providers->active();

        try {
            return $provider->create($booking, $timedate, $start, $end, $timezone);
        } catch (\Throwable $e) {
            if ($provider->name() !== 'google') {
                throw $e;
            }

            Log::warning('Google Meet creation failed; using Jitsi fallback', [
                'booking_id' => $booking->id,
                'timedate_id' => $timedate->id,
                'error' => $e->getMessage(),
            ]);

            return $this->jitsi->create($booking, $timedate, $start, $end, $timezone);
        }
    }

    private function cancelProviderEvent(BookingTimedate $timedate): void
    {
        $eventId = Schema::hasColumn('booking_timedates', 'google_calendar_event_id')
            ? trim((string) ($timedate->google_calendar_event_id ?? ''))
            : '';
        if ($eventId === '') {
            return;
        }

        try {
            $this->google->cancel($timedate);
        } catch (\Throwable $e) {
            Log::warning('Google Calendar event cancel failed', [
                'timedate_id' => $timedate->id,
                'event_id' => $eventId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function rateDurationMinutes(BookingTimedate $timedate): int
    {
        $timedate->loadMissing('booking');
        $booking = $timedate->booking;
        if (! $booking) {
            return 0;
        }

        $rate = app(SessionPlanPurchaseService::class)->rateForBooking($booking);
        $raw = strtolower(trim((string) ($rate?->duration ?? '')));
        if ($raw === '') {
            return 0;
        }
        if (preg_match('/(\d+)\s*h/', $raw, $hours)) {
            $minutes = ((int) $hours[1]) * 60;
            if (preg_match('/(\d+)\s*m/', $raw, $mins)) {
                $minutes += (int) $mins[1];
            }

            return $minutes;
        }
        if (preg_match('/(\d+)/', $raw, $match)) {
            return (int) $match[1];
        }

        return 0;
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
