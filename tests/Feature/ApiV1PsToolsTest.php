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

class ApiV1PsToolsTest extends TestCase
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

    public function test_stress_check_options_and_calculate_matches_service(): void
    {
        $this->getJson('/api/v1/ps/stress-check/options')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('disclaimer', PsCatalog::DISCLAIMER)
            ->assertJsonCount(8, 'stress_questions');

        $input = [];
        for ($i = 1; $i <= 8; $i++) {
            $input['q'.$i] = 3;
        }

        $service = app(PsCalculator::class)->calculate('parenting-stress-check', $input);

        $response = $this->postJson('/api/v1/ps/stress-check/calculate', $input);
        $response->assertOk()->assertJsonPath('status', 'success');
        $this->assertEquals($service['result']['score'], $response->json('result.score'));
        $this->assertNotEmpty($response->json('completion_key'));
    }

    public function test_mindfulness_options_returns_twenty_practices(): void
    {
        $response = $this->getJson('/api/v1/ps/mindfulness/options');
        $response->assertOk()->assertJsonPath('status', 'success');
        $this->assertCount(20, $response->json('mindfulness_catalogue'));
    }

    public function test_values_finder_calculate_with_sixteen_pair_choices(): void
    {
        $body = [];
        foreach (PsContent::valuePairs() as $pair) {
            $body['q'.$pair['q']] = $pair['a'];
        }

        $service = app(PsCalculator::class)->calculate('purpose-values-finder', $body);

        $response = $this->postJson('/api/v1/ps/values-finder/calculate', $body);
        $response->assertOk()->assertJsonPath('status', 'success');
        $this->assertEquals($service['result']['top_values'], $response->json('result.top_values'));
    }

    public function test_stress_check_save_is_idempotent_and_owned(): void
    {
        $user = User::query()->create([
            'name' => 'PS QA',
            'email' => 'ps.qa@yuktione.local',
            'password' => Hash::make('Secret123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($user);

        $key = (string) Str::uuid();
        $body = ['completion_key' => $key];
        for ($i = 1; $i <= 8; $i++) {
            $body['q'.$i] = 3;
        }

        $first = $this->postJson('/api/v1/my/ps/stress-check/save', $body);
        $first->assertCreated()->assertJsonPath('created', true);

        $second = $this->postJson('/api/v1/my/ps/stress-check/save', $body);
        $second->assertOk()->assertJsonPath('created', false);

        $this->assertSame(1, PsToolResult::query()->where('user_id', $user->id)->count());

        $history = $this->getJson('/api/v1/my/ps/stress-check/history');
        $history->assertOk()->assertJsonPath('meta.total', 1);
        $history->assertJsonPath('results.0.level', 'Moderate');
        $history->assertJsonPath('results.0.score', 50);
        $this->assertIsArray($history->json('results.0.care_areas'));
        $this->assertIsArray($history->json('results.0.pressure_areas'));

        $other = User::query()->create([
            'name' => 'Other PS',
            'email' => 'ps.other@yuktione.local',
            'password' => Hash::make('Secret123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/my/ps/stress-check/history')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }
}