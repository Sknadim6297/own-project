<?php

namespace Tests\Feature;

use App\Models\PsychologyGuidedMeditationSession;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GuidedMeditationsTest extends TestCase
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
            $table->string('email')->unique();
            $table->string('password')->nullable();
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
            $table->string('status')->default('active');
            $table->unsignedInteger('display_order')->default(0);
            $table->string('route_name')->nullable();
            $table->boolean('is_implemented')->default(true);
            $table->timestamps();
        });
        Schema::create('psychology_guided_meditation_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('meditation_key', 32);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedTinyInteger('mood_after')->nullable();
            $table->string('language', 2);
            $table->json('reflections')->nullable();
            $table->timestamp('completed_at')->useCurrent();
            $table->timestamps();
            $table->index(['user_id', 'completed_at']);
        });

        $category = ToolCategory::query()->create([
            'name' => 'Spirituality',
            'slug' => 'spirituality',
        ]);
        Tool::query()->create([
            'tool_category_id' => $category->id,
            'name' => 'Guided Meditations',
            'slug' => 'guided-meditations',
            'module_key' => 'spirituality',
            'description' => 'Bilingual guided meditation sessions.',
            'status' => 'active',
            'route_name' => 'tools.guided-meditations',
            'is_implemented' => true,
        ]);
    }

    public function test_guest_can_use_the_tool_but_account_saves_require_sign_in(): void
    {
        $this->get(route('tools.guided-meditations'))
            ->assertOk()
            ->assertSee('Guided Meditations')
            ->assertSee('yuktione-guided-meditations.js');

        $this->postJson(route('tools.guided-meditations.sessions.store'), $this->sessionPayload())
            ->assertUnauthorized()
            ->assertJsonPath('login_url', route('login'));
    }

    public function test_signed_in_sessions_are_saved_and_only_the_owner_can_delete_them(): void
    {
        $owner = User::query()->create([
            'name' => 'Meditation owner',
            'email' => 'meditation-owner@example.com',
            'password' => 'password',
        ]);
        $other = User::query()->create([
            'name' => 'Another user',
            'email' => 'meditation-other@example.com',
            'password' => 'password',
        ]);

        $response = $this->actingAs($owner, 'user')
            ->postJson(route('tools.guided-meditations.sessions.store'), $this->sessionPayload())
            ->assertCreated()
            ->assertJsonPath('entry.id', 'stress')
            ->assertJsonPath('entry.after', 3);

        $sessionId = $response->json('entry.entry');
        $this->assertDatabaseHas('psychology_guided_meditation_sessions', [
            'id' => $sessionId,
            'user_id' => $owner->id,
            'meditation_key' => 'stress',
            'language' => 'hi',
        ]);

        $this->actingAs($owner, 'user')
            ->get(route('tools.guided-meditations'))
            ->assertOk()
            ->assertSee('A short private note');
        $this->actingAs($other, 'user')
            ->get(route('tools.guided-meditations'))
            ->assertOk()
            ->assertDontSee('A short private note');

        $this->actingAs($other, 'user')
            ->deleteJson(route('tools.guided-meditations.sessions.destroy', $sessionId))
            ->assertNotFound();
        $this->assertDatabaseHas('psychology_guided_meditation_sessions', ['id' => $sessionId]);

        $this->actingAs($owner, 'user')
            ->deleteJson(route('tools.guided-meditations.sessions.destroy', $sessionId))
            ->assertOk()
            ->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('psychology_guided_meditation_sessions', ['id' => $sessionId]);
    }

    public function test_invalid_meditation_content_is_not_persisted(): void
    {
        $user = User::query()->create([
            'name' => 'Meditation user',
            'email' => 'meditation-user@example.com',
            'password' => 'password',
        ]);

        $payload = $this->sessionPayload();
        $payload['id'] = 'unknown';

        $this->actingAs($user, 'user')
            ->postJson(route('tools.guided-meditations.sessions.store'), $payload)
            ->assertUnprocessable();
        $this->assertSame(0, PsychologyGuidedMeditationSession::query()->count());
    }

    private function sessionPayload(): array
    {
        return [
            'id' => 'stress',
            'min' => 3,
            'after' => 3,
            'lang' => 'hi',
            'j' => [
                ['c' => [0, 2], 't' => 'A short private note'],
            ],
        ];
    }
}
