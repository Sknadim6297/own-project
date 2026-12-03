<?php

namespace Tests\Feature;

use App\Mail\MeetingLinkMail;
use App\Mail\MeetingReminderMail;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingReminder;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\User;
use App\Services\Meetings\MeetingSessionService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MeetingLinkReminderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);
        $this->schema();
    }

    public function test_free_meeting_link_is_generated_saved_and_emailed_without_tazen(): void
    {
        Mail::fake();

        [$booking, $timedate] = $this->seedBooking();

        $link = app(MeetingSessionService::class)->ensureLink($timedate, true);

        $this->assertStringStartsWith('https://meet.jit.si/YuktiOne-B', $link);
        $this->assertSame($link, $timedate->fresh()->meeting_link);

        Mail::assertSent(MeetingLinkMail::class, function (MeetingLinkMail $mail) use ($link) {
            $html = $mail->render();
            $this->assertStringContainsString($link, $html);
            $this->assertStringContainsString('YuktiOne', $html);
            $this->assertStringNotContainsString('Tazen', $html);
            $this->assertStringNotContainsString('tazen', strtolower($html));

            return true;
        });

        $this->assertGreaterThanOrEqual(1, BookingReminder::query()->where('booking_timedate_id', $timedate->id)->count());
    }

    public function test_reminders_are_not_duplicated_and_cancel_clears_pending(): void
    {
        Mail::fake();
        [, $timedate] = $this->seedBooking(Carbon::now('Asia/Kolkata')->addDays(3)->format('Y-m-d'));

        $service = app(MeetingSessionService::class);
        $service->ensureLink($timedate, false);
        $first = BookingReminder::query()->where('booking_timedate_id', $timedate->id)->count();
        $service->scheduleReminders($timedate);
        $this->assertSame($first, BookingReminder::query()->where('booking_timedate_id', $timedate->id)->count());

        $service->cancelRemindersForTimedate($timedate);
        $this->assertSame(
            0,
            BookingReminder::query()
                ->where('booking_timedate_id', $timedate->id)
                ->whereNull('cancelled_at')
                ->whereNull('sent_at')
                ->count()
        );
    }

    public function test_due_reminder_sends_email_once(): void
    {
        Mail::fake();
        [, $timedate] = $this->seedBooking(Carbon::now('Asia/Kolkata')->addDays(2)->format('Y-m-d'), '10:00 AM - 10:30 AM');
        $service = app(MeetingSessionService::class);
        $service->ensureLink($timedate, false);

        $reminder = BookingReminder::query()
            ->where('booking_timedate_id', $timedate->id)
            ->where('channel', 'email')
            ->where('recipient_type', 'customer')
            ->first();
        $this->assertNotNull($reminder);

        $reminder->remind_at = now()->subMinute();
        $reminder->save();

        $result = $service->sendDueReminders(now());
        $this->assertGreaterThanOrEqual(1, $result['sent']);
        Mail::assertSent(MeetingReminderMail::class);

        $again = $service->sendDueReminders(now());
        $this->assertSame(0, $again['sent']);
    }

    public function test_reschedule_updates_pending_reminder_time(): void
    {
        Mail::fake();
        [, $timedate] = $this->seedBooking(Carbon::now('Asia/Kolkata')->addDays(4)->format('Y-m-d'), '11:00 AM - 11:30 AM');
        $service = app(MeetingSessionService::class);
        $service->ensureLink($timedate, false);

        $before = BookingReminder::query()
            ->where('booking_timedate_id', $timedate->id)
            ->whereNull('cancelled_at')
            ->orderBy('id')
            ->pluck('remind_at')
            ->map(fn ($v) => optional($v)->toDateTimeString())
            ->all();

        $timedate->date = Carbon::now('Asia/Kolkata')->addDays(6)->format('Y-m-d');
        $timedate->time_slot = '03:00 PM - 03:30 PM';
        $timedate->save();
        $service->rescheduleReminders($timedate);

        $after = BookingReminder::query()
            ->where('booking_timedate_id', $timedate->id)
            ->whereNull('cancelled_at')
            ->orderBy('id')
            ->pluck('remind_at')
            ->map(fn ($v) => optional($v)->toDateTimeString())
            ->all();

        $this->assertNotSame($before, $after);
    }

    /**
     * @return array{0:Booking,1:BookingTimedate}
     */
    private function seedBooking(?string $date = null, string $slot = '09:00 AM - 09:30 AM'): array
    {
        $user = User::query()->create([
            'name' => 'Meeting Customer',
            'email' => 'meeting.customer@example.test',
            'password' => 'password-123',
        ]);
        $professional = Professional::query()->create([
            'name' => 'Meeting Pro',
            'email' => 'meeting.pro@example.test',
            'password' => 'password-123',
            'status' => 'accepted',
            'active' => 1,
        ]);
        Admin::query()->create([
            'name' => 'Meeting Admin',
            'email' => 'meeting.admin@example.test',
            'password' => 'password-123',
        ]);

        $booking = new Booking();
        $booking->forceFill([
            'user_id' => $user->id,
            'professional_id' => $professional->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'service_name' => 'Mental Wellness',
            'plan_type' => 'one_time',
            'payment_status' => 'paid',
            'amount' => 500,
            'status' => 'pending',
            'booking_date' => $date ?? Carbon::now('Asia/Kolkata')->addDays(2)->format('Y-m-d'),
        ])->save();

        $timedate = BookingTimedate::query()->create([
            'booking_id' => $booking->id,
            'date' => $date ?? Carbon::now('Asia/Kolkata')->addDays(2)->format('Y-m-d'),
            'time_slot' => $slot,
            'status' => 'pending',
        ]);

        return [$booking->fresh(), $timedate->fresh()];
    }

    private function schema(): void
    {
        Schema::dropIfExists('booking_reminders');
        Schema::dropIfExists('booking_timedates');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('admins');
        Schema::dropIfExists('professionals');
        Schema::dropIfExists('users');
        Schema::dropIfExists('notifications');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->nullable();
            $table->boolean('active')->default(1);
            $table->timestamps();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('service_name')->nullable();
            $table->string('plan_type')->nullable();
            $table->string('payment_status')->nullable();
            $table->string('status')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('meeting_link')->nullable();
            $table->date('booking_date')->nullable();
            $table->timestamps();
        });
        Schema::create('booking_timedates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->date('date')->nullable();
            $table->string('time_slot')->nullable();
            $table->string('status')->nullable();
            $table->string('meeting_link')->nullable();
            $table->timestamps();
        });
        Schema::create('booking_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('booking_timedate_id');
            $table->string('recipient_type', 32);
            $table->string('recipient_email')->nullable();
            $table->string('channel', 32)->default('email');
            $table->unsignedInteger('offset_minutes');
            $table->timestamp('remind_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(
                ['booking_timedate_id', 'recipient_type', 'channel', 'offset_minutes'],
                'booking_reminders_unique_pending'
            );
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
}
