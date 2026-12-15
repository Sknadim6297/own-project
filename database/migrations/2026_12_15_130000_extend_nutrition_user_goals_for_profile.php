<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive profile fields for My Target. Legacy goal rows remain valid (nullable).
 * Full server-side calculation is deferred to Step 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_user_goals')) {
            return;
        }

        Schema::table('nutrition_user_goals', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_user_goals', 'sex')) {
                $table->string('sex', 1)->nullable()->after('user_id');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'age')) {
                $table->unsignedTinyInteger('age')->nullable()->after('sex');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'height_cm')) {
                $table->decimal('height_cm', 6, 2)->nullable()->after('age');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'weight_kg')) {
                $table->decimal('weight_kg', 6, 2)->nullable()->after('height_cm');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'activity_level')) {
                $table->string('activity_level', 20)->nullable()->after('weight_kg');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'target_mode')) {
                $table->string('target_mode', 20)->nullable()->after('activity_level');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'bmr_kcal')) {
                $table->decimal('bmr_kcal', 10, 2)->nullable()->after('target_mode');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'recommended_calories_kcal')) {
                $table->unsignedInteger('recommended_calories_kcal')->nullable()->after('bmr_kcal');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'bmi')) {
                $table->decimal('bmi', 5, 2)->nullable()->after('fat_g');
            }
            if (! Schema::hasColumn('nutrition_user_goals', 'bmi_classification')) {
                $table->string('bmi_classification', 40)->nullable()->after('bmi');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nutrition_user_goals')) {
            return;
        }

        Schema::table('nutrition_user_goals', function (Blueprint $table) {
            foreach ([
                'sex',
                'age',
                'height_cm',
                'weight_kg',
                'activity_level',
                'target_mode',
                'bmr_kcal',
                'recommended_calories_kcal',
                'bmi',
                'bmi_classification',
            ] as $column) {
                if (Schema::hasColumn('nutrition_user_goals', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
