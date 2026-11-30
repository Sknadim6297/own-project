<?php

namespace Tests\Feature;

use App\Models\Professional;
use App\Models\Profile;
use App\Models\Rate;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase 2 API security: guests blocked; inactive experts rejected; invalid signatures rejected.
 */
class ExpertBookingSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureApiActiveSession::class,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('registration_completed')->default(true);
            $table->timestamp('password_set_at')->nullable();
            $table->timestamp('customer_onboarding_completed_at')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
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

        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->string('specialization')->nullable();
            $table->string('experience')->nullable();
            $table->decimal('starting_price', 10, 2)->nullable();
            $table->text('bio')->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();
        });

        Schema::create('rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->unsignedBigInteger('professional_service_id')->nullable();
            $table->unsignedBigInteger('sub_service_id')->nullable();
            $table->string('session_type')->nullable();
            $table->integer('num_sessions')->default(1);
            $table->decimal('rate_per_session', 10, 2)->nullable();
            $table->decimal('final_rate', 10, 2)->nullable();
            $table->string('duration')->nullable();
            $table->timestamps();
        });

        Schema::create('professional_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('service_name')->nullable();
            $table->integer('duration')->nullable();
            $table->text('description')->nullable();
            $table->text('features')->nullable();
            $table->string('tags')->nullable();
            $table->timestamps();
        });

        Schema::create('availabilities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->string('month')->nullable();
            $table->integer('session_duration')->nullable();
            $table->json('weekdays')->nullable();
            $table->unsignedBigInteger('sub_service_id')->nullable();
            $table->timestamps();
        });

        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('availability_id');
            $table->string('weekday')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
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

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('professional_id');
            $table->timestamps();
        });
    }

    public function test_guest_cannot_create_booking_order(): void
    {
        $this->postJson('/api/v1/bookings/order', [
            'professional_id' => 1,
            'rate_id' => 1,
            'phone' => '9876543210',
            'slots' => [['date' => '2030-01-01', 'time_slot' => '09:00 AM - 09:30 AM']],
        ])->assertUnauthorized();
    }

    public function test_inactive_expert_cannot_be_booked(): void
    {
        $user = $this->member();
        Sanctum::actingAs($user);

        $pro = Professional::query()->create([
            'name' => 'Inactive Demo',
            'email' => 'inactive@yuktione.demo',
            'password' => Hash::make('x'),
            'status' => 'accepted',
            'active' => false,
        ]);
        Profile::query()->create([
            'professional_id' => $pro->id,
            'specialization' => 'Demo',
            'starting_price' => 499,
        ]);
        $rate = Rate::query()->create([
            'professional_id' => $pro->id,
            'session_type' => 'Single session',
            'num_sessions' => 1,
            'rate_per_session' => 499,
            'final_rate' => 499,
        ]);

        $this->postJson('/api/v1/bookings/checkout', [
            'professional_id' => $pro->id,
            'rate_id' => $rate->id,
            'slots' => [['date' => '2030-01-01', 'time_slot' => '09:00 AM - 09:30 AM']],
        ])->assertNotFound();
    }

    public function test_invalid_payment_signature_is_rejected(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_dummy',
            'services.razorpay.secret' => 'secret_dummy',
        ]);

        $user = $this->member();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/bookings/verify', [
            'razorpay_order_id' => 'order_missing',
            'razorpay_payment_id' => 'pay_fake',
            'razorpay_signature' => 'not-a-real-signature',
        ]);
        // Intent missing or signature invalid — never creates a booking.
        $this->assertContains($response->status(), [404, 422]);
    }

    private function member(): User
    {
        return User::query()->create([
            'name' => 'API Customer',
            'email' => 'api-book@example.test',
            'password' => Hash::make('password-123'),
            'phone' => '9876543210',
            'registration_completed' => true,
            'password_set_at' => now(),
            'terms_accepted_at' => now(),
            'terms_version' => '1.0',
        ]);
    }
}
