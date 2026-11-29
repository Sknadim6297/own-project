<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Services\CategoryHub;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CategoryDetailHeaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('services')) {
            Schema::create('services', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('status')->default('active');
                $table->boolean('show_on_homepage')->default(false);
                $table->boolean('show_in_explore_tools')->default(false);
                $table->unsignedInteger('display_order')->default(0);
                $table->string('tone')->nullable();
                $table->string('icon_name')->nullable();
                $table->json('discovery_needles')->nullable();
                $table->text('short_description')->nullable();
                $table->text('meta_description')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_category_header_uses_short_description_not_duplicate_name(): void
    {
        Service::query()->create([
            'name' => 'Mental Wellness',
            'slug' => 'mental-wellness',
            'status' => 'active',
            'show_on_homepage' => true,
            'show_in_explore_tools' => true,
            'display_order' => 1,
            'discovery_needles' => ['mental'],
            'short_description' => 'Support for a calmer, stronger you.',
            'meta_description' => 'Mental Wellness',
        ]);
        Service::clearCatalogCaches();

        $payload = app(CategoryHub::class)->show('mental-wellness', 'tools');
        $html = view('frontend.sections.partials.category-detail-header', [
            'category' => $payload['category'],
            'tabs' => $payload['tabs'],
            'counts' => $payload['counts'],
            'tab' => $payload['tab'],
        ])->render();

        $this->assertSame('Support for a calmer, stronger you.', $payload['category']['description']);
        $this->assertStringContainsString('yk-cat-head', $html);
        $this->assertStringContainsString('Support for a calmer, stronger you.', $html);
        $this->assertStringContainsString('yk-cat-head__tab', $html);
        $this->assertStringContainsString('Tools', $html);
        $this->assertStringContainsString('Experts', $html);
        $this->assertStringContainsString('Programmes', $html);
        $this->assertStringContainsString('All Categories', $html);

        // Lead must not simply repeat the heading once more.
        $this->assertSame(1, substr_count($html, 'Support for a calmer, stronger you.'));
    }

    public function test_category_header_falls_back_to_brand_tagline_when_copy_missing(): void
    {
        Service::query()->create([
            'name' => 'Nutrition',
            'slug' => 'nutrition',
            'status' => 'active',
            'display_order' => 2,
            'discovery_needles' => ['nutrition'],
            'short_description' => null,
            'meta_description' => null,
        ]);
        Service::clearCatalogCaches();

        $payload = app(CategoryHub::class)->show('nutrition', 'experts');

        $this->assertNotSame('Nutrition', $payload['category']['description']);
        $this->assertNotSame('', $payload['category']['description']);
        $this->assertStringContainsString('Fuel and movement', $payload['category']['description']);
    }
}
