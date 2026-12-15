<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day save/history structure and additive meal-entry fields.
 * Nutrient snapshots on entries already exist; day logs store target snapshots + saved status.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_day_logs')) {
            Schema::create('nutrition_day_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('tracking_date');
                $table->boolean('is_saved')->default(false);
                $table->unsignedInteger('calories_target_snapshot')->nullable();
                $table->decimal('protein_target_snapshot', 10, 2)->nullable();
                $table->decimal('carbs_target_snapshot', 10, 2)->nullable();
                $table->decimal('fat_target_snapshot', 10, 2)->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'tracking_date']);
                $table->index(['user_id', 'is_saved', 'tracking_date']);
            });
        }

        if (! Schema::hasTable('nutrition_meal_entries')) {
            return;
        }

        Schema::table('nutrition_meal_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_meal_entries', 'tracking_date')) {
                $table->date('tracking_date')->nullable()->after('meal_type');
                $table->index(['user_id', 'tracking_date', 'meal_type']);
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'nutrition_food_serving_id')) {
                $table->foreignId('nutrition_food_serving_id')->nullable()->after('nutrition_food_id')
                    ->constrained('nutrition_food_servings')->nullOnDelete();
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'nutrition_user_pack_food_id')) {
                $table->foreignId('nutrition_user_pack_food_id')->nullable()->after('nutrition_food_serving_id')
                    ->constrained('nutrition_user_pack_foods')->nullOnDelete();
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'parent_entry_id')) {
                $table->foreignId('parent_entry_id')->nullable()->after('nutrition_user_pack_food_id')
                    ->constrained('nutrition_meal_entries')->nullOnDelete();
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'serving_label_snapshot')) {
                $table->string('serving_label_snapshot')->nullable()->after('brand_snapshot');
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'portion_ml')) {
                // Distinct from portion_grams; never treat ml as grams.
                $table->decimal('portion_ml', 10, 4)->nullable()->after('portion_grams');
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'calories_target_snapshot')) {
                $table->unsignedInteger('calories_target_snapshot')->nullable()->after('incomplete_nutrients');
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'protein_target_snapshot')) {
                $table->decimal('protein_target_snapshot', 10, 2)->nullable()->after('calories_target_snapshot');
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'carbs_target_snapshot')) {
                $table->decimal('carbs_target_snapshot', 10, 2)->nullable()->after('protein_target_snapshot');
            }
            if (! Schema::hasColumn('nutrition_meal_entries', 'fat_target_snapshot')) {
                $table->decimal('fat_target_snapshot', 10, 2)->nullable()->after('carbs_target_snapshot');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('nutrition_meal_entries')) {
            Schema::table('nutrition_meal_entries', function (Blueprint $table) {
                foreach ([
                    'nutrition_food_serving_id',
                    'nutrition_user_pack_food_id',
                    'parent_entry_id',
                ] as $fk) {
                    if (Schema::hasColumn('nutrition_meal_entries', $fk)) {
                        $table->dropConstrainedForeignId($fk);
                    }
                }
                foreach ([
                    'tracking_date',
                    'serving_label_snapshot',
                    'portion_ml',
                    'calories_target_snapshot',
                    'protein_target_snapshot',
                    'carbs_target_snapshot',
                    'fat_target_snapshot',
                ] as $column) {
                    if (Schema::hasColumn('nutrition_meal_entries', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('nutrition_day_logs');
    }
};
