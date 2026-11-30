<?php

namespace Tests\Feature;

use App\Models\PfmCalculation;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Models\User;
use App\Services\Pfm\PfmCalculator;
use App\Support\Pfm\PfmCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiV1PfmToolsTest extends TestCase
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

        Schema::create('pfm_calculations', function (Blueprint $table) {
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

        $category = ToolCategory::query()->create([
            'name' => 'Investments',
            'slug' => 'investments',
            'is_active' => true,
            'display_order' => 1,
        ]);

        foreach (PfmCatalog::TOOLS as $key => $meta) {
            Tool::query()->create([
                'tool_category_id' => $category->id,
                'name' => $meta['name'],
                'slug' => $key,
                'module_key' => PfmCatalog::MODULE_KEY,
                'description' => $meta['description'],
                'icon' => $meta['icon'],
                'access_type' => 'free',
                'status' => 'active',
                'display_order' => $meta['display_order'],
                'route_name' => $meta['route'],
                'is_implemented' => true,
            ]);
        }
    }

    public function test_money_planner_guest_calculate_matches_service(): void
    {
        $input = [
            'monthly_income' => 100000,
            'essential_expenses' => 40000,
            'lifestyle_expenses' => 10000,
            'emis' => 15000,
            'other_recurring' => 5000,
            'investments' => 20000,
        ];

        $service = app(PfmCalculator::class)->calculate('monthly-money-planner', $input);

        $response = $this->postJson('/api/v1/pfm/money-planner/calculate', $input);
        $response->assertOk()->assertJsonPath('status', 'success');
        $this->assertEquals(
            $service['result']['free_cash'],
            $response->json('result.free_cash')
        );
        $this->assertNotEmpty($response->json('completion_key'));
    }

    public function test_money_planner_save_is_idempotent_and_owned(): void
    {
        $user = User::query()->create([
            'name' => 'PFM QA',
            'email' => 'pfm.qa@yuktione.local',
            'password' => Hash::make('Secret123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($user);

        $key = (string) Str::uuid();
        $body = [
            'completion_key' => $key,
            'monthly_income' => 80000,
            'essential_expenses' => 30000,
            'investments' => 10000,
        ];

        $first = $this->postJson('/api/v1/my/pfm/money-planner/save', $body);
        $first->assertCreated()->assertJsonPath('created', true);

        $second = $this->postJson('/api/v1/my/pfm/money-planner/save', $body);
        $second->assertOk()->assertJsonPath('created', false);

        $this->assertSame(1, PfmCalculation::query()->where('user_id', $user->id)->count());

        $history = $this->getJson('/api/v1/my/pfm/money-planner/history');
        $history->assertOk()->assertJsonPath('meta.total', 1);

        $other = User::query()->create([
            'name' => 'Other',
            'email' => 'pfm.other@yuktione.local',
            'password' => Hash::make('Secret123!'),
            'registration_completed' => true,
        ]);
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/my/pfm/money-planner/history')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_each_pfm_slug_options_and_calculate_smoke(): void
    {
        $cases = [
            'net-worth' => ['cash' => 1000, 'loans' => 200],
            'emergency-fund' => ['monthly_expenses' => 50000, 'coverage_months' => 6, 'current_savings' => 100000],
            'financial-goal' => ['current_cost' => 500000, 'years' => 5, 'inflation_percent' => 6, 'expected_return_percent' => 10],
            'retirement' => [
                'current_age' => 35,
                'retirement_age' => 60,
                'life_expectancy' => 85,
                'current_monthly_expenses' => 60000,
                'current_assets' => 500000,
                'inflation_percent' => 6,
                'pre_retirement_return_percent' => 10,
                'post_retirement_return_percent' => 6,
            ],
            'inflation' => ['current_amount' => 100000, 'inflation_percent' => 6, 'years' => 10],
            'savings-investment' => [
                'initial_amount' => 10000,
                'contribution_amount' => 5000,
                'investment_frequency' => 'monthly',
                'expected_return_percent' => 12,
                'years' => 10,
            ],
        ];

        foreach ($cases as $slug => $body) {
            $this->getJson("/api/v1/pfm/{$slug}/options")
                ->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('currency', 'INR');

            $this->postJson("/api/v1/pfm/{$slug}/calculate", $body)
                ->assertOk()
                ->assertJsonPath('status', 'success');
        }
    }
}
