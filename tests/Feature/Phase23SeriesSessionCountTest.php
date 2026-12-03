<?php

namespace Tests\Feature;

use App\Models\Professional;
use App\Models\Rate;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase23SeriesSessionCountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\EnsureTermsAccepted::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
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

        Schema::create('rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->unsignedBigInteger('sub_service_id')->nullable();
            $table->string('session_type')->nullable();
            $table->integer('num_sessions')->default(1);
            $table->decimal('final_rate', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('booking_timedates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->date('date')->nullable();
            $table->string('time_slot')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->timestamps();
        });
    }

    public function test_series_plan_rejects_a_single_slot(): void
    {
        $user = User::query()->create([
            'name' => 'Series Customer',
            'email' => 'series@example.test',
            'password' => Hash::make('password-123'),
        ]);
        $this->actingAs($user, 'user');

        $pro = Professional::query()->create([
            'name' => 'Series Pro',
            'email' => 'series-pro@example.test',
            'password' => Hash::make('x'),
            'status' => 'accepted',
            'active' => true,
        ]);
        $rate = Rate::query()->create([
            'professional_id' => $pro->id,
            'session_type' => 'Monthly',
            'num_sessions' => 4,
            'final_rate' => 1999,
        ]);

        $response = $this->postJson(route('user.booking.session.store'), [
            'professional_id' => $pro->id,
            'plan_type' => 'monthly',
            'rate_id' => $rate->id,
            'bookings' => [
                '2030-06-01' => ['09:00 AM - 09:30 AM'],
            ],
            'total_amount' => 1,
        ]);

        $response->assertStatus(422);
        $this->assertNull(session('booking_data'));
    }
}
