<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\OtpVerification;
use App\Models\Professional;
use App\Models\Profile;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiV1ProfessionalAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureApiActiveSession::class,
        ]);

        Storage::fake('public');
        $this->createSchema();
    }

    public function test_professional_registration_requires_verified_otp_and_stays_pending(): void
    {
        $email = 'new-pro@example.test';
        $otp = '123456';

        OtpVerification::create([
            'email' => $email,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(10),
            'verified_at' => now(),
        ]);

        $payload = [
            'first_name' => 'Pro',
            'last_name' => 'User',
            'email' => $email,
            'password' => 'secret1',
            'password_confirmation' => 'secret1',
            'phone' => '9999888877',
            'specialization' => 'Finance',
            'experience' => '2-4',
            'address' => 'Test Address',
            'education' => 'MBA',
            'id_proof_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
            'qualification_document' => UploadedFile::fake()->create('qual.pdf', 100, 'application/pdf'),
        ];

        $response = $this->postJson('/api/v1/professional/auth/register', $payload);

        $response->assertCreated()
            ->assertJsonPath('application_status', 'pending')
            ->assertJsonPath('professional.status', 'pending')
            ->assertJsonStructure(['token']);

        $this->assertDatabaseHas('professionals', [
            'email' => $email,
            'status' => 'pending',
        ]);

        $professional = Professional::where('email', $email)->first();
        $this->assertNotNull($professional);
        $this->assertTrue(Hash::check('secret1', $professional->password));
        $this->assertDatabaseHas('profiles', ['professional_id' => $professional->id]);
    }

    public function test_professional_login_issues_token(): void
    {
        $professional = Professional::create([
            'name' => 'Accepted Pro',
            'email' => 'accepted@example.test',
            'phone' => '1111111111',
            'password' => Hash::make('secret1'),
            'status' => 'accepted',
            'active' => true,
        ]);

        Profile::create([
            'professional_id' => $professional->id,
            'name' => $professional->name,
            'email' => $professional->email,
            'phone' => $professional->phone,
            'specialization' => 'Finance',
            'experience' => '2-4',
        ]);

        $response = $this->postJson('/api/v1/professional/auth/login', [
            'email' => 'accepted@example.test',
            'password' => 'secret1',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure(['token']);
    }

    public function test_customer_token_cannot_access_professional_endpoints(): void
    {
        $user = User::create([
            'name' => 'Customer',
            'email' => 'customer@example.test',
            'password' => Hash::make('secret1'),
            'registration_completed' => true,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/professional/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'This endpoint requires a professional account token.');
    }

    public function test_professional_token_cannot_access_customer_endpoints(): void
    {
        $professional = Professional::create([
            'name' => 'Pro',
            'email' => 'pro@example.test',
            'phone' => '2222222222',
            'password' => Hash::make('secret1'),
            'status' => 'pending',
            'active' => true,
        ]);

        Sanctum::actingAs($professional, ['professional']);

        $this->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'This endpoint requires a customer account token.');
    }

    public function test_professional_cannot_view_another_professionals_appointment(): void
    {
        $proA = $this->acceptedProfessional('pro-a@example.test');
        $proB = $this->acceptedProfessional('pro-b@example.test');

        $bookingForB = Booking::create([
            'user_id' => 1,
            'professional_id' => $proB->id,
            'service_name' => 'Counselling',
            'customer_name' => 'Client',
            'booking_date' => now()->toDateString(),
        ]);

        Sanctum::actingAs($proA, ['professional']);

        $this->getJson('/api/v1/professional/appointments/'.$bookingForB->id)
            ->assertNotFound();
    }

    public function test_send_otp_rejects_taken_professional_email(): void
    {
        Professional::create([
            'name' => 'Existing',
            'email' => 'taken@example.test',
            'password' => Hash::make('secret1'),
            'status' => 'accepted',
            'active' => true,
        ]);

        $this->postJson('/api/v1/professional/auth/register/send-otp', [
            'email' => 'taken@example.test',
        ])->assertStatus(422);
    }

    public function test_verify_otp_uses_otp_service(): void
    {
        $email = 'verify@example.test';
        app(OtpService::class)->generate($email);
        $record = OtpVerification::where('email', $email)->latest('id')->first();

        $this->postJson('/api/v1/professional/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $record->otp,
        ])->assertOk()
            ->assertJsonPath('status', 'success');
    }

    private function acceptedProfessional(string $email): Professional
    {
        $professional = Professional::create([
            'name' => 'Pro '.strtok($email, '@'),
            'email' => $email,
            'phone' => '3333333333',
            'password' => Hash::make('secret1'),
            'status' => 'accepted',
            'active' => true,
        ]);

        Profile::create([
            'professional_id' => $professional->id,
            'name' => $professional->name,
            'email' => $professional->email,
            'phone' => $professional->phone,
            'specialization' => 'Finance',
            'experience' => '2-4',
        ]);

        return $professional;
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('booking_timedates');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('otp_verifications');
        Schema::dropIfExists('profiles');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('professionals');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->boolean('registration_completed')->default(true);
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
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->default('pending');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('specialization')->nullable();
            $table->string('experience')->nullable();
            $table->decimal('starting_price', 10, 2)->nullable();
            $table->string('address')->nullable();
            $table->string('gst_number')->nullable();
            $table->string('gst_address')->nullable();
            $table->string('state_code')->nullable();
            $table->string('state_name')->nullable();
            $table->string('gst_certificate')->nullable();
            $table->string('education')->nullable();
            $table->string('education2')->nullable();
            $table->text('comments')->nullable();
            $table->string('qualification_document')->nullable();
            $table->string('id_proof_document')->nullable();
            $table->string('photo')->nullable();
            $table->text('gallery')->nullable();
            $table->timestamps();
        });

        Schema::create('otp_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('otp');
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('service_name')->nullable();
            $table->string('customer_name')->nullable();
            $table->date('booking_date')->nullable();
            $table->timestamps();
        });

        Schema::create('booking_timedates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->date('date')->nullable();
            $table->string('time_slot')->nullable();
            $table->string('status')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }
}