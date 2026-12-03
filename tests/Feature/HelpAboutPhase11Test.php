<?php

namespace Tests\Feature;

use App\Models\ContactForm;
use App\Models\Help;
use App\Models\Service;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HelpAboutPhase11Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('helps', function (Blueprint $table) {
            $table->id();
            $table->string('category')->nullable();
            $table->string('question')->nullable();
            $table->text('answer')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('contact_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('message')->nullable();
            $table->string('verification_answer')->nullable();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('status')->default('active');
            $table->unsignedInteger('display_order')->default(0);
            $table->string('image')->nullable();
            $table->timestamps();
        });

        Schema::create('about_us', function (Blueprint $table) {
            $table->id();
            $table->string('image')->nullable();
            $table->timestamps();
        });

        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->string('status')->default('accepted');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function test_help_page_is_whatsapp_and_form_without_faq_list(): void
    {
        Help::query()->create([
            'category' => 'Account',
            'question' => 'How do I reset my password?',
            'answer' => 'Use forgot password.',
            'status' => 'active',
        ]);

        $this->get(route('help.index'))
            ->assertOk()
            ->assertSee('Need help?')
            ->assertSee('Chat on WhatsApp')
            ->assertSee('Send a message')
            ->assertSee('name="name_contact"', false)
            ->assertSee(route('faq.index'), false)
            ->assertDontSee('How do I reset my password?')
            ->assertDontSee('All FAQs');
    }

    public function test_faq_page_lists_help_articles_and_footer_renames_help(): void
    {
        Help::query()->create([
            'category' => 'Account',
            'question' => 'How do I reset my password?',
            'answer' => 'Use forgot password.',
            'status' => 'active',
        ]);

        $this->get(route('faq.index'))
            ->assertOk()
            ->assertSee('Frequently asked questions')
            ->assertSee('How do I reset my password?')
            ->assertSee('All FAQs');

        $footer = view('frontend.sections.footer')->render();
        $this->assertStringContainsString('>FAQ</a>', $footer);
        $this->assertStringContainsString('Need Help', $footer);
        $this->assertStringContainsString(route('faq.index'), $footer);
        $this->assertStringContainsString(route('help.index'), $footer);
    }

    public function test_legacy_help_query_redirects_to_faq(): void
    {
        $this->get(route('help.index', ['category' => 'Account']))
            ->assertRedirect(route('faq.index', ['category' => 'Account']));
    }

    public function test_help_form_persists_through_existing_contact_endpoint(): void
    {
        $this->from(route('help.index'))
            ->post(route('contact.store'), [
                'name_contact' => 'Phase Eleven',
                'email_contact' => 'help-phase11@example.test',
                'phone_contact' => '9876543210',
                'subject_contact' => 'Help request',
                'message_contact' => 'I need assistance with a booking.',
                'verify_contact' => '4',
            ])
            ->assertRedirect(route('help.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('contact_forms', [
            'name' => 'Phase Eleven',
            'email' => 'help-phase11@example.test',
            'phone' => '9876543210',
        ]);
        $this->assertSame(1, ContactForm::query()->count());
    }

    public function test_about_page_removes_faq_and_ready_next_step(): void
    {
        Service::query()->create([
            'name' => 'Career Counselling',
            'slug' => 'career-counselling',
            'status' => 'active',
            'display_order' => 1,
        ]);

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Our Expertise')
            ->assertSee('View tools')
            ->assertDontSee('Ready to Take the Next Step?')
            ->assertDontSee('Frequently Asked Questions')
            ->assertDontSee('Are you a professional?');
    }

    public function test_service_category_page_omits_testimonials_and_professional_cta(): void
    {
        $source = file_get_contents(resource_path('views/frontend/sections/service.blade.php'));

        $this->assertStringNotContainsString('What clients say', $source);
        $this->assertStringNotContainsString('Are you a professional?', $source);
        $this->assertStringNotContainsString('Start onboarding', $source);
    }

    public function test_business_consulting_aliases_to_career_counselling(): void
    {
        $this->assertSame(
            'career-counselling',
            \App\Services\CategoryCatalog::SLUG_ALIASES['business-consulting']
        );
    }
}
