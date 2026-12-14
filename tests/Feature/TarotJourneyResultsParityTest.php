<?php

namespace Tests\Feature;

use App\Models\Tool;
use App\Models\User;
use App\Services\TarotDraft;
use App\Services\ToolRegistryRegistrar;
use App\Support\Tarot\TarotCatalog;
use App\Support\Tarot\TarotJourneyReadingContent;
use App\Support\Tarot\TarotJourneyReflection;
use Database\Seeders\TarotCardSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Step 8 — Journey combined results parity + short-question API contract.
 */
class TarotJourneyResultsParityTest extends TestCase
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

    public function test_journey_content_covers_full_deck(): void
    {
        $this->assertCount(78, TarotJourneyReadingContent::cards());
        $this->assertNotNull(TarotJourneyReadingContent::forCard('major_00'));
        $this->assertSame(
            'A fresh start asks for trust more than certainty.',
            TarotJourneyReadingContent::forCard('major_00')['line']
        );
        $this->assertSame(0, TarotCatalog::QUESTION_MIN);
        $this->assertSame(300, TarotCatalog::QUESTION_MAX);
    }

    public function test_pattern_and_story_rules_match_developer_logic(): void
    {
        $cards = [
            [
                'card_id' => 'major_00',
                'is_reversed' => false,
                'position' => 'situation',
                'position_label' => 'Situation',
                'image_path' => null,
            ],
            [
                'card_id' => 'major_01',
                'is_reversed' => true,
                'position' => 'challenge',
                'position_label' => 'Challenge',
                'image_path' => null,
            ],
            [
                'card_id' => 'cups_ace',
                'is_reversed' => true,
                'position' => 'guidance',
                'position_label' => 'Guidance',
                'image_path' => null,
            ],
        ];

        $journey = TarotJourneyReflection::build('career-work', TarotCatalog::SPREAD_THREE, $cards);

        $this->assertSame('How your three cards connect at work', $journey['subtitle']);
        $this->assertCount(3, $journey['steps']);
        $this->assertSame('Where you are now', $journey['steps'][0]['label']);
        $this->assertSame('What is in your way', $journey['steps'][1]['label']);
        $this->assertSame('What will help', $journey['steps'][2]['label']);
        $this->assertStringContainsString('✦ 2 Major Arcana cards', $journey['patterns'][0]['body']);
        $this->assertTrue(collect($journey['patterns'])->contains(
            fn ($p) => str_contains($p['body'], 'cards reversed')
        ));
        $this->assertStringContainsString('What needs your attention:', $journey['story']);
        $this->assertStringContainsString(', reversed', $journey['story']);
        $this->assertCount(3, $journey['actions']['items']);
        $this->assertStringStartsWith('Open your heart', $journey['actions']['items'][2]['text']);
    }

    public function test_one_card_major_pattern_and_story(): void
    {
        $journey = TarotJourneyReflection::build('general-guidance', TarotCatalog::SPREAD_ONE, [[
            'card_id' => 'major_17',
            'is_reversed' => false,
            'position' => 'quick_clarity',
            'position_label' => 'Your card',
            'image_path' => null,
        ]]);

        $this->assertSame('Your card', $journey['steps'][0]['label']);
        $this->assertSame('Your small step', $journey['actions']['heading']);
        $this->assertTrue(collect($journey['patterns'])->contains(
            fn ($p) => str_contains($p['body'], 'bigger life theme')
        ));
        $this->assertStringContainsString('The message for you in daily life:', $journey['story']);
    }

    public function test_web_reveal_and_reading_include_sum_sections(): void
    {
        $user = User::query()->create([
            'name' => 'Results',
            'email' => 'tarot-results@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => 'career-work',
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.question.store'), [
            'question' => '',
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.spread.store'), [
            'spread_type' => 'three',
        ])->assertRedirect(route('tools.tarot.draw'));

        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        for ($i = 0; $i < 3; $i++) {
            $state = session(TarotDraft::KEY);
            $available = array_keys(array_diff_key(
                $state['slot_map'],
                array_flip(array_column($state['picks'] ?? [], 'token'))
            ));
            $this->actingAs($user, 'user')->post(route('tools.tarot.draw.pick'), [
                'slot_token' => $available[0],
                'draw_nonce' => $state['draw_nonce'],
            ]);
        }

        $reveal = $this->actingAs($user, 'user')->get(route('tools.tarot.reveal'));
        $reveal->assertOk()
            ->assertSee('What your cards say together')
            ->assertSee('Your next step')
            ->assertSee('Read it as one story')
            ->assertSee('data-tarot-todo', false)
            ->assertSee('Write your reflection')
            ->assertDontSee('Your reading in one line');

        $revealed = session(TarotDraft::KEY)['revealed'];
        $this->assertIsArray($revealed['journey'] ?? null);
        $this->assertSame(
            TarotJourneyReadingContent::forCard($revealed['cards'][0]['card_id'])['line'],
            $revealed['cards'][0]['journey_line']
        );

        $reading = $this->actingAs($user, 'user')->get(route('tools.tarot.reading'));
        $reading->assertOk()
            ->assertSee('What your cards say together')
            ->assertSee('Save')
            ->assertSee('Share')
            ->assertSee('New reading');
    }

    public function test_css_includes_sum_styles_and_js_todo_persistence(): void
    {
        $css = file_get_contents(public_path('frontend/assets/css/yuktione-tarot.css'));
        $js = file_get_contents(public_path('frontend/assets/js/yuktione-tarot.js'));
        $this->assertStringContainsString('yk-tarot__sum', $css);
        $this->assertStringContainsString('yk-tarot__sum-todo', $css);
        $this->assertStringContainsString('enhanceTodoChecklist', $js);
        $this->assertStringContainsString('sessionStorage', $js);
    }
}
