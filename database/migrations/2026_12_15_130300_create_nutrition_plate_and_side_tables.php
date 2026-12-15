<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plate component lines and optional side-dish relationships.
 * Plate totals live on the plate food row; components are descriptive and must not be double-counted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_plate_components')) {
            Schema::create('nutrition_plate_components', function (Blueprint $table) {
                $table->id();
                $table->foreignId('plate_food_id')->constrained('nutrition_foods')->cascadeOnDelete();
                $table->string('plate_client_food_id', 40)->nullable()->index();
                $table->foreignId('component_food_id')->nullable()->constrained('nutrition_foods')->nullOnDelete();
                $table->string('component_client_food_id', 40)->nullable()->index();
                $table->string('component_name')->nullable();
                $table->string('quantity_text')->nullable();
                $table->decimal('quantity', 10, 4)->nullable();
                $table->string('unit', 40)->nullable();
                $table->decimal('grams_equivalent', 12, 4)->nullable();
                $table->text('line_text')->nullable();
                $table->unsignedInteger('display_order')->default(0);
                $table->timestamps();

                $table->index(['plate_food_id', 'display_order']);
            });
        }

        if (! Schema::hasTable('nutrition_food_side_options')) {
            Schema::create('nutrition_food_side_options', function (Blueprint $table) {
                $table->id();
                $table->foreignId('nutrition_food_id')->constrained('nutrition_foods')->cascadeOnDelete();
                $table->string('food_client_food_id', 40)->nullable()->index();
                $table->foreignId('side_food_id')->nullable()->constrained('nutrition_foods')->nullOnDelete();
                $table->string('side_client_food_id', 40)->nullable()->index();
                $table->unsignedInteger('display_order')->default(0);
                $table->timestamps();

                $table->unique(
                    ['nutrition_food_id', 'side_client_food_id'],
                    'nutrition_food_side_food_side_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_food_side_options');
        Schema::dropIfExists('nutrition_plate_components');
    }
};
