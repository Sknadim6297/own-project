<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'plan_entitlement_released_at')) {
                $table->dateTime('plan_entitlement_released_at')->nullable()->after('is_prepaid_session');
            }
            if (! Schema::hasColumn('bookings', 'plan_cancel_outcome')) {
                $table->string('plan_cancel_outcome', 24)->nullable()->after('plan_entitlement_released_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            foreach (['plan_cancel_outcome', 'plan_entitlement_released_at'] as $column) {
                if (Schema::hasColumn('bookings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};