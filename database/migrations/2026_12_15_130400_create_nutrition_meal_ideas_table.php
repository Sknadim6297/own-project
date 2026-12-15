<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuisine / meal-category idea rows from the Meal ideas worksheet (249 source rows).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nutrition_meal_ideas')) {
            return;
        }

        Schema::create('nutrition_meal_ideas', function (Blueprint $table) {
            $table->id();
            $table->string('meal_type', 20);
            $table->string('cuisine', 80);
            $table->string('client_food_id', 40);
            $table->foreignId('nutrition_food_id')->nullable()->constrained('nutrition_foods')->nullOnDelete();
            $table->string('food_name')->nullable();
            $table->string('default_measure')->nullable();
            $table->decimal('calories_kcal', 10, 4)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->index(['meal_type', 'cuisine']);
            $table->index('client_food_id');
            $table->unique(
                ['meal_type', 'cuisine', 'client_food_id'],
                'nutrition_meal_ideas_slot_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_meal_ideas');
    }
};
