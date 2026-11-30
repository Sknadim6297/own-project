<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1 security: HTTP shortcuts that ran migrate/seed must stay gone.
 * Use CLI instead: php artisan migrate / db:seed.
 */
class DangerousOperationalRoutesRemovedTest extends TestCase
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
            $table->timestamp('password_set_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('profile_image')->nullable();
        });
    }

    public function test_guest_cannot_hit_removed_plans_seeder_http_shortcut(): void
    {
        Artisan::shouldReceive('call')->never();

        $this->get('/run-plans-seeder')
            ->assertNotFound()
            ->assertDontSee('Plans Seeder ran', false);
    }

    public function test_guest_cannot_hit_removed_admin_migrate_seed_http_shortcut(): void
    {
        Artisan::shouldReceive('call')->never();

        $this->get('/admin/run-migrate-seed')
            ->assertNotFound()
            ->assertDontSee('Migration and Seeder executed', false);
    }

    public function test_customer_cannot_hit_removed_plans_seeder_http_shortcut(): void
    {
        Artisan::shouldReceive('call')->never();

        $customer = User::query()->create([
            'name' => 'Security Customer',
            'email' => 'ops-route-customer@example.test',
            'password' => 'password-123',
            'registration_completed' => true,
            'password_set_at' => now(),
        ]);

        $this->actingAs($customer, 'user')
            ->get('/run-plans-seeder')
            ->assertNotFound()
            ->assertDontSee('Plans Seeder ran', false);
    }

    public function test_customer_cannot_hit_removed_admin_migrate_seed_http_shortcut(): void
    {
        Artisan::shouldReceive('call')->never();

        $customer = User::query()->create([
            'name' => 'Security Customer Two',
            'email' => 'ops-route-customer-2@example.test',
            'password' => 'password-123',
            'registration_completed' => true,
            'password_set_at' => now(),
        ]);

        $this->actingAs($customer, 'user')
            ->get('/admin/run-migrate-seed')
            ->assertNotFound()
            ->assertDontSee('Migration and Seeder executed', false);
    }

    public function test_post_variants_of_removed_operational_routes_do_not_run_artisan(): void
    {
        Artisan::shouldReceive('call')->never();

        // Web fallback is GET/HEAD only, so unknown POST paths return 405 — not a seeder.
        $this->post('/run-plans-seeder')->assertStatus(405);
        $this->post('/admin/run-migrate-seed')->assertStatus(405);
    }
}
