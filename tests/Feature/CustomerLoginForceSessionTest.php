<?php

namespace Tests\Feature;

use App\Models\ActiveSession;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class CustomerLoginForceSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);

        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('active_sessions');
        Schema::dropIfExists('customer_profiles');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->boolean('registration_completed')->default(true);
            $table->timestamp('password_set_at')->nullable();
            $table->timestamps();
        });

        Schema::create('active_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('session_id');
            $table->string('device_info')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('profile_image')->nullable();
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
    }

    public function test_existing_mobile_session_prompts_confirm_then_force_login_clears_tokens(): void
    {
        $user = User::query()->create([
            'name' => 'Force Login QA',
            'email' => 'force.login@example.test',
            'password' => 'password-123',
            'registration_completed' => true,
            'password_set_at' => now(),
        ]);

        $token = $user->createToken('mobile-qa');
        ActiveSession::query()->create([
            'user_id' => $user->id,
            'session_id' => 'sanctum:'.$token->accessToken->id,
            'device_info' => 'YuktiOne Mobile',
            'ip_address' => '127.0.0.1',
            'last_active_at' => now(),
        ]);

        $this->postJson(route('login.submit'), [
            'email' => 'force.login@example.test',
            'password' => 'password-123',
            'terms_accepted' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'confirm_logout');

        $this->assertSame(1, ActiveSession::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, PersonalAccessToken::query()->count());

        $this->postJson(route('force.login'), [
            'email' => 'force.login@example.test',
            'password' => 'password-123',
            'terms_accepted' => '1',
            'force_login' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertAuthenticated('user');
        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertSame(
            1,
            ActiveSession::query()->where('user_id', $user->id)->count(),
            'Force login should leave only the new website session'
        );
        $this->assertFalse(
            ActiveSession::query()
                ->where('user_id', $user->id)
                ->where('session_id', 'like', 'sanctum:%')
                ->exists()
        );
    }

    public function test_case_insensitive_email_login_succeeds(): void
    {
        User::query()->create([
            'name' => 'Case Login',
            'email' => 'case.login@example.test',
            'password' => 'password-123',
            'registration_completed' => true,
            'password_set_at' => now(),
        ]);

        $this->postJson(route('login.submit'), [
            'email' => 'CASE.LOGIN@example.test',
            'password' => 'password-123',
            'terms_accepted' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }
}
