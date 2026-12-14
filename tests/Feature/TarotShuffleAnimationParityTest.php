<?php

namespace Tests\Feature;

use App\Models\Tool;
use App\Models\User;
use App\Services\TarotDraft;
use App\Services\ToolRegistryRegistrar;
use App\Support\Tarot\TarotCatalog;
use Database\Seeders\TarotCardSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Step 5 — Shuffle animation shell + server-side deck idempotency.
 */
class TarotShuffleAnimationParityTest extends TestCase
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

    private function member(string $email = 'tarot-shuffle@example.com'): User
    {
        return User::query()->create([
            'name' => 'Shuffle Tester',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    private function readyForDraw(User $user, string $spread = 'three', bool $reversed = false): void
    {
        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => 'career-work',
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.question.store'), [
            'question' => '',
        ]);
        $payload = ['spread_type' => $spread, 'reversed_enabled' => $reversed ? '1' : '0'];
        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.spread.store'), $payload)
            ->assertRedirect(route('tools.tarot.draw'));
    }

    public function test_js_and_css_encode_journey_shuffle_timing(): void
    {
        $js = file_get_contents(public_path('frontend/assets/js/yuktione-tarot.js'));
        $css = file_get_contents(public_path('frontend/assets/css/yuktione-tarot.css'));

        $this->assertStringContainsString('enhanceShuffle', $js);
        $this->assertStringContainsString('300', $js);
        $this->assertStringContainsString('k > 5', $js);
        $this->assertStringContainsString('translateX(', $js);
        $this->assertStringContainsString('(i % 2) ? 50 : -50', $js);
        $this->assertStringContainsString('(i - 2) * 6', $js);

        $this->assertStringContainsString('.yk-tarot__stack', $css);
        $this->assertStringContainsString('height: 220px', $css);
        $this->assertStringContainsString('width: 110px', $css);
        $this->assertStringContainsString('height: 190px', $css);
        $this->assertStringContainsString('transition: transform 0.35s', $css);
    }

    public function test_fresh_draw_shows_shuffle_shell_then_keeps_fan_ready(): void
    {
        $user = $this->member();
        $this->readyForDraw($user, 'one', false);

        $page = $this->actingAs($user, 'user')->get(route('tools.tarot.draw'));
        $page->assertOk()
            ->assertSee('data-yk-tarot-shuffle-once="1"', false)
            ->assertSee('data-tarot-shuffle-phase', false)
            ->assertSee('Shuffling…')
            ->assertSee('Take a breath and think of your question.')
            ->assertSee('data-tarot-stack', false)
            ->assertSee('card-back.svg', false)
            ->assertSee('data-tarot-draw-phase', false)
            ->assertSee('Step 4 of 4')
            ->assertDontSee('deck_order', false);

        $draft = session(TarotDraft::KEY);
        $this->assertIsArray($draft['deck_order'] ?? null);
        $this->assertCount(78, $draft['deck_order']);
        $this->assertNotSame('', $draft['draw_nonce'] ?? '');
        $nonce = $draft['draw_nonce'];
        $order = $draft['deck_order'];

        // Refresh must not reshuffle — same nonce and deck order.
        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $again = session(TarotDraft::KEY);
        $this->assertSame($nonce, $again['draw_nonce']);
        $this->assertSame($order, $again['deck_order']);
    }

    public function test_three_card_reversed_draw_still_shuffles_once(): void
    {
        $user = $this->member('tarot-shuffle-3@example.com');
        $this->readyForDraw($user, 'three', true);

        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $draft = session(TarotDraft::KEY);
        $this->assertTrue($draft['reversed_enabled']);
        $this->assertSame('three', $draft['spread_type']);
        $this->assertCount(78, $draft['deck_order']);
        $this->assertCount(78, array_unique($draft['deck_order']));
    }

    public function test_mid_draw_skips_shuffle_shell(): void
    {
        $user = $this->member('tarot-shuffle-mid@example.com');
        $this->readyForDraw($user, 'three', false);

        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $token = array_key_first(session(TarotDraft::KEY)['slot_map']);
        $nonce = session(TarotDraft::KEY)['draw_nonce'];
        $this->assertNotEmpty($token);
        $this->assertNotEmpty($nonce);

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.draw.pick'), [
                'slot_token' => $token,
                'draw_nonce' => $nonce,
            ])
            ->assertRedirect(route('tools.tarot.draw'));

        $again = $this->actingAs($user, 'user')->get(route('tools.tarot.draw'));
        $again->assertOk()
            ->assertSee('data-yk-tarot-shuffle-once="0"', false)
            ->assertSee('yk-tarot__journey-fan', false)
            ->assertSee('Pick three cards');
    }
}
