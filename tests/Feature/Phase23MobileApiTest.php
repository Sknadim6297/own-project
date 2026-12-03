<?php

namespace Tests\Feature;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\BookingTimedate;
use App\Models\McqAnswer;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Models\Service;
use App\Models\ServiceMCQ;
use App\Models\User;
use App\Services\Mobile\ExpertBookingCatalog;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase23MobileApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureApiActiveSession::class);
        $this->storage();
        Carbon::setTestNow(Carbon::parse('2026-12-03 08:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_phase23_customer_routes_reject_guests(): void
    {
        $this->getJson('/api/v1/additional-services')->assertUnauthorized();
        $this->getJson('/api/v1/booking-chats')->assertUnauthorized();
        $this->getJson('/api/v1/bookings/1/saved-answers')->assertUnauthorized();
        $this->postJson('/api/v1/bookings/1/reschedule', [])->assertUnauthorized();
    }

    public function test_additional_service_list_is_limited_to_the_signed_in_customer(): void
    {
        $owner = $this->customer('owner@example.test');
        $other = $this->customer('other@example.test');
        $professional = Professional::create(['name' => 'Demo Expert', 'email' => 'expert@example.test']);
        AdditionalService::create($this->serviceRow($owner->id, $professional->id, 'Own request'));
        AdditionalService::create($this->serviceRow($other->id, $professional->id, 'Other request'));

        Sanctum::actingAs($owner);
        $response = $this->getJson('/api/v1/additional-services');
        $response->assertOk();
        $names = collect($response->json('services'))->pluck('service_name')->all();
        $this->assertSame(['Own request'], $names);

        $foreignId = AdditionalService::where('user_id', $other->id)->value('id');
        $this->getJson('/api/v1/additional-services/'.$foreignId)->assertNotFound();
    }

    public function test_paid_additional_service_does_not_open_another_payment_order(): void
    {
        $owner = $this->customer('payer@example.test');
        $professional = Professional::create(['name' => 'Demo Expert', 'email' => 'expert2@example.test']);
        $row = AdditionalService::create($this->serviceRow($owner->id, $professional->id, 'Paid request', 'paid'));

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/additional-services/'.$row->id.'/payment-order')
            ->assertStatus(400)
            ->assertJsonPath('message', 'This service has already been paid for.');
        $this->assertSame('paid', $row->fresh()->payment_status);
    }

    public function test_booking_chat_rejects_another_customer_and_blank_messages(): void
    {
        $owner = $this->customer('chat-owner@example.test');
        $other = $this->customer('chat-other@example.test');
        $professional = Professional::create(['name' => 'Chat Expert', 'email' => 'chat-expert@example.test']);
        $booking = Booking::create([
            'user_id' => $owner->id,
            'professional_id' => $professional->id,
            'service_name' => 'Investments',
            'status' => 'confirmed',
        ]);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/booking-chats/'.$booking->id)->assertForbidden();
        $this->postJson('/api/v1/booking-chats/'.$booking->id, ['message' => 'hello'])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/booking-chats/'.$booking->id, ['message' => '   '])->assertStatus(422);
        $this->postJson('/api/v1/booking-chats/'.$booking->id, ['message' => 'See you at the session.'])->assertOk();

        $this->assertSame(1, BookingChat::where('booking_id', $booking->id)->where('sender_type', 'customer')->count());
        $this->assertSame($owner->id, (int) BookingChat::where('sender_type', 'customer')->value('sender_id'));

        $messages = $this->getJson('/api/v1/booking-chats/'.$booking->id)->assertOk()->json('messages');
        $this->assertTrue(collect($messages)->contains(fn ($row) => $row['sender_type'] === 'customer' && $row['message'] === 'See you at the session.'));
    }

    public function test_mcq_resubmit_updates_the_same_answer_row(): void
    {
        $owner = $this->customer('mcq@example.test');
        $other = $this->customer('mcq-other@example.test');
        $professional = Professional::create(['name' => 'MCQ Expert', 'email' => 'mcq-expert@example.test']);
        $service = Service::create(['name' => 'Investments']);
        ProfessionalService::create([
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'service_name' => 'Investments',
        ]);
        $question = ServiceMCQ::create([
            'service_id' => $service->id,
            'question' => 'What is your goal?',
            'question_type' => 'mcq',
            'options' => ['Growth', 'Income'],
            'has_other_option' => false,
        ]);
        $booking = Booking::create([
            'user_id' => $owner->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'status' => 'confirmed',
        ]);

        Sanctum::actingAs($other);
        $this->postJson('/api/v1/bookings/'.$booking->id.'/answers', [
            'answers' => [['mcq_id' => $question->id, 'answer' => 'Growth']],
        ])->assertNotFound();

        Sanctum::actingAs($owner);
        $payload = ['answers' => [['mcq_id' => $question->id, 'answer' => 'Growth']]];
        $this->postJson('/api/v1/bookings/'.$booking->id.'/answers', $payload)->assertOk();
        $this->postJson('/api/v1/bookings/'.$booking->id.'/answers', [
            'answers' => [['mcq_id' => $question->id, 'answer' => 'Income']],
        ])->assertOk();

        $this->assertSame(1, McqAnswer::count());
        $saved = McqAnswer::first();
        $this->assertSame('Income', $saved->selected_answer);
        $this->assertSame('What is your goal?', $saved->question);
        $this->assertSame($booking->id, (int) $saved->booking_id);

        $history = $this->getJson('/api/v1/bookings/'.$booking->id.'/saved-answers')->assertOk()->json('answers');
        $this->assertSame('Income', $history[0]['selected_answer']);
    }

    public function test_reschedule_moves_the_upcoming_session_and_counts_the_attempt(): void
    {
        $owner = $this->customer('move@example.test');
        $professional = Professional::create(['name' => 'Schedule Expert', 'email' => 'schedule@example.test']);
        $booking = Booking::create([
            'user_id' => $owner->id,
            'professional_id' => $professional->id,
            'status' => 'confirmed',
            'reschedule_count' => 0,
            'max_reschedules_allowed' => 2,
        ]);
        $slot = BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => '2026-12-10',
            'time_slot' => '09:00 AM to 10:00 AM',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/bookings/'.$booking->id.'/reschedule', [
            'new_date' => '2026-12-12',
            'new_time_slot' => '11:00 AM to 12:00 PM',
            'reschedule_reason' => 'Travel day',
        ])->assertOk();

        $this->assertSame('2026-12-12', substr((string) $slot->fresh()->date, 0, 10));
        $this->assertSame('11:00 AM to 12:00 PM', $slot->fresh()->time_slot);
        $this->assertSame(1, (int) $booking->fresh()->reschedule_count);
        $this->assertSame(1, BookingTimedate::where('booking_id', $booking->id)->count());
    }

    public function test_cancel_releases_only_upcoming_sessions_on_the_same_booking(): void
    {
        $owner = $this->customer('cancel@example.test');
        $professional = Professional::create(['name' => 'Cancel Expert', 'email' => 'cancel-expert@example.test']);
        $booking = Booking::create([
            'user_id' => $owner->id,
            'professional_id' => $professional->id,
            'status' => 'confirmed',
            'service_name' => 'Series',
        ]);
        $past = BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => '2026-12-01',
            'time_slot' => '09:00 AM to 10:00 AM',
            'status' => 'completed',
        ]);
        $upcoming = BookingTimedate::create([
            'booking_id' => $booking->id,
            'date' => '2026-12-20',
            'time_slot' => '11:00 AM to 12:00 PM',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/bookings/'.$booking->id.'/cancel', ['reason' => 'Plans changed'])
            ->assertOk()
            ->assertJsonPath('released_slots', 1);

        $this->assertSame(1, Booking::count());
        $this->assertSame(2, BookingTimedate::where('booking_id', $booking->id)->count());
        $this->assertSame('completed', $past->fresh()->status);
        $this->assertSame('cancelled', $upcoming->fresh()->status);
    }

    public function test_series_selection_rejects_the_wrong_number_of_dates(): void
    {
        $rate = new Rate;
        $rate->num_sessions = 4;

        $this->expectException(ValidationException::class);
        app(ExpertBookingCatalog::class)->validatePicks(1, $rate, [
            ['date' => '2026-12-10', 'time_slot' => '09:00 AM to 10:00 AM'],
        ]);
    }

    private function customer(string $email): User
    {
        return User::create([
            'name' => 'QA Customer',
            'email' => $email,
            'password' => 'secret-secret',
        ]);
    }

    private function serviceRow(int $userId, int $professionalId, string $name, string $payment = 'pending'): array
    {
        return [
            'user_id' => $userId,
            'professional_id' => $professionalId,
            'service_name' => $name,
            'reason' => 'Follow-up notes',
            'base_price' => 1000,
            'total_price' => 1180,
            'negotiation_status' => 'none',
            'user_status' => 'pending',
            'admin_status' => 'pending',
            'professional_status' => 'pending',
            'consulting_status' => 'pending',
            'payment_status' => $payment,
            'price_modified_by_admin' => false,
        ];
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
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->decimal('service_request_offset', 8, 2)->nullable();
            $table->timestamps();
        });
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->timestamps();
        });
        Schema::create('professional_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('service_name')->nullable();
            $table->timestamps();
        });
        Schema::create('service_m_c_q_s', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_id');
            $table->text('question');
            $table->string('question_type')->default('mcq');
            $table->json('options')->nullable();
            $table->boolean('has_other_option')->default(false);
            $table->timestamps();
        });
        Schema::create('user_mcq_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('service_id');
            $table->unsignedBigInteger('service_mcq_id');
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->text('question');
            $table->text('selected_answer');
            $table->text('other_answer')->nullable();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('service_name')->nullable();
            $table->string('status')->nullable();
            $table->integer('reschedule_count')->default(0);
            $table->date('original_date')->nullable();
            $table->string('original_time_slot')->nullable();
            $table->string('reschedule_reason')->nullable();
            $table->timestamp('reschedule_requested_at')->nullable();
            $table->timestamp('reschedule_approved_at')->nullable();
            $table->integer('max_reschedules_allowed')->default(2);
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
        Schema::create('booking_chats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('sender_id');
            $table->string('sender_type');
            $table->text('message')->nullable();
            $table->string('attachment')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_system_message')->default(false);
            $table->timestamps();
        });
        Schema::create('additional_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->string('service_name')->nullable();
            $table->text('reason')->nullable();
            $table->decimal('base_price', 10, 2)->nullable();
            $table->decimal('total_price', 10, 2)->nullable();
            $table->decimal('user_negotiated_price', 10, 2)->nullable();
            $table->text('user_negotiation_reason')->nullable();
            $table->string('negotiation_status')->nullable();
            $table->decimal('admin_final_negotiated_price', 10, 2)->nullable();
            $table->text('admin_negotiation_response')->nullable();
            $table->decimal('modified_base_price', 10, 2)->nullable();
            $table->boolean('price_modified_by_admin')->default(false);
            $table->string('user_status')->nullable();
            $table->string('admin_status')->nullable();
            $table->string('professional_status')->nullable();
            $table->string('consulting_status')->nullable();
            $table->string('payment_status')->nullable();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->date('delivery_date')->nullable();
            $table->timestamps();
        });
    }
}
