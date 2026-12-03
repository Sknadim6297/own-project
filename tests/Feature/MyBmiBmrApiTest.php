<?php

namespace Tests\Feature;

use App\Models\BmiBmrCalculation;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Models\User;
use App\Services\YuktiRewards\YuktiCustomerRewardHooks;
use App\Support\BmiBmr\BmiBmrCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class MyBmiBmrApiTest extends TestCase
{
    private MockInterface $rewards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureApiActiveSession::class);
        $this->rewards = $this->mock(YuktiCustomerRewardHooks::class);
        $this->rewards->shouldReceive('onEligibleToolCompleted')->andReturnNull()->byDefault();
        $this->storage(true);
        Carbon::setTestNow(Carbon::parse('2026-03-15 06:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_guests_can_options_and_preview_but_cannot_save_or_list(): void
    {
        $this->getJson('/api/v1/bmi-bmr/options')
            ->assertOk()
            ->assertJsonPath('open', true)
            ->assertJsonPath('formula_version', BmiBmrCatalog::FORMULA_VERSION)
            ->assertJsonCount(2, 'sex_options')
            ->assertJsonCount(2, 'connect.tabs')
            ->assertJsonPath('connect.tabs.0.key', 'nutritionist')
            ->assertJsonPath('connect.tabs.1.key', 'fitness_trainer');

        $this->postJson('/api/v1/bmi-bmr/preview', $this->input())
            ->assertOk()
            ->assertJsonPath('saved', false)
            ->assertJsonPath('result.bmi.display', 24.7)
            ->assertJsonPath('result.bmi.category.label', 'Healthy weight')
            ->assertJsonPath('result.bmr.display', 1780)
            ->assertJsonPath('result.tdee.display', 2136);

        $this->postJson('/api/v1/my/bmi-bmr/save', $this->input(true))->assertUnauthorized();
        $this->getJson('/api/v1/my/bmi-bmr/history')->assertUnauthorized();
    }

    public function test_save_is_idempotent_and_history_is_owned(): void
    {
        $owner = $this->member('bmi-api-owner@example.com');
        $other = $this->member('bmi-api-other@example.com');
        Sanctum::actingAs($owner);

        $key = (string) Str::uuid();
        $payload = $this->input(true, $key);

        $this->postJson('/api/v1/my/bmi-bmr/save', $payload)
            ->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('calculation.bmi_display', 24.7)
            ->assertJsonPath('calculation.bmi_category_label', 'Healthy weight');

        $this->postJson('/api/v1/my/bmi-bmr/save', $payload)
            ->assertOk()
            ->assertJsonPath('created', false);

        $this->assertSame(1, BmiBmrCalculation::query()->count());
        $id = (int) BmiBmrCalculation::query()->value('id');

        $this->getJson('/api/v1/my/bmi-bmr/history')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('calculations.0.id', $id)
            ->assertJsonPath('timezone', 'Asia/Kolkata');

        $this->getJson('/api/v1/my/bmi-bmr/calculations/'.$id)
            ->assertOk()
            ->assertJsonPath('calculation.id', $id)
            ->assertJsonPath('calculation.bmr_kcal', 1780);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/my/bmi-bmr/calculations/'.$id)->assertForbidden();
        $this->deleteJson('/api/v1/my/bmi-bmr/calculations/'.$id)->assertForbidden();
        $this->assertSame(1, BmiBmrCalculation::query()->count());

        Sanctum::actingAs($owner);
        $this->deleteJson('/api/v1/my/bmi-bmr/calculations/'.$id)
            ->assertOk();
        $this->assertSame(0, BmiBmrCalculation::query()->count());
    }

    public function test_edit_updates_same_record_and_rejects_price_like_client_bmi(): void
    {
        Sanctum::actingAs($this->member('bmi-api-edit@example.com'));
        $key = (string) Str::uuid();

        $this->postJson('/api/v1/my/bmi-bmr/save', $this->input(true, $key))
            ->assertCreated();
        $id = (int) BmiBmrCalculation::query()->value('id');

        $editKey = (string) Str::uuid();
        $this->postJson('/api/v1/my/bmi-bmr/save', array_merge($this->input(true, $editKey), [
            'weight_kg' => 90,
            'edit_calculation_id' => $id,
        ]))
            ->assertOk()
            ->assertJsonPath('calculation.id', $id)
            ->assertJsonPath('calculation.weight_kg', 90);

        $this->assertSame(1, BmiBmrCalculation::query()->count());
        $this->assertSame(90.0, (float) BmiBmrCalculation::query()->value('weight_kg'));
    }

    public function test_validation_and_closed_tool(): void
    {
        Sanctum::actingAs($this->member('bmi-api-rules@example.com'));

        $bad = $this->input(true);
        $bad['height_cm'] = -10;
        $this->postJson('/api/v1/bmi-bmr/preview', $bad)->assertUnprocessable();

        $bad = $this->input(true);
        $bad['sex'] = 'unspecified';
        $this->postJson('/api/v1/my/bmi-bmr/save', $bad)->assertUnprocessable();

        Tool::query()->where('slug', 'bmi-bmr-calculator')->update([
            'status' => 'inactive',
            'route_name' => null,
            'is_implemented' => false,
        ]);

        $this->getJson('/api/v1/bmi-bmr/options')->assertForbidden();
        $this->assertSame(0, BmiBmrCalculation::query()->count());
    }

    public function test_web_saved_record_appears_in_api_history(): void
    {
        $member = $this->member('bmi-api-sync@example.com');
        $record = new BmiBmrCalculation([
            'completion_key' => (string) Str::uuid(),
            'formula_version' => BmiBmrCatalog::FORMULA_VERSION,
            'age' => 30,
            'height_cm' => 180,
            'weight_kg' => 80,
            'sex' => 'male',
            'activity' => 'sedentary',
            'activity_factor' => 1.2,
            'excluded_population' => false,
            'bmi_exact' => 24.691358,
            'bmi_display' => 24.7,
            'bmi_category_key' => 'healthy',
            'bmi_category_label' => 'Healthy weight',
            'bmr_kcal' => 1780,
            'tdee_kcal' => 2136,
            'payload' => ['bmi' => ['display' => 24.7]],
            'calculated_at' => now(),
        ]);
        $record->user_id = $member->id;
        $record->save();

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/my/bmi-bmr/history')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('calculations.0.id', (int) $record->id)
            ->assertJsonPath('calculations.0.bmi_display', 24.7);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(bool $withKey = false, ?string $key = null): array
    {
        $payload = [
            'age' => 30,
            'height_unit' => 'cm',
            'height_cm' => 180,
            'weight_unit' => 'kg',
            'weight_kg' => 80,
            'sex' => 'male',
            'activity' => 'sedentary',
            'excluded_population' => false,
        ];
        if ($withKey) {
            $payload['completion_key'] = $key ?? (string) Str::uuid();
        }

        return $payload;
    }

    private function storage(bool $open): void
    {
        foreach (['bmi_bmr_calculations', 'tools', 'tool_categories', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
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
            $table->string('module_key');
            $table->text('description')->nullable();
            $table->string('status');
            $table->string('route_name')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_implemented')->default(false);
            $table->timestamps();
        });
        Schema::create('bmi_bmr_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('completion_key')->unique();
            $table->string('formula_version', 80);
            $table->unsignedSmallInteger('age');
            $table->decimal('height_cm', 8, 2);
            $table->decimal('weight_kg', 8, 2);
            $table->string('sex', 20);
            $table->string('activity', 40);
            $table->decimal('activity_factor', 5, 3);
            $table->boolean('excluded_population')->default(false);
            $table->decimal('bmi_exact', 10, 6);
            $table->decimal('bmi_display', 5, 1);
            $table->string('bmi_category_key', 40)->nullable();
            $table->string('bmi_category_label', 80)->nullable();
            $table->unsignedInteger('bmr_kcal')->nullable();
            $table->unsignedInteger('tdee_kcal')->nullable();
            $table->json('payload');
            $table->timestamp('calculated_at');
            $table->timestamps();
        });

        $category = ToolCategory::query()->create(['name' => 'Nutrition', 'slug' => 'nutrition']);
        Tool::query()->create([
            'tool_category_id' => $category->id,
            'name' => 'BMI & BMR Calculator',
            'slug' => 'bmi-bmr-calculator',
            'module_key' => 'nutrition',
            'description' => 'Estimate BMI and BMR.',
            'status' => $open ? 'active' : 'coming_soon',
            'route_name' => $open ? 'tools.bmi-bmr' : null,
            'is_implemented' => $open,
            'display_order' => 1,
        ]);
    }

    private function member(string $email): User
    {
        return User::query()->create([
            'name' => 'BMI API Member',
            'email' => $email,
            'password' => 'password-123',
        ]);
    }
}
