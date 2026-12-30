<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\YuktiOneSetting;
use App\Services\CategoryEnquiryWhatsApp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CategoryHubWhatsAppSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('yuktione_settings')) {
            Schema::create('yuktione_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 120)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_categories_page_uses_database_whatsapp_number(): void
    {
        YuktiOneSetting::putValue(CategoryEnquiryWhatsApp::SETTING_NUMBER, '919999999999');
        YuktiOneSetting::putValue(
            CategoryEnquiryWhatsApp::SETTING_MESSAGE,
            'Hi, I am interested in %s at YuktiOne.'
        );

        $url = app(CategoryEnquiryWhatsApp::class)->urlForCategory('Test Category');

        $this->assertStringContainsString('wa.me/919999999999', $url);
        $this->assertStringContainsString(rawurlencode('Test Category'), $url);

        $response = $this->get(route('categories.index'));
        $response->assertOk();
        $response->assertSee('wa.me/919999999999', false);
        $response->assertSee('Chat on WhatsApp', false);
    }

    public function test_admin_can_update_whatsapp_settings(): void
    {
        $admin = $this->actingAsAdmin();
        $this->actingAs($admin, 'admin');

        $this->put(route('admin.category-hub.settings.update'), [
            'whatsapp_number' => '+91 88888 77777',
            'whatsapp_message' => 'Hello from %s please help',
        ])
            ->assertRedirect(route('admin.category-hub.settings.edit'))
            ->assertSessionHas('success', 'All Categories WhatsApp settings saved.');

        $this->assertSame('918888877777', app(CategoryEnquiryWhatsApp::class)->waMeNumber());
        $this->assertSame('Hello from %s please help', app(CategoryEnquiryWhatsApp::class)->messageTemplate());
    }

    private function actingAsAdmin(): Admin
    {
        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->nullable();
                $table->boolean('is_active')->default(true);
                $table->rememberToken();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        return Admin::query()->create([
            'name' => 'WA Admin',
            'email' => 'wa-settings@example.test',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
        ]);
    }
}