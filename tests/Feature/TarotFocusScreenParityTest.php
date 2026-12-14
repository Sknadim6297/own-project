<?php

namespace Tests\Feature;

use App\Models\Tool;
use App\Models\User;
use App\Services\TarotDraft;
use App\Services\ToolRegistryRegistrar;
use App\Support\Tarot\TarotCatalog;
use App\Support\Tarot\TarotUi;
use Database\Seeders\TarotCardSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Step 2 — Focus selection screen parity with journey HTML (s1).
 */
class TarotFocusScreenParityTest extends TestCase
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
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('tool_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_category_id')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('module_key');
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('access_type')->default('free');
            $table->string('status')->default('coming_soon');
            $table->unsignedInteger('display_order')->default(0);
            $table->string('route_name')->nullable();
            $table->boolean('is_implemented')->default(false);
            $table->timestamps();
        });
        Schema::create('tarot_cards', function (Blueprint $table) {
            $table->id();
            $table->string('card_id', 40)->unique();
            $table->string('card_name');
            $table->string('arcana', 20);
            $table->string('suit', 20)->nullable();
            $table->string('number', 20)->nullable();
            $table->text('upright_meaning');
            $table->text('reversed_meaning');
            $table->string('upright_keywords')->nullable();
            $table->string('reversed_keywords')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $this->seed(TarotCardSeeder::class);
        app(ToolRegistryRegistrar::class)->register();

        Tool::query()->where('slug', 'tarot-reflection')->update([
            'status' => 'active',
            'is_implemented' => true,
            'route_name' => 'tools.tarot.intro',
        ]);
    }

    public function test_focus_screen_matches_journey_copy_and_six_categories(): void
    {
        $user = User::query()->create([
            'name' => 'Focus Tester',
            'email' => 'tarot-focus@example.com',
            'password' => bcrypt('password'),
        ]);

        // Entry route opens focus directly (no welcome screen).
        $this->actingAs($user, 'user')
            ->get(route('tools.tarot.intro'))
            ->assertRedirect(route('tools.tarot.category'));

        $response = $this->actingAs($user, 'user')->get(route('tools.tarot.category'));
        $response->assertOk()
            ->assertSee('data-yk-tarot-focus', false)
            ->assertSee('yk-tarot--focus', false)
            ->assertSee('yk-tarot__brand', false)
            ->assertSee('Yukti', false)
            ->assertSee('My readings')
            ->assertSee('Step 1 of 4')
            ->assertSee('What would you like clarity on?')
            ->assertSee('Tap one to begin.')
            ->assertSee(TarotUi::focusScreenNote())
            ->assertSee('yk-tarot__fgrid', false)
            ->assertSee('yk-tarot__ft', false)
            ->assertDontSee('data-tarot-continue', false)
            ->assertSee('All 78 cards')
            ->assertDontSee('>Logic<', false)
            ->assertDontSee('Choose one category. Your reading lens will follow this focus.')
            ->assertDontSee('Start a Reading');

        foreach (TarotCatalog::categories() as $key => $meta) {
            $ui = TarotUi::categoryPresentation($key);
            $response->assertSee($meta['label'])
                ->assertSee($ui['blurb'])
                ->assertSee('name="category"', false)
                ->assertSee('value="'.$key.'"', false);
        }

        $css = file_get_contents(public_path('frontend/assets/css/yuktione-tarot.css'));
        $this->assertStringContainsString('.yk-tarot__fgrid', $css);
        $this->assertStringContainsString('.yk-tarot__ft', $css);
        $this->assertStringContainsString('.yk-tarot__brand', $css);
        $this->assertStringContainsString('font: 700 21px "Poppins", sans-serif', $css);
        $this->assertStringContainsString('linear-gradient(180deg, #fff, #fbf6f8)', $css);
        $this->assertStringContainsString('grid-template-columns: repeat(3, minmax(0, 1fr))', $css);
        $this->assertStringContainsString('grid-template-columns: 1fr 1fr', $css);

        $js = file_get_contents(public_path('frontend/assets/js/yuktione-tarot.js'));
        $this->assertStringContainsString('data-tarot-focus-form', $js);
        $this->assertStringContainsString('enhanceFocusForm', $js);
    }

    public function test_tapping_focus_category_stores_and_advances_to_question(): void
    {
        $user = User::query()->create([
            'name' => 'Focus Tap',
            'email' => 'tarot-focus-tap@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.category.store'), [
                'category' => 'love-relationships',
            ])
            ->assertRedirect(route('tools.tarot.question'));

        $draft = session(TarotDraft::KEY);
        $this->assertSame('love-relationships', $draft['category'] ?? null);
    }

    public function test_focus_blurbs_match_journey_html(): void
    {
        $expected = [
            'love-relationships' => 'Connection and emotional clarity',
            'career-work' => 'Direction and work choices',
            'money-finances' => 'Security and money habits',
            'personal-growth' => 'Self-awareness and habits',
            'life-direction' => 'Values and next steps',
            'general-guidance' => 'A broad look at today',
        ];

        foreach ($expected as $key => $blurb) {
            $this->assertSame($blurb, TarotUi::categoryPresentation($key)['blurb']);
            $this->assertNotSame('', TarotUi::categorySvg($key));
        }
    }
}
