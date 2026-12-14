<?php

namespace Tests\Feature;

use App\Models\Tool;
use App\Models\User;
use App\Services\TarotDraft;
use App\Services\ToolRegistryRegistrar;
use App\Support\Tarot\TarotLibrary;
use Database\Seeders\TarotCardSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TarotLibraryShareParityTest extends TestCase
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
        Schema::create('tarot_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->uuid('completion_key')->unique();
            $table->string('category');
            $table->text('question');
            $table->string('spread_type', 16);
            $table->boolean('reversed_enabled')->default(false);
            $table->text('overall_reflection')->nullable();
            $table->timestamps();
        });
        Schema::create('tarot_reading_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarot_reading_id');
            $table->foreignId('tarot_card_id');
            $table->string('position', 40);
            $table->unsignedTinyInteger('position_order');
            $table->boolean('is_reversed')->default(false);
            $table->text('insight_text');
            $table->timestamp('drawn_at')->nullable();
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

    public function test_library_lists_exactly_seventy_eight_cards(): void
    {
        $this->assertCount(78, TarotLibrary::cards());
        $this->assertSame(
            'My YuktiOne tarot reflection (Career & Work): The Fool. A fresh start asks for trust more than certainty.',
            TarotLibrary::shareText('Career & Work', ['The Fool'], 'A fresh start asks for trust more than certainty.')
        );

        $user = User::query()->create([
            'name' => 'Lib',
            'email' => 'lib@example.com',
            'password' => 'password',
        ]);

        $page = $this->actingAs($user, 'user')->get(route('tools.tarot.library'));
        $page->assertOk()
            ->assertSee('The deck · 78 cards')
            ->assertSee('Major Arcana')
            ->assertSee('The Fool')
            ->assertSee('data-tarot-lib-card', false)
            ->assertSee('yk-tarot__dgrid', false);

        $this->assertSame(78, substr_count($page->getContent(), 'data-tarot-lib-card'));

        $api = $this->getJson('/api/v1/tarot/library');
        $api->assertOk()
            ->assertJsonPath('count', 78)
            ->assertJsonPath('cards.0.card_id', 'major_00');
    }

    public function test_reading_bar_share_and_idempotent_json_save(): void
    {
        $user = User::query()->create([
            'name' => 'Bar',
            'email' => 'bar@example.com',
            'password' => 'password',
        ]);

        $this->actingAs($user, 'user')->post(route('tools.tarot.start'), ['restart' => '1']);
        $this->actingAs($user, 'user')->post(route('tools.tarot.category.store'), ['category' => 'career-work']);
        $this->actingAs($user, 'user')->post(route('tools.tarot.question.store'), ['question' => '']);
        $this->actingAs($user, 'user')->post(route('tools.tarot.spread.store'), ['spread_type' => 'one']);
        $this->actingAs($user, 'user')->get(route('tools.tarot.draw'))->assertOk();
        $draft = session(TarotDraft::KEY);
        $token = array_key_first($draft['slot_map']);
        $this->actingAs($user, 'user')->post(route('tools.tarot.draw.pick'), [
            'slot_token' => $token,
            'draw_nonce' => $draft['draw_nonce'],
        ]);

        $reading = $this->actingAs($user, 'user')->get(route('tools.tarot.reading'));
        $reading->assertOk()
            ->assertSee('data-tarot-action-bar', false)
            ->assertSee('data-tarot-share-btn', false)
            ->assertSee('My YuktiOne tarot reflection', false)
            ->assertDontSee('question=', false);

        $first = $this->actingAs($user, 'user')
            ->postJson(route('tools.tarot.save'));
        $first->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Reading saved');

        $second = $this->actingAs($user, 'user')
            ->postJson(route('tools.tarot.save'));
        $second->assertOk()
            ->assertJsonPath('reading_id', $first->json('reading_id'));

        $this->assertSame(1, \App\Models\TarotReading::query()->count());

        $show = $this->actingAs($user, 'user')
            ->get(route('tools.tarot.history.show', $first->json('reading_id')));
        $show->assertOk()
            ->assertSee('What your cards say together')
            ->assertSee('Saved');
    }
}
