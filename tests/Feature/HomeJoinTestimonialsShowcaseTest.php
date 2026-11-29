<?php

namespace Tests\Feature;

use App\Models\Testimonial;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomeJoinTestimonialsShowcaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureTestimonialsTable();
    }

    public function test_join_as_professional_band_renders_the_mockup_copy_and_cta(): void
    {
        $html = view('frontend.home.partials.professional-showcase')->render();

        $this->assertStringContainsString('yk-pro__strip', $html);
        $this->assertStringContainsString('Join as <span>Professional</span>', $html);
        $this->assertStringContainsString('Join as a Professional', $html);
        $this->assertStringContainsString('Showcase your expertise, reach the right audience and grow your practice with YuktiOne.', $html);
        $this->assertStringContainsString('Create your professional profile', $html);
        $this->assertStringContainsString('Get client bookings and visibility', $html);
        $this->assertStringContainsString('Be part of a trusted expert network', $html);
        $this->assertStringContainsString('professional-ribbon-banner.png', $html);
        $this->assertStringContainsString(route('professional.register'), $html);
        $this->assertStringContainsString(route('professional.login'), $html);
    }

    public function test_testimonials_showcase_renders_database_rows(): void
    {
        Testimonial::query()->create([
            'image' => 'testimonials/ritika.jpg',
            'name' => 'Ritika S.',
            'role' => 'Marketing Professional',
            'description' => 'YuktiOne helped me manage my anxiety and build a healthier routine. I feel more balanced and in control.',
        ]);
        Testimonial::query()->create([
            'image' => 'testimonials/arjun.jpg',
            'name' => 'Arjun M.',
            'role' => 'Product Manager',
            'description' => 'The career counselling session gave me the clarity and confidence to switch to a role I truly enjoy.',
        ]);

        $html = view('frontend.home.partials.testimonials-showcase', [
            'testimonials' => Testimonial::query()->latest()->get(),
        ])->render();

        $this->assertStringContainsString('Testimonials', $html);
        $this->assertStringContainsString('Real stories from our growing community', $html);
        $this->assertStringContainsString('Ritika S.', $html);
        $this->assertStringContainsString('Marketing Professional', $html);
        $this->assertStringContainsString('Arjun M.', $html);
        $this->assertStringContainsString('manage my anxiety', $html);
        $this->assertStringContainsString('career counselling session', $html);
        $this->assertStringNotContainsString('avatar-ritika.jpg', $html);
        $this->assertSame(2, substr_count($html, 'class="yk-voice__stars"'));
    }

    public function test_testimonials_showcase_shows_empty_state_without_hardcoded_stories(): void
    {
        $html = view('frontend.home.partials.testimonials-showcase', [
            'testimonials' => collect(),
        ])->render();

        $this->assertStringContainsString('Client stories will appear here', $html);
        $this->assertStringNotContainsString('Ritika S.', $html);
        $this->assertStringNotContainsString('Neha P.', $html);
        $this->assertStringNotContainsString('avatar-neha.jpg', $html);
    }

    public function test_testimonials_showcase_renders_grid_for_all_database_rows(): void
    {
        Testimonial::query()->create([
            'image' => 'testimonials/legacy.jpg',
            'name' => null,
            'role' => null,
            'description' => 'Less time , more expertise is what we all seek..... Thanks Tazen.',
        ]);
        Testimonial::query()->create([
            'image' => 'testimonials/neha.jpg',
            'name' => 'Neha P.',
            'role' => 'Entrepreneur',
            'description' => 'A simple, trusted platform with great experts and practical tools.',
        ]);

        $published = Testimonial::query()
            ->whereNotNull('description')
            ->where('description', '!=', '')
            ->latest()
            ->get();

        $html = view('frontend.home.partials.testimonials-showcase', [
            'testimonials' => $published,
        ])->render();

        $this->assertCount(2, $published);
        $this->assertStringContainsString('yk-voices__grid', $html);
        $this->assertStringNotContainsString('data-testimonial-carousel', $html);
        $this->assertStringContainsString('Client', $html);
        $this->assertStringContainsString('Community member', $html);
        $this->assertStringContainsString('Neha P.', $html);
        $this->assertStringContainsString('Less time , more expertise', $html);
    }

    public function test_assets_exist_on_disk(): void
    {
        foreach ([
            'frontend/assets/img/professional-ribbon-banner.png',
            'frontend/assets/css/yuktione-join-professional.css',
            'frontend/assets/css/yuktione-join-testimonials.css',
        ] as $path) {
            $this->assertFileExists(public_path($path));
        }
    }

    private function ensureTestimonialsTable(): void
    {
        Schema::dropIfExists('testimonials');
        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('image');
            $table->string('name', 120)->nullable();
            $table->string('role', 160)->nullable();
            $table->text('description');
            $table->timestamps();
        });
    }
}
