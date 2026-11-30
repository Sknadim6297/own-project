<?php

namespace Tests\Feature;

use App\Models\Tool;
use App\Services\CategoryCatalog;
use App\Services\ToolRegistryRegistrar;
use App\Services\ToolsCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Website /tools catalogue must match GET /api/v1/tools for mobile.
 * Counts are discovered dynamically — never hardcode expected tool totals.
 */
class WebsiteMobileCatalogueParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        app(ToolRegistryRegistrar::class)->register();

        $routes = [
            'daily-mood-check-in' => 'tools.psychology.mood',
            'digital-journal' => 'tools.psychology.journal',
            'gratitude-journal' => 'tools.psychology.gratitude',
            'career-interest-test' => 'tools.career-interest',
            'skills-strengths-assessment' => 'tools.skills-strengths',
            'bmi-bmr-calculator' => 'tools.bmi-bmr',
            'water-intake-tracker' => 'tools.water-intake',
            'weight-journey' => 'tools.weight-journey',
            'calorie-nutrition-tracker' => 'tools.nutrition',
            'tarot-reflection' => 'tools.tarot.intro',
            'parenting-stress-check' => 'tools.ps.stress-check',
            'child-routine-planner' => 'tools.ps.routine-planner',
            'parent-child-conversation-guide' => 'tools.ps.conversation-guide',
            'daily-mindfulness-calm' => 'tools.ps.mindfulness',
            'purpose-values-finder' => 'tools.ps.values-finder',
            'monthly-money-planner' => 'tools.pfm.money-planner',
            'net-worth-calculator' => 'tools.pfm.net-worth',
            'emergency-fund-calculator' => 'tools.pfm.emergency-fund',
            'financial-goal-calculator' => 'tools.pfm.financial-goal',
            'debt-emi-calculator' => 'tools.pfm.debt-emi',
            'retirement-calculator' => 'tools.pfm.retirement',
            'inflation-calculator' => 'tools.pfm.inflation',
            'savings-investment-calculator' => 'tools.pfm.savings-investment',
        ];

        foreach ($routes as $slug => $routeName) {
            if (! \Illuminate\Support\Facades\Route::has($routeName)) {
                continue;
            }
            Tool::query()->where('slug', $slug)->update([
                'status' => 'active',
                'is_implemented' => true,
                'route_name' => $routeName,
            ]);
        }
    }

    public function test_mobile_tools_match_website_public_catalogue(): void
    {
        $website = app(ToolsCatalog::class)->publicCards();
        $api = collect($this->getJson('/api/v1/tools')->assertOk()->json('tools'));

        $this->assertSame(
            $website->pluck('slug')->sort()->values()->all(),
            $api->pluck('slug')->sort()->values()->all(),
            'Mobile API tools must equal the website ToolsCatalog public set.',
        );

        foreach ($website as $card) {
            $row = $api->firstWhere('slug', $card['slug']);
            $this->assertNotNull($row, $card['slug']);
            $this->assertSame($card['name'], $row['name'], $card['slug'].' name');
            $this->assertTrue($row['in_website_catalogue'], $card['slug']);
            $this->assertSame($card['category'], $row['explore_category']['slug'] ?? null, $card['slug'].' category');
            $this->assertSame($card['hub_category'], $row['hub_category']['slug'] ?? null, $card['slug'].' hub');
        }
    }

    public function test_mobile_explore_categories_match_website_tools_chips(): void
    {
        $map = app(CategoryCatalog::class)->toolsCategoryMap();
        if ($map === []) {
            $map = ToolsCatalog::CATEGORIES;
        }

        $api = collect($this->getJson('/api/v1/tools')->assertOk()->json('explore_categories'));

        $this->assertSame(array_keys($map), $api->pluck('slug')->all());
        foreach ($map as $slug => $meta) {
            $row = $api->firstWhere('slug', $slug);
            $this->assertSame($meta['label'], $row['label'], $slug);
        }
    }

    public function test_tools_category_filter_uses_website_tools_keys_not_module_taxonomy(): void
    {
        $mental = collect($this->getJson('/api/v1/tools?category=mental-wellness')->assertOk()->json('tools'));
        $this->assertNotEmpty($mental);
        foreach ($mental as $tool) {
            $this->assertSame('mental-wellness', $tool['explore_category']['slug']);
        }

        $legacy = collect($this->getJson('/api/v1/tools?category=mental-health')->assertOk()->json('tools'));
        $this->assertSame(
            $mental->pluck('slug')->sort()->values()->all(),
            $legacy->pluck('slug')->sort()->values()->all(),
        );

        // Module taxonomy slug must not silently return an unrelated set.
        $module = collect($this->getJson('/api/v1/tools?category=psychology')->assertOk()->json('tools'));
        $this->assertTrue(
            $module->isEmpty() || $module->every(fn ($tool) => ($tool['explore_category']['slug'] ?? null) === 'psychology'),
        );
    }

    private function createSchema(): void
    {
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
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('status')->default('active');
            $table->boolean('show_on_homepage')->default(false);
            $table->boolean('show_in_explore_tools')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->string('tone')->nullable();
            $table->string('icon_name')->nullable();
            $table->string('image')->nullable();
            $table->text('short_description')->nullable();
            $table->timestamps();
        });
        Schema::create('category_tool', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_id');
            $table->unsignedBigInteger('tool_id');
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });
        Schema::create('nutrition_foods', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_catalogue_visible')->default(false);
            $table->timestamps();
        });
    }
}
