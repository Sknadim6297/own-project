<?php

namespace Tests\Feature;

use App\Models\PsToolResult;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Models\User;
use App\Services\Ps\PsCalculator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase19ParentingStressHistoryTest extends TestCase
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
            $table->string('title')->nullable();
            $table->string('summary')->nullable();
            $table->json('inputs')->nullable();
            $table->json('outputs')->nullable();
            $table->string('completion_key')->nullable();
            $table->boolean('is_draft')->default(false);
            $table->timestamps();
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique();
            $table->string('display_name')->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });

        $category = ToolCategory::query()->create([
            'name' => 'Parenting',
            'slug' => 'parenting',
            'is_active' => true,
            'display_order' => 1,
        ]);

        Tool::query()->create([
            'tool_category_id' => $category->id,
            'name' => 'Parenting Stress Check',
            'slug' => 'parenting-stress-check',
            'module_key' => 'ps',
            'description' => 'Stress check',
            'access_type' => 'free',
            'status' => 'active',
            'display_order' => 1,
            'route_name' => 'tools.ps.stress-check',
            'is_implemented' => true,
        ]);
    }

    public function test_website_history_shows_care_areas_calendar_moderate_and_date(): void
    {
        $user = User::query()->create([
            'name' => 'Phase19 Stress',
            'email' => 'phase19.stress@yuktione.local',
            'password' => Hash::make('Secret123!'),
            'registration_completed' => true,
        ]);

        $payload = app(PsCalculator::class)->calculate('parenting-stress-check', [
            'q1' => 3, 'q2' => 3, 'q3' => 3, 'q4' => 3,
            'q5' => 3, 'q6' => 3, 'q7' => 3, 'q8' => 3,
        ]);

        PsToolResult::query()->create([
            'user_id' => $user->id,
            'tool_key' => 'parenting-stress-check',
            'completion_key' => (string) Str::uuid(),
            'title' => 'Parenting Stress Check',
            'summary' => $payload['result']['summary'],
            'inputs' => $payload['normalized'],
            'outputs' => $payload['result'],
            'is_draft' => false,
        ]);

        $response = $this->actingAs($user, 'user')
            ->get(route('tools.ps.stress-check.history'));

        if ($response->status() !== 200) {
            $this->fail('History page returned '.$response->status().': '.substr(strip_tags($response->getContent()), 0, 800));
        }

        $response->assertOk()
            ->assertSee('At a glance', false)
            ->assertSee('Areas needing more care', false)
            ->assertSee('yk-ps__pill--emphasize', false)
            ->assertSee('yk-ps__history-date', false)
            ->assertSee('yk-ps__stress-cal', false)
            ->assertSee('Overload', false)
            ->assertSee('Moderate', false);
    }

    public function test_api_history_sync_fields_match_saved_outputs(): void
    {
        $user = User::query()->create([
            'name' => 'Phase19 API',
            'email' => 'phase19.api@yuktione.local',
            'password' => Hash::make('Secret123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($user);

        $payload = app(PsCalculator::class)->calculate('parenting-stress-check', [
            'q1' => 3, 'q2' => 3, 'q3' => 3, 'q4' => 3,
            'q5' => 3, 'q6' => 3, 'q7' => 3, 'q8' => 3,
        ]);

        $record = PsToolResult::query()->create([
            'user_id' => $user->id,
            'tool_key' => 'parenting-stress-check',
            'completion_key' => (string) Str::uuid(),
            'title' => 'Parenting Stress Check',
            'summary' => $payload['result']['summary'],
            'inputs' => $payload['normalized'],
            'outputs' => $payload['result'],
            'is_draft' => false,
        ]);

        $response = $this->getJson('/api/v1/my/ps/stress-check/history');
        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('results.0.id', $record->id)
            ->assertJsonPath('results.0.level', 'Moderate')
            ->assertJsonPath('results.0.score', 50);

        $care = $response->json('results.0.care_areas');
        $this->assertIsArray($care);
        $this->assertContains('Overload', $care);
        $this->assertNotEmpty($response->json('results.0.pressure_areas'));
    }
}
