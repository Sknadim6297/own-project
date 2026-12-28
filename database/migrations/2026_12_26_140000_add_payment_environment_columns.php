<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings') && ! Schema::hasColumn('bookings', 'payment_environment')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('payment_environment', 16)->nullable()->after('is_sandbox_payment')->index();
            });
        }

        if (Schema::hasTable('additional_services') && ! Schema::hasColumn('additional_services', 'payment_environment')) {
            Schema::table('additional_services', function (Blueprint $table) {
                $table->string('payment_environment', 16)->nullable()->after('payment_method')->index();
            });
        }

        if (Schema::hasTable('event_bookings') && ! Schema::hasColumn('event_bookings', 'payment_environment')) {
            Schema::table('event_bookings', function (Blueprint $table) {
                $table->string('payment_environment', 16)->nullable()->after('payment_status')->index();
            });
        }

        if (Schema::hasTable('professional_plan_purchases') && ! Schema::hasColumn('professional_plan_purchases', 'payment_environment')) {
            Schema::table('professional_plan_purchases', function (Blueprint $table) {
                $table->string('payment_environment', 16)->nullable()->after('is_sandbox_payment')->index();
            });
        }

        if (Schema::hasTable('cashfree_payment_orders') && ! Schema::hasColumn('cashfree_payment_orders', 'gateway_environment')) {
            Schema::table('cashfree_payment_orders', function (Blueprint $table) {
                $table->string('gateway_environment', 16)->nullable()->after('currency')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['bookings', 'additional_services', 'event_bookings', 'professional_plan_purchases'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'payment_environment')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('payment_environment');
                });
            }
        }

        if (Schema::hasTable('cashfree_payment_orders') && Schema::hasColumn('cashfree_payment_orders', 'gateway_environment')) {
            Schema::table('cashfree_payment_orders', function (Blueprint $table) {
                $table->dropColumn('gateway_environment');
            });
        }
    }
};