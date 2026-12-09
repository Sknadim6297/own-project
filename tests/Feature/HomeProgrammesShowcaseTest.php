<?php

namespace Tests\Feature;

use App\Models\AllEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomeProgrammesShowcaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('all_events');
        Schema::create('all_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id')->nullable();
            $table->string('card_image')->nullable();
            $table->date('date')->nullable();
            $table->time('time')->nullable();
            $table->string('mini_heading')->nullable();
            $table->string('heading')->nullable();
            $table->text('short_description')->nullable();
            $table->decimal('starting_fees', 10, 2)->nullable();
            $table->string('status')->nullable();
            $table->boolean('show_on_homepage')->default(false);
            $table->string('created_by_type')->nullable();
            $table->timestamps();
        });
    }

    public function test_programmes_showcase_renders_database_rows(): void
    {
        AllEvent::query()->create([
            'heading' => 'Manage Anxiety & Build Calm',
            'mini_heading' => '4 Lessons',
            'short_description' => 'Calm routines for everyday life.',
            'card_image' => 'allevents/programme-calm.jpg',
            'date' => now()->addWeek()->toDateString(),
            'status' => 'approved',
            'show_on_homepage' => true,
            'created_by_type' => 'admin',
            'starting_fees' => 0,
        ]);
        AllEvent::query()->create([
            'heading' => 'Hidden Draft Programme',
            'mini_heading' => '2 Lessons',
            'short_description' => 'Should stay off the home band.',
            'status' => 'pending',
            'show_on_homepage' => true,
            'created_by_type' => 'admin',
            'starting_fees' => 0,
        ]);

        $published = AllEvent::query()
            ->where('status', 'approved')
            ->where('show_on_homepage', true)
            ->whereNotNull('heading')
            ->where('heading', '!=', '')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->take(6)
            ->get();

        $html = view('frontend.home.partials.programmes-showcase', [
            'showcaseProgrammes' => $published,
        ])->render();

        $this->assertCount(1, $published);
        $this->assertStringContainsString('yk-prog-show', $html);
        $this->assertStringContainsString('Programmes', $html);
        $this->assertStringContainsString('Structured guidance, practical learning and long-term transformation.', $html);
        $this->assertStringContainsString('View All Programmes', $html);
        $this->assertStringContainsString('Manage Anxiety &amp; Build Calm', $html);
        $this->assertStringContainsString('4 Lessons', $html);
        $this->assertStringContainsString('Self-paced', $html);
        $this->assertStringContainsString(route('programmes.show', $published->first()->id), $html);
        $this->assertStringNotContainsString('Hidden Draft Programme', $html);
    }

    public function test_programmes_showcase_shows_empty_state_without_hardcoded_stories(): void
    {
        $html = view('frontend.home.partials.programmes-showcase', [
            'showcaseProgrammes' => collect(),
        ])->render();

        $this->assertStringContainsString('yk-prog-show__empty', $html);
        $this->assertStringNotContainsString('Manage Anxiety', $html);
        $this->assertStringNotContainsString('Career Clarity', $html);
        $this->assertStringNotContainsString('Healthy Habits', $html);
    }

    public function test_programmes_navigation_is_clickable_and_shop_is_coming_soon(): void
    {
        $html = view('frontend.sections.header')->render();

        $this->assertStringContainsString('href="'.route('programmes.index').'"', $html);
        $this->assertStringContainsString('class="yk-navbar__chevron"', $html);
        $this->assertStringContainsString('>Shop</span>', $html);
        $this->assertStringContainsString('data-placeholder-link', $html);
    }

    public function test_programmes_index_falls_back_when_no_approved_programmes_exist(): void
    {
        config(['yuktione.programmes_enabled' => false]);

        $this->get(route('programmes.index'))
            ->assertRedirect(route('gridlisting'));
    }

    public function test_programmes_index_shows_listing_when_an_approved_programme_exists(): void
    {
        config(['yuktione.programmes_enabled' => false]);
        AllEvent::query()->create([
            'heading' => 'Published Programme',
            'status' => 'approved',
            'created_by_type' => 'admin',
        ]);

        $this->get(route('programmes.index'))
            ->assertRedirect(route('event.list'));
    }

    public function test_showcase_images_exist_on_disk(): void
    {
        foreach (['programme-calm.jpg', 'programme-career.jpg', 'programme-habits.jpg'] as $file) {
            $this->assertFileExists(public_path('frontend/assets/img/programmes/'.$file));
        }

        $this->assertFileExists(public_path('frontend/assets/css/yuktione-programmes-showcase.css'));
    }
}
