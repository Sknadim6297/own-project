<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 2: cancelled/canceled slots release; ownership on cancel; conflict detection.
 */
class BookingSlotConflictAndCancelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
            \App\Http\Middleware\EnsureCustomerTermsAccepted::class,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->boolean('registration_completed')->default(true);
            $table->timestamp('password_set_at')->nullable();
            $table->timestamps();
        });

        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->default('accepted');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('professional_id');
            $table->string('service_name')->nullable();
            $table->string('plan_type')->nullable();
            $table->string('session_type')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->decimal('base_amount', 10, 2)->nullable();
            $table->decimal('cgst_amount', 10, 2)->nullable();
            $table->decimal('sgst_amount', 10, 2)->nullable();
            $table->decimal('igst_amount', 10, 2)->nullable();
            $table->string('payment_id')->nullable();
            $table->string('payment_status')->nullable();
            $table->string('month')->nullable();
            $table->date('booking_date')->nullable();
            $table->text('days')->nullable();
            $table->text('time_slot')->nullable();
            $table->timestamps();
        });

        Schema::create('booking_timedates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->date('date');
            $table->string('time_slot');
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }

    public function test_canceled_american_spelling_releases_slot(): void
    {
        [$pro, $owner] = $this->proAndUser('a@example.test');
        $booking = $this->booking($owner, $pro, 'pay_a');
        BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => '2030-06-15',
            'time_slot' => '10:00 AM - 10:30 AM',
            'status' => 'canceled',
        ]);

        $this->assertFalse(BookingTimedate::isSlotBooked($pro->id, '2030-06-15', '10:00 AM - 10:30 AM'));
    }

    public function test_cancelled_british_spelling_releases_slot(): void
    {
        [$pro, $owner] = $this->proAndUser('b@example.test');
        $booking = $this->booking($owner, $pro, 'pay_b');
        BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => '2030-06-16',
            'time_slot' => '11:00 AM - 11:30 AM',
            'status' => 'cancelled',
        ]);

        $this->assertFalse(BookingTimedate::isSlotBooked($pro->id, '2030-06-16', '11:00 AM - 11:30 AM'));
    }

    public function test_pending_slot_blocks_new_booking(): void
    {
        [$pro, $owner] = $this->proAndUser('c@example.test');
        $booking = $this->booking($owner, $pro, 'pay_c');
        BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => '2030-06-17',
            'time_slot' => '02:00 PM - 02:30 PM',
            'status' => 'pending',
        ]);

        $this->assertTrue(BookingTimedate::isSlotBooked($pro->id, '2030-06-17', '02:00 PM to 02:30 PM'));
    }

    public function test_customer_cannot_cancel_another_customers_booking(): void
    {
        [$pro, $owner] = $this->proAndUser('owner@example.test');
        $intruder = User::query()->create([
            'name' => 'Intruder',
            'email' => 'intruder@example.test',
            'password' => Hash::make('password-123'),
            'registration_completed' => true,
            'password_set_at' => now(),
        ]);
        $booking = $this->booking($owner, $pro, 'pay_own');
        BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => Carbon::today('Asia/Kolkata')->addDays(3)->toDateString(),
            'time_slot' => '09:00 AM - 09:30 AM',
            'status' => 'pending',
        ]);

        $this->actingAs($intruder, 'user')
            ->postJson(route('user.upcoming-appointment.cancel'), ['booking_id' => $booking->id])
            ->assertForbidden();
    }

    public function test_owner_can_cancel_upcoming_timedate_and_release_slot(): void
    {
        [$pro, $owner] = $this->proAndUser('owner2@example.test');
        $booking = $this->booking($owner, $pro, 'pay_own2');
        $date = Carbon::today('Asia/Kolkata')->addDays(4)->toDateString();
        BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => $date,
            'time_slot' => '09:00 AM - 09:30 AM',
            'status' => 'pending',
        ]);

        $this->actingAs($owner, 'user')
            ->postJson(route('user.upcoming-appointment.cancel'), [
                'booking_id' => $booking->id,
                'reason' => 'QA cancel',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('cancelled', BookingTimedate::query()->where('booking_id', $booking->id)->value('status'));
        $this->assertFalse(BookingTimedate::isSlotBooked($pro->id, $date, '09:00 AM - 09:30 AM'));
    }

    /** @return array{0: Professional, 1: User} */
    private function proAndUser(string $email): array
    {
        $pro = Professional::query()->create([
            'name' => 'Demo Pro',
            'email' => 'pro-'.md5($email).'@yuktione.demo',
            'password' => Hash::make('x'),
            'status' => 'accepted',
            'active' => true,
        ]);
        $user = User::query()->create([
            'name' => 'QA Customer',
            'email' => $email,
            'password' => Hash::make('password-123'),
            'registration_completed' => true,
            'password_set_at' => now(),
        ]);

        return [$pro, $user];
    }

    private function booking(User $user, Professional $pro, string $paymentId): Booking
    {
        return Booking::query()->create([
            'user_id' => $user->id,
            'professional_id' => $pro->id,
            'service_name' => 'Mental Wellness',
            'plan_type' => 'onetime',
            'session_type' => 'online',
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'amount' => 499,
            'base_amount' => 449,
            'payment_id' => $paymentId,
            'payment_status' => 'paid',
            'booking_date' => Carbon::today()->toDateString(),
        ]);
    }
}
