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
 * Step 6 — Full 78-card interactive fan parity + security.
 */
class TarotFan78ParityTest extends TestCase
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

    private function member(string $email = 'tarot-fan78@example.com'): User
    {
        return User::query()->create([
            'name' => 'Fan Tester',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    private function readyForDraw(User $user, string $spread = 'three'): void
    {
        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => 'career-work',
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.question.store'), [
            'question' => '',
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.spread.store'), [
            'spread_type' => $spread,
            'reversed_enabled' => '0',
        ])->assertRedirect(route('tools.tarot.draw'));
    }

    public function test_fan_size_is_seventy_eight(): void
    {
        $this->assertSame(78, TarotCatalog::FAN_SIZE);
    }

    public function test_draw_renders_seventy_eight_opaque_positions(): void
    {
        $user = $this->member();
        $this->readyForDraw($user, 'three');

        // Skip shuffle shell assertions — land on draw after ensuring fan.
        $page = $this->actingAs($user, 'user')->get(route('tools.tarot.draw'));
        $html = $page->assertOk()->getContent();

        $this->assertSame(78, substr_count($html, 'name="slot_token"') + substr_count($html, 'is-gone'));
        // Fresh draw: all 78 are submit buttons.
        $this->assertSame(78, substr_count($html, 'name="slot_token"'));
        $this->assertStringContainsString('yk-tarot__journey-fan', $html);
        $this->assertStringContainsString('Card 1 of 78', $html);
        $this->assertStringContainsString('Card 78 of 78', $html);
        $this->assertStringContainsString('All 78 cards · swipe and tap one that feels right', $html);
        $this->assertStringContainsString('Pick three cards', $html);
        $this->assertStringNotContainsString('Reveal my cards', $html);

        $draft = session(TarotDraft::KEY);
        foreach ($draft['deck_order'] as $cardId) {
            $this->assertStringNotContainsString($cardId, $html);
        }
    }

    public function test_first_middle_last_selection_and_order(): void
    {
        $user = $this->member('tarot-fan78-order@example.com');
        $this->readyForDraw($user, 'three');
        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();

        $draft = session(TarotDraft::KEY);
        $ordered = $draft['slot_map'];
        asort($ordered, SORT_NUMERIC);
        $tokens = array_keys($ordered);
        $this->assertCount(78, $tokens);

        $picks = [$tokens[0], $tokens[39], $tokens[77]];
        foreach ($picks as $token) {
            $this->actingAs($user, 'user')
                ->post(route('tools.tarot.draw.pick'), [
                    'slot_token' => $token,
                    'draw_nonce' => session(TarotDraft::KEY)['draw_nonce'],
                ])
                ->assertRedirect(route('tools.tarot.draw'));
        }

        $state = session(TarotDraft::KEY);
        $this->assertCount(3, $state['picks']);
        $this->assertSame(
            ['situation', 'challenge', 'guidance'],
            array_column($state['picks'], 'position')
        );
        $this->assertSame($picks, array_column($state['picks'], 'token'));

        $page = $this->actingAs($user, 'user')->get(route('tools.tarot.draw'));
        $page->assertOk()
            ->assertSee('Reveal my cards')
            ->assertSee('Your cards are chosen')
            ->assertSee('is-gone', false);

        // Fourth pick rejected.
        $remaining = array_values(array_diff($tokens, $picks));
        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.draw.pick'), [
                'slot_token' => $remaining[0],
                'draw_nonce' => $state['draw_nonce'],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors();
    }

    public function test_duplicate_and_invalid_tokens_rejected(): void
    {
        $user = $this->member('tarot-fan78-dup@example.com');
        $this->readyForDraw($user, 'one');
        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();

        $token = array_key_first(session(TarotDraft::KEY)['slot_map']);
        $nonce = session(TarotDraft::KEY)['draw_nonce'];

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.draw.pick'), [
                'slot_token' => $token,
                'draw_nonce' => $nonce,
            ])
            ->assertRedirect(route('tools.tarot.draw'));

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.draw.pick'), [
                'slot_token' => $token,
                'draw_nonce' => $nonce,
            ])
            ->assertSessionHasErrors('slot_token');

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.draw.pick'), [
                'slot_token' => 'not-a-real-token',
                'draw_nonce' => $nonce,
            ])
            ->assertSessionHasErrors('slot_token');
    }

    public function test_css_encodes_journey_fan_metrics(): void
    {
        $css = file_get_contents(public_path('frontend/assets/css/yuktione-tarot.css'));
        $this->assertStringContainsString('.yk-tarot__journey-fan', $css);
        $this->assertStringContainsString('width: 62px', $css);
        $this->assertStringContainsString('height: 107px', $css);
        $this->assertStringContainsString('margin-left: -40px', $css);
        $this->assertStringContainsString('transform-origin: 50% 140%', $css);
        $this->assertStringContainsString('translateY(-60px)', $css);
    }
}
