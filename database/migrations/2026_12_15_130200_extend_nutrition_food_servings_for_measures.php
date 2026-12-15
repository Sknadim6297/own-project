<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Measures-worksheet fields. Grams and millilitres stay distinct.
 * Measure-level nutrient snapshots are optional (e.g. plates with no gram weight).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_food_servings')) {
            return;
        }

        Schema::table('nutrition_food_servings', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_food_servings', 'client_food_id')) {
                $table->string('client_food_id', 40)->nullable()->after('nutrition_food_id');
                $table->index('client_food_id');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'measure_label')) {
                $table->string('measure_label')->nullable()->after('label');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'equivalent_amount')) {
                // Numeric value from "Grams (g or ml)" — unit decided by equivalent_unit.
                $table->decimal('equivalent_amount', 12, 4)->nullable()->after('grams_equivalent');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'equivalent_unit')) {
                // 'g' or 'ml' only; never treat as interchangeable.
                $table->string('equivalent_unit', 8)->nullable()->after('equivalent_amount');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'is_default')) {
                $table->boolean('is_default')->default(false)->after('equivalent_unit');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'calories_kcal')) {
                $table->decimal('calories_kcal', 10, 4)->nullable()->after('is_default');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'protein_g')) {
                $table->decimal('protein_g', 10, 4)->nullable()->after('calories_kcal');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'carbs_g')) {
                $table->decimal('carbs_g', 10, 4)->nullable()->after('protein_g');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'fat_g')) {
                $table->decimal('fat_g', 10, 4)->nullable()->after('carbs_g');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'fibre_g')) {
                $table->decimal('fibre_g', 10, 4)->nullable()->after('fat_g');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'source_type')) {
                $table->string('source_type', 40)->nullable()->after('fibre_g');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'source_metadata')) {
                $table->json('source_metadata')->nullable()->after('source_type');
            }
            if (! Schema::hasColumn('nutrition_food_servings', 'display_order')) {
                $table->unsignedInteger('display_order')->default(0)->after('source_metadata');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nutrition_food_servings')) {
            return;
        }

        Schema::table('nutrition_food_servings', function (Blueprint $table) {
            foreach ([
                'client_food_id',
                'measure_label',
                'equivalent_amount',
                'equivalent_unit',
                'is_default',
                'calories_kcal',
                'protein_g',
                'carbs_g',
                'fat_g',
                'fibre_g',
                'source_type',
                'source_metadata',
                'display_order',
            ] as $column) {
                if (Schema::hasColumn('nutrition_food_servings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
