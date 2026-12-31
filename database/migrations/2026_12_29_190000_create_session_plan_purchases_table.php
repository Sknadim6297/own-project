<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive customer session-plan entitlements. Historical bookings are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('session_plan_purchases')) {
            Schema::create('session_plan_purchases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('professional_id');
                $table->unsignedBigInteger('rate_id')->nullable();
                $table->string('plan_code', 32)->nullable();
                $table->string('plan_name', 64);
                $table->string('duration', 32)->nullable();
                $table->unsignedSmallInteger('session_count');
                $table->unsignedSmallInteger('sessions_used')->default(0);
                $table->decimal('package_price', 10, 2);
                $table->decimal('paid_amount', 10, 2);
                $table->string('payment_reference', 80);
                $table->string('gateway_merchant_order_id', 80)->nullable();
                $table->string('payment_id', 80)->nullable();
                $table->unsignedBigInteger('consultation_checkout_intent_id')->nullable();
                $table->unsignedBigInteger('first_booking_id')->nullable();
                // DATETIME (not TIMESTAMP) — MariaDB rejects implicit TIMESTAMP defaults (SQLSTATE 1067).
                $table->dateTime('valid_from');
                $table->dateTime('valid_till');
                $table->string('status', 24)->default('active');
                $table->boolean('is_mock_payment')->default(false);
                $table->boolean('is_sandbox_payment')->default(false);
                $table->timestamps();

                $table->unique('payment_reference');
                $table->unique('gateway_merchant_order_id');
                $table->index(['user_id', 'professional_id']);
                $table->index(['professional_id', 'status']);
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'session_plan_purchase_id')) {
                    $table->unsignedBigInteger('session_plan_purchase_id')->nullable()->after('plan_type');
                }
                if (! Schema::hasColumn('bookings', 'session_plan_index')) {
                    $table->unsignedSmallInteger('session_plan_index')->nullable()->after('session_plan_purchase_id');
                }
                if (! Schema::hasColumn('bookings', 'is_prepaid_session')) {
                    $table->boolean('is_prepaid_session')->default(false)->after('session_plan_index');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                foreach (['is_prepaid_session', 'session_plan_index', 'session_plan_purchase_id'] as $column) {
                    if (Schema::hasColumn('bookings', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('session_plan_purchases');
    }
};
