<?php

namespace Tests\Feature;

use App\Models\PsToolResult;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Models\User;
use App\Services\Ps\PsCalculator;
use App\Support\ParentingSpirituality\PsCatalog;
use App\Support\ParentingSpirituality\PsContent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase20MindfulnessSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
            \App\Http\Middleware\EnsureApiActiveSession::class,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
            $table->boolean('registration_completed')->default(true);
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tool_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_category_id')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('module_key')->nullable();
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('access_type')->default('free');
            $table->string('status')->default('active');
            $table->unsignedInteger('display_order')->default(0);
            $table->string('route_name')->nullable();
            $table->boolean('is_implemented')->default(true);
            $table->timestamps();
        });

        Schema::create('ps_tool_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('tool_key');
            $table->string('title');
            $table->json('inputs');
            $table->json('outputs');
            $table->string('summary')->nullable();
            $table->string('content_version')->nullable();
            $table->uuid('completion_key')->unique();
            $table->boolean('is_draft')->default(false);
            $table->timestamps();
        });

        $parenting = ToolCategory::query()->create([
            'name' => 'Parenting',
            'slug' => 'parenting',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $spirituality = ToolCategory::query()->create([
            'name' => 'Spirituality',
            'slug' => 'spirituality',
            'is_active' => true,
            'display_order' => 2,
        ]);

        foreach (PsCatalog::TOOLS as $key => $meta) {
            $categoryId = ($meta['category'] ?? '') === 'spirituality'
                ? $spirituality->id
                : $parenting->id;

            Tool::query()->create([
                'tool_category_id' => $categoryId,
                'name' => $meta['name'],
                'slug' => $key,
                'module_key' => $meta['module_key'] ?? 'parenting',
                'description' => $meta['description'],
                'icon' => $meta['icon'] ?? null,
                'access_type' => 'free',
                'status' => 'active',
                'display_order' => $meta['display_order'],
                'route_name' => $meta['route'],
                'is_implemented' => true,
            ]);
        }
    }

    public function test_catalogue_api_matches_website_count_and_omits_missing_media_urls(): void
    {
        $response = $this->getJson('/api/v1/ps/mindfulness/options')->assertOk();
        $catalogue = $response->json('mindfulness_catalogue');
        $this->assertCount(count(PsContent::mindfulnessCatalogue()), $catalogue);
        $this->assertSame(PsContent::mindfulnessSelectionCategories(), $response->json('mindfulness_categories'));

        foreach ($catalogue as $row) {
            if ($row['media'] !== null) {
                $this->assertArrayHasKey('url', $row['media']);
                $this->assertNotSame('', $row['media']['url']);
                $this->assertContains($row['media']['type'], ['video', 'audio']);
            }
        }
    }

    public function test_website_saved_session_appears_in_mobile_history_with_sync_fields(): void
    {
        $user = User::query()->create([
            'name' => 'Phase20 Mindfulness',
            'email' => 'phase20.mindfulness@yuktione.local',
            'password' => Hash::make('Password123!'),
            'registration_completed' => true,
        ]);

        $key = (string) Str::uuid();
        $payload = app(PsCalculator::class)->calculate('daily-mindfulness-calm', [
            'practice_id' => 'gentle-breathing-awareness',
            'duration' => 1,
            'completed_seconds' => 60,
            'completion_status' => 'completed',
            'reflection' => 'Phase20 sync marker',
        ]);

        $row = PsToolResult::query()->create([
            'user_id' => $user->id,
            'tool_key' => 'daily-mindfulness-calm',
            'completion_key' => strtolower($key),
            'title' => $payload['result']['summary'] ?? '1-minute Gentle Breathing Awareness',
            'summary' => $payload['result']['summary'] ?? '',
            'inputs' => $payload['normalized'],
            'outputs' => $payload['result'],
            'is_draft' => false,
            'content_version' => $payload['result']['content_version'] ?? '1',
        ]);

        Sanctum::actingAs($user);

        $history = $this->getJson('/api/v1/my/ps/mindfulness/history')->assertOk();
        $history->assertJsonPath('meta.total', 1);
        $history->assertJsonPath('results.0.id', $row->id);
        $history->assertJsonPath('results.0.practice_id', 'gentle-breathing-awareness');
        $history->assertJsonPath('results.0.completion_status', 'completed');
        $this->assertSame(60, (int) $history->json('results.0.completed_seconds'));

        $foreign = User::query()->create([
            'name' => 'Phase20 Other',
            'email' => 'phase20.other@yuktione.local',
            'password' => Hash::make('Password123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($foreign);
        $this->getJson('/api/v1/my/ps/mindfulness/history')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/my/ps/mindfulness/results/'.$row->id)->assertStatus(404);
    }

    public function test_mobile_save_round_trip_and_calculate_includes_media_key(): void
    {
        $user = User::query()->create([
            'name' => 'Phase20 Mobile',
            'email' => 'phase20.mobile@yuktione.local',
            'password' => Hash::make('Password123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($user);

        $key = (string) Str::uuid();
        $calc = $this->postJson('/api/v1/ps/mindfulness/calculate', [
            'completion_key' => $key,
            'practice_id' => 'calm-breathing',
            'duration' => 1,
        ])->assertOk();
        $this->assertArrayHasKey('media', $calc->json('result'));

        $this->postJson('/api/v1/my/ps/mindfulness/session-progress', [
            'completion_key' => $key,
            'practice_id' => 'calm-breathing',
            'duration' => 1,
            'completed_seconds' => 45,
            'completion_status' => 'ended_early',
        ])->assertOk();

        $save = $this->postJson('/api/v1/my/ps/mindfulness/save', [
            'completion_key' => $key,
            'practice_id' => 'calm-breathing',
            'duration' => 1,
            'completed_seconds' => 45,
            'completion_status' => 'ended_early',
        ]);
        $save->assertSuccessful();
        $id = (int) $save->json('saved_result.id');

        $this->getJson('/api/v1/my/ps/mindfulness/history')
            ->assertOk()
            ->assertJsonPath('results.0.id', $id)
            ->assertJsonPath('results.0.practice_id', 'calm-breathing');

        $this->assertSame(1, PsToolResult::query()->where('user_id', $user->id)->where('tool_key', 'daily-mindfulness-calm')->count());
    }

    public function test_resolve_mindfulness_media_ignores_missing_files(): void
    {
        $resolved = PsContent::resolveMindfulnessMedia([
            'media' => ['type' => 'video', 'path' => 'frontend/assets/mindfulness/does-not-exist.mp4'],
        ]);
        $this->assertNull($resolved);
    }
}
