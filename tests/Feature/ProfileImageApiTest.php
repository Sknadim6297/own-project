<?php

namespace Tests\Feature;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileImageApiTest extends TestCase
{
    private string $uploadDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureApiActiveSession::class);
        $this->uploadDir = public_path('uploads/profiles');
        File::ensureDirectoryExists($this->uploadDir);
        $this->storage();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->uploadDir.DIRECTORY_SEPARATOR.'*_phase4test.*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function test_authenticated_customer_can_upload_profile_image(): void
    {
        $user = $this->member('img-owner@example.com');
        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->image('avatar.jpg', 120, 120);

        $response = $this->post('/api/v1/profile/image', [
            'profile_image' => $file,
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $path = $response->json('user.customer_profile.profile_image');
        $this->assertIsString($path);
        $this->assertStringStartsWith('uploads/profiles/', $path);
        $this->assertFileExists(public_path($path));
        $this->assertNotNull($response->json('user.customer_profile.profile_image_url'));
    }

    public function test_guest_cannot_upload_profile_image(): void
    {
        $this->post('/api/v1/profile/image', [
            'profile_image' => UploadedFile::fake()->image('x.png'),
        ], ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_non_image_upload_is_rejected(): void
    {
        Sanctum::actingAs($this->member('img-bad@example.com'));

        $this->post('/api/v1/profile/image', [
            'profile_image' => UploadedFile::fake()->create('payload.php', 10, 'application/x-php'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    private function storage(): void
    {
        foreach (['customer_profiles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->boolean('email_verified')->default(true);
            $table->boolean('registration_completed')->default(true);
            $table->string('registration_status')->nullable();
            $table->timestamps();
        });
        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip_code')->nullable();
            $table->string('profile_image')->nullable();
            $table->timestamps();
        });
    }

    private function member(string $email): User
    {
        $user = User::query()->create([
            'name' => 'Image QA',
            'email' => $email,
            'phone' => null,
            'password' => 'password-123',
            'email_verified' => true,
            'registration_completed' => true,
            'registration_status' => 'completed',
        ]);
        CustomerProfile::query()->create([
            'user_id' => $user->id,
            'name' => 'Image QA',
            'email' => $email,
            'phone' => null,
            'address' => '',
            'notes' => '',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'zip_code' => '400001',
            'profile_image' => null,
        ]);

        return $user;
    }
}
