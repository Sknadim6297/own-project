<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-controlled customer hub visibility: hide category chips with zero bookable experts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('expert_categories')) {
            return;
        }

        if (! Schema::hasColumn('expert_categories', 'hide_when_empty')) {
            Schema::table('expert_categories', function (Blueprint $table) {
                $table->boolean('hide_when_empty')->default(true)->after('show_on_customer');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('expert_categories') && Schema::hasColumn('expert_categories', 'hide_when_empty')) {
            Schema::table('expert_categories', function (Blueprint $table) {
                $table->dropColumn('hide_when_empty');
            });
        }
    }
};
