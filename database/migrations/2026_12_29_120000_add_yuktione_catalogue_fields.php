<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive catalogue fields for the 9×45 HTML service catalogue.
 * Safe rollback: drop columns only; never drops rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services') && ! Schema::hasColumn('services', 'booking_mode')) {
            Schema::table('services', function (Blueprint $table) {
                $table->string('booking_mode', 32)->nullable()->after('is_bookable');
            });
        }

        if (Schema::hasTable('sub_services') && ! Schema::hasColumn('sub_services', 'whatsapp_code')) {
            Schema::table('sub_services', function (Blueprint $table) {
                $table->string('whatsapp_code', 16)->nullable()->after('slug');
            });
        }

        if (Schema::hasTable('expert_categories') && ! Schema::hasColumn('expert_categories', 'booking_mode')) {
            Schema::table('expert_categories', function (Blueprint $table) {
                $table->string('booking_mode', 32)->nullable()->after('slug');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('services') && Schema::hasColumn('services', 'booking_mode')) {
            Schema::table('services', function (Blueprint $table) {
                $table->dropColumn('booking_mode');
            });
        }
        if (Schema::hasTable('sub_services') && Schema::hasColumn('sub_services', 'whatsapp_code')) {
            Schema::table('sub_services', function (Blueprint $table) {
                $table->dropColumn('whatsapp_code');
            });
        }
        if (Schema::hasTable('expert_categories') && Schema::hasColumn('expert_categories', 'booking_mode')) {
            Schema::table('expert_categories', function (Blueprint $table) {
                $table->dropColumn('booking_mode');
            });
        }
    }
};