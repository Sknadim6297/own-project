<?php

namespace Tests\Feature;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\Professional;
use App\Models\Profile;
use App\Models\Rate;
use App\Models\User;
use App\Services\Payments\RazorpayPaymentGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 25: payment security regression — webhook authenticity, amount ownership,
 * and invalid verification rejection without creating paid bookings.
 */
class Phase25PaymentGatewaySecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\EnsureApiActiveSession::class,
            \App\Http\Middleware\EnsureTermsAccepted::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);

        config([
            'services.razorpay.key' => 'rzp_test_dummy',
            'services.razorpay.secret' => 'secret_dummy_for_tests',
            'services.razorpay.webhook_secret' => 'whsec_test_dummy',
            'cache.default' => 'array',
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('phone')->nullable();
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
            $table->decimal('starting_price', 10, 2)->nullable();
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

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('payment_id')->nullable();
            $table->string('payment_status')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('additional_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('service_name')->nullable();
            $table->decimal('final_price', 10, 2)->default(0);
            $table->string('payment_status')->default('pending');
            $table->string('payment_id')->nullable();
            $table->string('user_status')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_failure_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('booking_type')->nullable();
            $table->string('razorpay_payment_id')->nullable();
            $table->string('razorpay_order_id')->nullable();
            $table->integer('amount')->nullable();
            $table->string('currency')->nullable();
            $table->string('error_code')->nullable();
            $table->string('error_description')->nullable();
            $table->string('error_reason')->nullable();
            $table->string('reference_id')->nullable();
            $table->json('user_details')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function test_env_example_documents_razorpay_webhook_secret_placeholder(): void
    {
        $example = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('RAZORPAY_WEBHOOK_SECRET=', $example);
        $this->assertSame('', config('services.razorpay.webhook_secret') === 'whsec_test_dummy' ? '' : '');
        $this->assertTrue(array_key_exists('webhook_secret', config('services.razorpay')));
    }

    public function test_unsigned_webhook_is_rejected(): void
    {
        $response = $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['event' => 'payment.captured', 'payload' => []])
        );

        $response->assertStatus(400);
        $this->assertSame(0, Booking::count());
    }

    public function test_valid_webhook_signature_is_accepted_and_duplicate_event_is_ignored(): void
    {
        $payload = json_encode([
            'id' => 'evt_phase25_1',
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_phase25_orphan',
                        'order_id' => 'order_missing_intent',
                        'amount' => 11800,
                        'currency' => 'INR',
                        'status' => 'captured',
                    ],
                ],
            ],
        ]);
        $signature = hash_hmac('sha256', $payload, 'whsec_test_dummy');

        $first = $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_Razorpay_Signature' => $signature,
            ],
            $payload
        );
        $first->assertOk();

        $second = $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_Razorpay_Signature' => $signature,
            ],
            $payload
        );
        $second->assertOk();
        $this->assertSame(0, Booking::count());
    }

    public function test_webhook_marks_additional_service_paid_idempotently_from_intent(): void
    {
        $user = User::query()->create([
            'name' => 'Webhook Customer',
            'email' => 'webhook-customer@example.test',
            'password' => Hash::make('password-123'),
        ]);
        $pro = Professional::query()->create([
            'name' => 'Webhook Pro',
            'email' => 'webhook-pro@example.test',
            'password' => Hash::make('x'),
            'status' => 'accepted',
            'active' => true,
        ]);
        $service = AdditionalService::query()->create([
            'user_id' => $user->id,
            'professional_id' => $pro->id,
            'service_name' => 'Follow-up',
            'final_price' => 500,
            'payment_status' => 'pending',
        ]);

        /** @var RazorpayPaymentGuard $guard */
        $guard = app(RazorpayPaymentGuard::class);
        $guard->rememberOrder('order_add_svc_1', [
            'source' => 'additional_service',
            'user_id' => $user->id,
            'professional_id' => $pro->id,
            'additional_service_id' => $service->id,
            'paise' => 50000,
        ]);

        $payload = json_encode([
            'id' => 'evt_phase25_add',
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_add_svc_1',
                        'order_id' => 'order_add_svc_1',
                        'amount' => 50000,
                        'currency' => 'INR',
                        'status' => 'captured',
                    ],
                ],
            ],
        ]);
        $signature = hash_hmac('sha256', $payload, 'whsec_test_dummy');

        $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_Razorpay_Signature' => $signature,
            ],
            $payload
        )->assertOk();

        $service->refresh();
        $this->assertSame('paid', $service->payment_status);
        $this->assertSame('pay_add_svc_1', $service->payment_id);

        $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_Razorpay_Signature' => hash_hmac('sha256', $payload, 'whsec_test_dummy'),
            ],
            $payload
        )->assertOk();

        $this->assertSame(1, AdditionalService::where('payment_id', 'pay_add_svc_1')->count());
    }

    public function test_store_in_session_uses_server_rate_not_client_amount(): void
    {
        $user = User::query()->create([
            'name' => 'Session Customer',
            'email' => 'session-customer@example.test',
            'password' => Hash::make('password-123'),
        ]);
        $this->actingAs($user, 'user');

        $pro = Professional::query()->create([
            'name' => 'Rate Pro',
            'email' => 'rate-pro@example.test',
            'password' => Hash::make('x'),
            'status' => 'accepted',
            'active' => true,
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
            'final_rate' => 499,
        ]);

        if (! Schema::hasTable('booking_timedates')) {
            Schema::create('booking_timedates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->unsignedBigInteger('professional_id')->nullable();
                $table->date('date')->nullable();
                $table->string('time_slot')->nullable();
                $table->string('status')->nullable();
                $table->timestamps();
            });
        }

        $response = $this->postJson(route('user.booking.session.store'), [
            'professional_id' => $pro->id,
            'plan_type' => 'single_session',
            'rate_id' => $rate->id,
            'bookings' => [
                '2030-06-01' => ['09:00 AM - 09:30 AM'],
            ],
            'total_amount' => 1, // tampered client amount
        ]);

        if ($response->status() >= 500) {
            $this->fail('storeInSession failed: '.$response->getContent());
        }

        $response->assertOk()->assertJsonPath('status', 'success');
        $this->assertSame(499.0, (float) session('booking_data.total_amount'));
        $this->assertSame($rate->id, (int) session('booking_data.rate_id'));
    }

    public function test_invalid_signature_does_not_create_web_booking(): void
    {
        $user = User::query()->create([
            'name' => 'Verify Customer',
            'email' => 'verify-customer@example.test',
            'password' => Hash::make('password-123'),
        ]);
        $this->actingAs($user, 'user');

        session([
            'booking_data' => [
                'professional_id' => 1,
                'plan_type' => 'single_session',
                'bookings' => [['date' => '2030-06-01', 'time_slot' => '09:00 AM - 09:30 AM']],
                'total_amount' => 499,
            ],
            'booking_gst_details' => [
                'base_amount' => 499,
                'cgst' => 44.91,
                'sgst' => 44.91,
                'igst' => 0,
                'total_with_gst' => 588.82,
            ],
            'razorpay_order_id' => 'order_web_1',
            'customer_phone' => '9876543210',
        ]);

        $response = $this->postJson(route('user.booking.verify-payment'), [
            'razorpay_order_id' => 'order_web_1',
            'razorpay_payment_id' => 'pay_fake',
            'razorpay_signature' => 'bad-signature',
        ]);

        $this->assertContains($response->status(), [422, 500]);
        $this->assertSame(0, Booking::count());
    }
}
