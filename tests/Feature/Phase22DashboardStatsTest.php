<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\User;
use App\Services\Dashboard\OperationalDashboard;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase22DashboardStatsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->storage();
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_captured_revenue_ignores_pending_and_failed_payments_and_counts_a_series_once(): void
    {
        $professional = Professional::create(['name' => 'Expert', 'status' => 'accepted', 'active' => true, 'margin' => 20]);
        $customer = User::create(['name' => 'Customer', 'email' => 'customer@example.test', 'password' => 'secret-secret']);

        $this->booking($customer->id, $professional->id, 'paid', 'unpaid', 500, '2026-12-15 09:00:00');
        // Admin/legacy billing: paid_status paid while payment_status remains pending.
        $this->booking($customer->id, $professional->id, 'pending', 'paid', 200, '2026-11-10 09:00:00', '2026-11-10');
        $pending = $this->booking($customer->id, $professional->id, 'pending', 'unpaid', 900, '2026-12-15 09:00:00');
        $failed = $this->booking($customer->id, $professional->id, 'failed', 'paid', 800, '2026-12-15 09:00:00');
        $series = $this->booking($customer->id, $professional->id, 'paid', 'paid', 1000, '2026-12-02 09:00:00');
        BookingTimedate::create(['booking_id' => $series->id, 'date' => '2026-12-20', 'time_slot' => '09:00 AM to 10:00 AM', 'status' => 'pending']);
        BookingTimedate::create(['booking_id' => $series->id, 'date' => '2026-12-27', 'time_slot' => '09:00 AM to 10:00 AM', 'status' => 'pending']);

        $dashboard = app(OperationalDashboard::class);

        $this->assertSame(1700.0, $dashboard->capturedAmount());
        $this->assertSame(1500.0, $dashboard->capturedAmount($professional->id, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31 23:59:59')));
        $this->assertSame(200.0, $dashboard->capturedAmount($professional->id, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30 23:59:59')));
        $this->assertSame(1, Booking::query()->has('timedates', '>', 1)->count());
        $this->assertNotContains($pending->id, $dashboard->capturedBookings()->pluck('id')->all());
        $this->assertNotContains($failed->id, $dashboard->capturedBookings()->pluck('id')->all());

        $change = $dashboard->earningsChangePercent($professional->id, 20);
        $this->assertSame(1200.0, $change['current']);
        $this->assertSame(160.0, $change['previous']);

        $cards = collect($dashboard->adminCards())->keyBy('label');
        $this->assertSame(5, $cards['Bookings']['value']);
        $this->assertSame(1, $cards['Series bookings']['value']);
        $this->assertSame(2, $cards['Upcoming sessions']['value']);
        $this->assertSame('₹1,700.00', $cards['Captured revenue']['value']);
    }

    private function booking(int $userId, int $professionalId, ?string $paymentStatus, ?string $paidStatus, float $amount, string $createdAt, ?string $paidDate = null): Booking
    {
        $booking = Booking::create([
            'user_id' => $userId,
            'professional_id' => $professionalId,
            'payment_status' => $paymentStatus,
            'paid_status' => $paidStatus,
            'paid_date' => $paidDate,
            'amount' => $amount,
            'status' => 'confirmed',
        ]);
        $booking->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $booking;
    }

    private function storage(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('status')->nullable();
            $table->boolean('active')->nullable();
            $table->decimal('margin', 8, 2)->nullable();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('payment_status')->nullable();
            $table->string('paid_status')->nullable();
            $table->date('paid_date')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('status')->nullable();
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
        Schema::create('additional_services', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
        Schema::create('all_events', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->timestamps();
        });
    }
}
