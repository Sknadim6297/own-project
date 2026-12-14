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
 * Step 4 — Spread selection screen parity with journey HTML (s3).
 */
class TarotSpreadScreenParityTest extends TestCase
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

    private function member(string $email = 'tarot-spread@example.com'): User
    {
        return User::query()->create([
            'name' => 'Spread Tester',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    private function readyForSpread(User $user, string $category = 'career-work'): void
    {
        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => $category,
        ]);
        $this->actingAs($user, 'user')->post(route('tools.tarot.question.store'), [
            'question' => '',
        ]);
    }

    public function test_spread_catalog_copy_matches_journey(): void
    {
        $one = TarotCatalog::spreads()['one'];
        $three = TarotCatalog::spreads()['three'];
        $this->assertSame('1 card · Quick answer', $one['journey_title']);
        $this->assertSame('One clear message for today', $one['journey_sub']);
        $this->assertSame('3 cards · Deeper look', $three['journey_title']);
        $this->assertSame('Situation · Challenge · Guidance', $three['journey_sub']);
        $this->assertSame(1, $one['count']);
        $this->assertSame(3, $three['count']);
        $this->assertSame('Your card', $one['positions'][0]['label']);
    }

    public function test_spread_screen_defaults_to_three_and_reversed_off(): void
    {
        $user = $this->member();
        $this->readyForSpread($user);

        $page = $this->actingAs($user, 'user')->get(route('tools.tarot.spread'));
        $page->assertOk()
            ->assertSee('data-yk-tarot-spread', false)
            ->assertSee('Step 3 of 4')
            ->assertSee('How many cards?')
            ->assertSee('Pick a quick answer or a deeper look.')
            ->assertSee('1 card · Quick answer', false)
            ->assertSee('3 cards · Deeper look', false)
            ->assertSee('Include reversed cards')
            ->assertSee('Cards can land upside down for a softer, inward meaning')
            ->assertSee('Shuffle the deck')
            ->assertSee("don't predict the future", false)
            ->assertSee('card-back.svg', false)
            ->assertSee('value="three"', false)
            ->assertSee('checked', false)
            ->assertSee('aria-pressed="false"', false);

        $html = $page->getContent();
        $this->assertMatchesRegularExpression(
            '/name="spread_type"\s+value="three"[^>]*checked|value="three"[^>]*checked[^>]*name="spread_type"/s',
            $html
        );
        $this->assertStringContainsString('name="reversed_enabled" value="0"', $html);
    }

    public function test_store_one_and_three_with_reversed_toggle(): void
    {
        $user = $this->member('tarot-spread-store@example.com');
        $this->readyForSpread($user);

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.spread.store'), [
                'spread_type' => 'one',
                'reversed_enabled' => '0',
            ])
            ->assertRedirect(route('tools.tarot.draw'));
        $this->assertSame('one', session(TarotDraft::KEY)['spread_type']);
        $this->assertFalse(session(TarotDraft::KEY)['reversed_enabled']);

        $this->actingAs($user, 'user')->post(route('tools.tarot.start'), ['restart' => '1']);
        $this->readyForSpread($user, 'general-guidance');

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.spread.store'), [
                'spread_type' => 'three',
                'reversed_enabled' => '1',
            ])
            ->assertRedirect(route('tools.tarot.draw'));
        $this->assertSame('three', session(TarotDraft::KEY)['spread_type']);
        $this->assertTrue(session(TarotDraft::KEY)['reversed_enabled']);
    }

    public function test_back_to_question_preserves_empty_question_and_category(): void
    {
        $user = $this->member('tarot-spread-back@example.com');
        $this->readyForSpread($user, 'money-finances');

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.spread.store'), [
                'spread_type' => 'three',
                'reversed_enabled' => '0',
            ])
            ->assertRedirect(route('tools.tarot.draw'));

        $question = $this->actingAs($user, 'user')->get(route('tools.tarot.question'));
        $question->assertOk()
            ->assertSee('Step 2 of 4 · Money & Finances')
            ->assertSee('data-yk-tarot-question', false);

        $this->assertSame('money-finances', session(TarotDraft::KEY)['category']);
        $this->assertSame('', session(TarotDraft::KEY)['question']);
    }

    public function test_invalid_spread_rejected(): void
    {
        $user = $this->member('tarot-spread-bad@example.com');
        $this->readyForSpread($user);

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.spread.store'), ['spread_type' => 'celtic'])
            ->assertSessionHasErrors('spread_type');
    }
}
