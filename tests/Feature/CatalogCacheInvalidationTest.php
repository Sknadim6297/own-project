<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Tool;
use App\Models\ToolCategory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogCacheInvalidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->storage();
        Service::clearCatalogCaches();
    }

    public function test_tool_and_tool_category_saves_clear_catalogue_caches(): void
    {
        Cache::put('yuktione.catalog.categories', [['stale' => true]], 300);
        Cache::put('yuktione.catalog.explore-tool-categories', [['stale' => true]], 300);
        Cache::put('yuktione.catalog.category-tool-map', [['stale' => true]], 300);
        Cache::put('yuktione.catalog.homepage-categories', [['stale' => true]], 300);
        Cache::put('yuktione.directory-stats', ['stale' => true], 300);

        $category = ToolCategory::query()->firstOrFail();
        $category->name = 'Wellbeing Updated';
        $category->save();

        $this->assertFalse(Cache::has('yuktione.catalog.categories'));
        $this->assertFalse(Cache::has('yuktione.catalog.explore-tool-categories'));
        $this->assertFalse(Cache::has('yuktione.catalog.category-tool-map'));
        $this->assertFalse(Cache::has('yuktione.catalog.homepage-categories'));
        $this->assertFalse(Cache::has('yuktione.directory-stats'));

        Cache::put('yuktione.catalog.categories', [['stale' => true]], 300);
        Cache::put('yuktione.catalog.explore-tool-categories', [['stale' => true]], 300);
        $tool = Tool::query()->firstOrFail();
        $tool->name = 'BMI Updated Title';
        $tool->save();

        $this->assertFalse(Cache::has('yuktione.catalog.categories'));
        $this->assertFalse(Cache::has('yuktione.catalog.explore-tool-categories'));
    }

    private function storage(): void
    {
        foreach (['tools', 'tool_categories'] as $table) {
            Schema::dropIfExists($table);
        }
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
            $table->string('status');
            $table->string('route_name')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_implemented')->default(false);
            $table->timestamps();
        });

        $category = ToolCategory::query()->create([
            'name' => 'Wellbeing',
            'slug' => 'wellbeing',
            'description' => 'Demo',
            'is_active' => true,
            'display_order' => 1,
        ]);
        Tool::query()->create([
            'tool_category_id' => $category->id,
            'name' => 'BMI & BMR Calculator',
            'slug' => 'bmi-bmr-calculator',
            'module_key' => 'nutrition',
            'description' => 'Estimate BMI and BMR.',
            'status' => 'active',
            'route_name' => 'tools.bmi-bmr',
            'is_implemented' => true,
            'display_order' => 1,
        ]);
    }
}
