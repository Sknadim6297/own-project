<?php

namespace Tests\Feature;

use App\Models\Tool;
use App\Models\ToolCategory;
use App\Support\ParentingSpirituality\PsCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApiV1RoutineScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
            \App\Http\Middleware\EnsureApiActiveSession::class,
        ]);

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

        $category = ToolCategory::query()->create([
            'name' => 'Mental Wellness',
            'slug' => 'mental-wellness',
            'is_active' => true,
            'display_order' => 1,
        ]);

        $meta = PsCatalog::tool('child-routine-planner');
        Tool::query()->create([
            'tool_category_id' => $category->id,
            'name' => $meta['name'],
            'slug' => 'child-routine-planner',
            'module_key' => $meta['module_key'] ?? 'parenting',
            'description' => $meta['description'],
            'icon' => $meta['icon'] ?? null,
            'access_type' => 'free',
            'status' => 'active',
            'display_order' => 1,
            'route_name' => $meta['route'],
            'is_implemented' => true,
        ]);
    }

    public function test_guest_can_update_schedule_with_edited_blocks(): void
    {
        $inputs = [
            'planner_mode' => 'auto',
            'child_age' => 8,
            'day_type' => 'holiday',
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'study_minutes' => 40,
            'play_minutes' => 60,
            'screen_minutes' => 30,
            'family_minutes' => 45,
        ];

        $first = $this->postJson('/api/v1/ps/routine-planner/calculate', $inputs);
        $first->assertOk()->assertJsonPath('status', 'success');

        $blocks = $first->json('result.blocks');
        $this->assertIsArray($blocks);
        $this->assertNotEmpty($blocks);

        $blocks[0]['label'] = 'Quiet reading time';

        $updated = $this->postJson('/api/v1/ps/routine-planner/update-schedule', [
            'completion_key' => $first->json('completion_key'),
            'inputs' => $first->json('inputs'),
            'blocks' => $blocks,
        ]);

        $updated->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('result.schedule_customized', true);
    }
}
