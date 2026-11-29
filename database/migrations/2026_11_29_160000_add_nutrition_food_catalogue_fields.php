<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Food Catalogue fields for regional aliases and short descriptions.
 * Does not invent or backfill nutritional values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nutrition_foods')) {
            return;
        }

        Schema::table('nutrition_foods', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_foods', 'description')) {
                $table->string('description', 500)->nullable()->after('variant');
            }
            if (! Schema::hasColumn('nutrition_foods', 'alternative_names')) {
                $table->json('alternative_names')->nullable()->after('description');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nutrition_foods')) {
            return;
        }

        Schema::table('nutrition_foods', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_foods', 'alternative_names')) {
                $table->dropColumn('alternative_names');
            }
            if (Schema::hasColumn('nutrition_foods', 'description')) {
                $table->dropColumn('description');
            }
        });
    }
};
