<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JoinUsPhase12Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->boolean('registration_completed')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('profile_image')->nullable();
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

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('status')->default('active');
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });
    }

    public function test_footer_join_us_opens_professional_register(): void
    {
        $html = view('frontend.sections.footer')->render();

        $this->assertStringContainsString('Join Us as professional', $html);
        $this->assertStringContainsString(route('professional.register'), $html);
        $this->assertStringNotContainsString(
            'href="'.route('professional.login').'">Join Us as professional',
            $html
        );
    }

    public function test_logged_in_customer_on_register_sees_already_logged_in_and_professional_cta(): void
    {
        $customer = $this->customer('join-register@example.test');

        $this->actingAs($customer, 'user')
            ->get(route('register'))
            ->assertOk()
            ->assertSee('You are already logged in')
            ->assertSee('Join as a Professional')
            ->assertSee(route('professional.register'), false)
            ->assertSee(route('user.dashboard'), false)
            ->assertDontSee('Register as a Customer', false);
    }

    public function test_logged_in_customer_on_login_sees_already_logged_in(): void
    {
        $customer = $this->customer('join-login@example.test');

        $this->actingAs($customer, 'user')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('You are already logged in')
            ->assertSee('Join as a Professional');
    }

    public function test_logged_in_customer_can_open_professional_register(): void
    {
        $this->ensureService();
        $customer = $this->customer('join-pro@example.test');

        $this->actingAs($customer, 'user')
            ->get(route('professional.register'))
            ->assertOk()
            ->assertSee('Professional Registration', false)
            ->assertSee('Create your account')
            ->assertSee('Verify your email');
    }

    public function test_logged_in_customer_on_professional_login_sees_already_logged_in_with_join_cta(): void
    {
        $customer = $this->customer('join-pro-login@example.test');

        $this->actingAs($customer, 'user')
            ->get(route('professional.login'))
            ->assertOk()
            ->assertSee('You are already logged in')
            ->assertSee(route('professional.register'), false)
            ->assertDontSee('Sign In', false);
    }

    public function test_guest_register_still_offers_customer_and_professional_paths(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Register as a Customer', false)
            ->assertSee('Register as a Professional', false)
            ->assertSee(route('professional.register'), false);
    }

    private function customer(string $email): User
    {
        return User::query()->create([
            'name' => 'Join Us Customer',
            'email' => $email,
            'password' => 'password-123',
            'registration_completed' => true,
        ]);
    }

    private function ensureService(): void
    {
        if (Service::query()->exists()) {
            return;
        }

        Service::query()->create([
            'name' => 'Career Counselling',
            'slug' => 'career-counselling',
            'status' => 'active',
            'display_order' => 1,
        ]);
    }
}
