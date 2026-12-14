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
 * Step 3 — Question screen parity with journey HTML (s2).
 */
class TarotQuestionScreenParityTest extends TestCase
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

    private function member(string $email = 'tarot-q@example.com'): User
    {
        return User::query()->create([
            'name' => 'Question Tester',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    private function startWithCategory(User $user, string $category = 'love-relationships'): void
    {
        $this->actingAs($user, 'user')->post(route('tools.tarot.start'));
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => $category,
        ])->assertRedirect(route('tools.tarot.question'));
    }

    public function test_question_limits_match_journey_html(): void
    {
        $this->assertSame(300, TarotCatalog::QUESTION_MAX);
        $this->assertSame(0, TarotCatalog::QUESTION_MIN);
    }

    public function test_question_screen_copy_and_examples_match_journey(): void
    {
        $user = $this->member();
        $this->startWithCategory($user, 'career-work');

        $page = $this->actingAs($user, 'user')->get(route('tools.tarot.question'));
        $page->assertOk()
            ->assertSee('data-yk-tarot-question', false)
            ->assertSee('Step 2 of 4 · Career & Work')
            ->assertSee("What's on your mind?", false)
            ->assertSee('Ask one open question about yourself. Or skip and let the cards guide you.')
            ->assertSee('Type your question…', false)
            ->assertSee('What would help me grow at work?')
            ->assertSee('How can I handle this decision with confidence?')
            ->assertSee('Skip: just guide me')
            ->assertSee('Continue')
            ->assertSee("don't predict the future", false)
            ->assertSee('maxlength="300"', false)
            ->assertDontSee('minlength=', false);

        foreach (TarotCatalog::categories() as $key => $meta) {
            $this->actingAs($user, 'user')->post(route('tools.tarot.start'), ['restart' => '1']);
            $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
                'category' => $key,
            ]);
            $html = $this->actingAs($user, 'user')->get(route('tools.tarot.question'))->assertOk()->getContent();
            foreach ($meta['examples'] as $example) {
                $this->assertStringContainsString(e($example), $html, "Missing example for {$key}");
            }
            $this->assertStringContainsString('Step 2 of 4 · '.e($meta['label']), $html);
        }
    }

    public function test_empty_continue_and_skip_reach_spread(): void
    {
        $user = $this->member('tarot-q-skip@example.com');
        $this->startWithCategory($user);

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.question.store'), ['question' => ''])
            ->assertRedirect(route('tools.tarot.spread'));
        $this->assertSame('', session(TarotDraft::KEY)['question']);

        $this->actingAs($user, 'user')->post(route('tools.tarot.start'), ['restart' => '1']);
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), [
            'category' => 'general-guidance',
        ]);
        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.question.store'), ['skip' => '1'])
            ->assertRedirect(route('tools.tarot.spread'));
        $this->assertSame('', session(TarotDraft::KEY)['question']);

        $this->actingAs($user, 'user')
            ->get(route('tools.tarot.spread'))
            ->assertOk();
    }

    public function test_manual_question_and_back_preserve_state(): void
    {
        $user = $this->member('tarot-q-manual@example.com');
        $this->startWithCategory($user, 'money-finances');

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.question.store'), [
                'question' => 'What money habit should I focus on?',
            ])
            ->assertRedirect(route('tools.tarot.spread'));

        $this->assertSame('What money habit should I focus on?', session(TarotDraft::KEY)['question']);
        $this->assertSame('money-finances', session(TarotDraft::KEY)['category']);

        $back = $this->actingAs($user, 'user')->get(route('tools.tarot.question'));
        $back->assertOk()
            ->assertSee('What money habit should I focus on?', false)
            ->assertSee('Step 2 of 4 · Money & Finances');
    }

    public function test_over_max_rejected_and_exact_max_accepted(): void
    {
        $user = $this->member('tarot-q-maxlen@example.com');
        $this->startWithCategory($user);

        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.question.store'), [
                'question' => str_repeat('x', TarotCatalog::QUESTION_MAX + 1),
            ])
            ->assertSessionHasErrors('question');

        $exact = str_repeat('y', TarotCatalog::QUESTION_MAX);
        $this->actingAs($user, 'user')
            ->post(route('tools.tarot.question.store'), ['question' => $exact])
            ->assertRedirect(route('tools.tarot.spread'));
        $this->assertSame($exact, session(TarotDraft::KEY)['question']);
    }
}
