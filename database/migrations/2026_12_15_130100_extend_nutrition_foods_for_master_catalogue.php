<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive catalogue fields for the Dec 2026 Food Master List workbook.
 * Does not invent nutrient values or dietary classifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_foods')) {
            return;
        }

        Schema::table('nutrition_foods', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_foods', 'client_food_id')) {
                $table->string('client_food_id', 40)->nullable()->after('id');
                $table->unique('client_food_id');
            }
            if (! Schema::hasColumn('nutrition_foods', 'catalogue_type')) {
                $table->string('catalogue_type', 40)->nullable()->after('variant');
                $table->index('catalogue_type');
            }
            if (! Schema::hasColumn('nutrition_foods', 'food_group')) {
                $table->string('food_group', 120)->nullable()->after('catalogue_type');
                $table->index('food_group');
            }
            if (! Schema::hasColumn('nutrition_foods', 'notes')) {
                $table->text('notes')->nullable()->after('source_url');
            }
            if (! Schema::hasColumn('nutrition_foods', 'source_attribution')) {
                $table->text('source_attribution')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('nutrition_foods', 'source_license')) {
                $table->string('source_license', 80)->nullable()->after('source_attribution');
            }
            if (! Schema::hasColumn('nutrition_foods', 'is_vegetarian')) {
                // null = unknown / not supplied by source; distinct from false.
                $table->boolean('is_vegetarian')->nullable()->after('fibre_g');
            }
            if (! Schema::hasColumn('nutrition_foods', 'is_flagged')) {
                $table->boolean('is_flagged')->default(false)->after('nutrient_completeness');
            }
            if (! Schema::hasColumn('nutrition_foods', 'flag_reason')) {
                $table->text('flag_reason')->nullable()->after('is_flagged');
            }
            if (! Schema::hasColumn('nutrition_foods', 'requires_deep_fry_review')) {
                $table->boolean('requires_deep_fry_review')->default(false)->after('flag_reason');
            }
            if (! Schema::hasColumn('nutrition_foods', 'plate_composition_text')) {
                $table->text('plate_composition_text')->nullable()->after('requires_deep_fry_review');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nutrition_foods')) {
            return;
        }

        Schema::table('nutrition_foods', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_foods', 'client_food_id')) {
                $table->dropUnique(['client_food_id']);
            }
            foreach ([
                'client_food_id',
                'catalogue_type',
                'food_group',
                'notes',
                'source_attribution',
                'source_license',
                'is_vegetarian',
                'is_flagged',
                'flag_reason',
                'requires_deep_fry_review',
                'plate_composition_text',
            ] as $column) {
                if (Schema::hasColumn('nutrition_foods', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
