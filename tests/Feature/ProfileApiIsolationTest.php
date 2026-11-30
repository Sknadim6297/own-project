<?php

namespace Tests\Feature;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileApiIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureApiActiveSession::class);
        $this->storage();
    }

    public function test_profile_get_and_update_are_scoped_to_authenticated_customer(): void
    {
        $alice = $this->member('alice-profile@example.com', 'Alice');
        $bob = $this->member('bob-profile@example.com', 'Bob');

        Sanctum::actingAs($alice);
        $this->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('user.email', 'alice-profile@example.com')
            ->assertJsonPath('user.name', 'Alice');

        $this->putJson('/api/v1/profile', [
            'name' => 'Alice Updated',
            'email' => 'alice-profile@example.com',
            'phone' => '9876543210',
            'address' => 'Line 1',
            'notes' => '',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'zip_code' => '560001',
        ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Alice Updated')
            ->assertJsonPath('user.customer_profile.city', 'Bengaluru');

        Sanctum::actingAs($bob);
        $this->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('user.email', 'bob-profile@example.com')
            ->assertJsonPath('user.name', 'Bob')
            ->assertJsonMissing(['Alice Updated']);

        $this->assertSame('Alice Updated', User::query()->find($alice->id)?->name);
        $this->assertSame('Bob', User::query()->find($bob->id)?->name);
    }

    public function test_guest_cannot_read_or_update_profile(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized();
        $this->putJson('/api/v1/profile', [
            'name' => 'Guest',
            'email' => 'guest@example.com',
            'city' => 'X',
            'state' => 'Y',
            'zip_code' => '1',
        ])->assertUnauthorized();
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

    private function member(string $email, string $name): User
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'phone' => null,
            'password' => 'password-123',
            'email_verified' => true,
            'registration_completed' => true,
            'registration_status' => 'completed',
        ]);
        CustomerProfile::query()->create([
            'user_id' => $user->id,
            'name' => $name,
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
