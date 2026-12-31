<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive fields for canonical session plans and profile languages/mode.
 * Does not rewrite existing rates, bookings, or payment amounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rates')) {
            Schema::table('rates', function (Blueprint $table) {
                if (! Schema::hasColumn('rates', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('final_rate');
                }
                if (! Schema::hasColumn('rates', 'plan_code')) {
                    $table->string('plan_code', 32)->nullable()->after('session_type');
                }
            });
        }

        if (Schema::hasTable('profiles')) {
            Schema::table('profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('profiles', 'languages')) {
                    $table->string('languages', 255)->nullable()->after('experience');
                }
                if (! Schema::hasColumn('profiles', 'consultation_mode')) {
                    $table->string('consultation_mode', 64)->nullable()->after('languages');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rates')) {
            Schema::table('rates', function (Blueprint $table) {
                foreach (['is_active', 'plan_code'] as $column) {
                    if (Schema::hasColumn('rates', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('profiles')) {
            Schema::table('profiles', function (Blueprint $table) {
                foreach (['languages', 'consultation_mode'] as $column) {
                    if (Schema::hasColumn('profiles', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
