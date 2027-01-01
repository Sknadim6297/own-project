<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('additional_services')) {
            return;
        }

        Schema::table('additional_services', function (Blueprint $table) {
            if (! Schema::hasColumn('additional_services', 'service_date')) {
                $table->date('service_date')->nullable()->after('reason');
            }
            if (! Schema::hasColumn('additional_services', 'service_start_time')) {
                $table->time('service_start_time')->nullable()->after('service_date');
            }
            if (! Schema::hasColumn('additional_services', 'service_end_time')) {
                $table->time('service_end_time')->nullable()->after('service_start_time');
            }
            if (! Schema::hasColumn('additional_services', 'removed_at')) {
                $table->timestamp('removed_at')->nullable()->after('user_completion_date');
            }
            if (! Schema::hasColumn('additional_services', 'removed_by')) {
                $table->string('removed_by', 32)->nullable()->after('removed_at');
            }
            if (! Schema::hasColumn('additional_services', 'removal_reason')) {
                $table->text('removal_reason')->nullable()->after('removed_by');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('additional_services')) {
            return;
        }

        Schema::table('additional_services', function (Blueprint $table) {
            foreach (['removal_reason', 'removed_by', 'removed_at', 'service_end_time', 'service_start_time', 'service_date'] as $column) {
                if (Schema::hasColumn('additional_services', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};