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
 * Step 7 — Journey HTML reveal flip parity (duration, stagger, frame, security).
 */
class TarotRevealFlipParityTest extends TestCase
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

    private function member(string $email = 'tarot-flip@example.com'): User
    {
        return User::query()->create([
            'name' => 'Flip Tester',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    private function prepareThroughSpread(User $user, string $spread, bool $reversed): void
    {
        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => 'career-work',
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.question.store'), [
            'question' => 'Should I change my job or stay for growth?',
        ]);

        $payload = ['spread_type' => $spread];
        if ($reversed) {
            $payload['reversed_enabled'] = '1';
        }

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.spread.store'), $payload)
            ->assertRedirect(route('tools.tarot.draw'));
    }

    public function test_css_and_js_match_journey_flip_timing(): void
    {
        $css = file_get_contents(public_path('frontend/assets/css/yuktione-tarot.css'));
        $js = file_get_contents(public_path('frontend/assets/js/yuktione-tarot.js'));

        $this->assertStringContainsString('transition: transform 0.8s', $css);
        $this->assertStringContainsString('aspect-ratio: 330 / 570', $css);
        $this->assertStringContainsString('perspective: 900px', $css);
        $this->assertStringContainsString('yk-tarot__journey-flip', $css);
        $this->assertStringContainsString('yk-tarot__cf', $css);
        $this->assertStringContainsString('.yk-tarot__cf.is-rev .yk-tarot__cf-win img', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);

        $this->assertStringContainsString('startMs + (index * staggerMs)', $js);
        $this->assertStringContainsString('data-yk-tarot-flip-start', $js);
        $this->assertStringContainsString('is-flipped', $js);
        $this->assertStringContainsString('clearTimeout', $js);
        $this->assertStringNotContainsString('180 + (index * 220)', $js);
    }

    public function test_one_card_reveal_uses_journey_frame_and_back(): void
    {
        $user = $this->member('tarot-flip-one@example.com');
        $this->prepareThroughSpread($user, 'one', false);

        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $draft = session(TarotDraft::KEY);
        $token = array_key_first($draft['slot_map']);

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.draw.pick'), [
                'slot_token' => $token,
                'draw_nonce' => $draft['draw_nonce'],
            ])
            ->assertRedirect(route('tools.tarot.draw'));

        $reveal = $this->actingAs($user, 'user')->get(route('tools.tarot.reveal'));
        $reveal->assertOk()
            ->assertSee('data-tarot-reveal', false)
            ->assertSee('data-yk-tarot-flip-ms="800"', false)
            ->assertSee('data-yk-tarot-flip-stagger="600"', false)
            ->assertSee('data-yk-tarot-flip-start="400"', false)
            ->assertSee('yk-tarot__journey-flip', false)
            ->assertSee('yk-tarot__cf', false)
            ->assertSee('yk-tarot__back-c--fill', false)
            ->assertSee('card-back.svg', false)
            ->assertSee('Your card')
            ->assertSee('is-one', false);

        $html = $reveal->getContent();
        $this->assertSame(1, substr_count($html, 'data-tarot-reveal-card'));
        $this->assertSame(1, substr_count($html, 'data-tarot-flip>'));
        $this->assertSame(1, substr_count($html, 'data-tarot-flip-row'));

        // Incomplete selection rejected before reveal.
        $user2 = $this->member('tarot-flip-incomplete@example.com');
        $this->prepareThroughSpread($user2, 'one', false);
        $this->actingAs($user2, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $this->actingAs($user2, 'user')
            ->get(route('tools.tarot.reveal'))
            ->assertRedirect(route('tools.tarot.draw'));
    }

    public function test_three_card_sequential_positions_and_idempotent_reveal(): void
    {
        $user = $this->member('tarot-flip-three@example.com');
        $this->prepareThroughSpread($user, 'three', true);

        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();

        for ($i = 0; $i < 3; $i++) {
            $state = session(TarotDraft::KEY);
            $available = array_keys(array_diff_key(
                $state['slot_map'],
                array_flip(array_column($state['picks'] ?? [], 'token'))
            ));
            $this->actingAs($user, 'user')
                ->post(route('tools.tarot.draw.pick'), [
                    'slot_token' => $available[0],
                    'draw_nonce' => $state['draw_nonce'],
                ])
                ->assertRedirect(route('tools.tarot.draw'));
        }

        $picksBefore = session(TarotDraft::KEY)['picks'];
        $this->assertSame(['situation', 'challenge', 'guidance'], array_column($picksBefore, 'position'));

        $first = $this->actingAs($user, 'user')->get(route('tools.tarot.reveal'));
        $first->assertOk()
            ->assertSee('Situation')
            ->assertSee('Challenge')
            ->assertSee('Guidance');

        $html = $first->getContent();
        $this->assertSame(3, substr_count($html, 'data-tarot-reveal-card'));
        $this->assertStringContainsString('yk-tarot__cf', $html);

        $revealed = session(TarotDraft::KEY)['revealed'];
        $cardIds = array_column($revealed['cards'], 'card_id');
        $this->assertCount(3, $cardIds);
        $this->assertSame(array_column($picksBefore, 'card_id'), $cardIds);

        // Idempotent: second reveal keeps same cards / orientations.
        $this->actingAs($user, 'user')->get(route('tools.tarot.reveal'))->assertOk();
        $again = session(TarotDraft::KEY)['revealed'];
        $this->assertSame($revealed['cards'], $again['cards']);

        // Returning to draw does not reshuffle picks.
        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $this->assertSame($picksBefore, session(TarotDraft::KEY)['picks']);
    }

    public function test_reversed_disabled_forces_upright_on_reveal(): void
    {
        $user = $this->member('tarot-flip-rev@example.com');
        $this->prepareThroughSpread($user, 'one', false);

        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $draft = session(TarotDraft::KEY);
        $token = array_key_first($draft['slot_map']);
        $this->actingAs($user, 'user')->post(route('tools.tarot.draw.pick'), [
            'slot_token' => $token,
            'draw_nonce' => $draft['draw_nonce'],
        ]);

        $this->actingAs($user, 'user')->get(route('tools.tarot.reveal'))->assertOk();
        $card = session(TarotDraft::KEY)['revealed']['cards'][0];
        $this->assertFalse($card['is_reversed']);
        $this->assertFalse(session(TarotDraft::KEY)['revealed']['reversed_enabled']);
    }

    public function test_fan_size_regression_still_seventy_eight(): void
    {
        $this->assertSame(78, TarotCatalog::FAN_SIZE);
    }
}
