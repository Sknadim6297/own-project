<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('profiles')) {
            return;
        }

        Schema::table('profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
                $table->boolean('catalogue_mapping_locked')->default(false)->after('consultation_service_id');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('profiles') && Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            Schema::table('profiles', function (Blueprint $table) {
                $table->dropColumn('catalogue_mapping_locked');
            });
        }
    }
};