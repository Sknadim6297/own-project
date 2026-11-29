<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminLoginRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('admins');
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('admin');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_admin_login_ignores_non_admin_intended_url_and_shows_errors(): void
    {
        Admin::query()->create([
            'name' => 'Super',
            'email' => 'admin-redirect@example.com',
            'password' => Hash::make('secret-pass'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->withSession(['url.intended' => url('/login')])
            ->post(route('admin.store'), [
                'email' => 'admin-redirect@example.com',
                'password' => 'secret-pass',
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->from(route('admin.login'))
            ->post(route('admin.store'), [
                'email' => 'admin-redirect@example.com',
                'password' => 'wrong',
            ])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('email');

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Sign In');
    }
}
