<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'plan_cancel_actor')) {
                    $table->string('plan_cancel_actor', 32)->nullable()->after('plan_cancel_outcome');
                }
                if (! Schema::hasColumn('bookings', 'plan_cancel_reason')) {
                    $table->text('plan_cancel_reason')->nullable()->after('plan_cancel_actor');
                }
                if (! Schema::hasColumn('bookings', 'plan_no_show_recorded_at')) {
                    $table->dateTime('plan_no_show_recorded_at')->nullable()->after('plan_cancel_reason');
                }
                if (! Schema::hasColumn('bookings', 'plan_no_show_actor')) {
                    $table->string('plan_no_show_actor', 32)->nullable()->after('plan_no_show_recorded_at');
                }
            });
        }

        if (! Schema::hasTable('prepaid_plan_settlement_reviews')) {
            Schema::create('prepaid_plan_settlement_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('session_plan_purchase_id');
                $table->unsignedBigInteger('booking_id');
                $table->string('context', 48);
                $table->text('reason')->nullable();
                $table->string('status', 24)->default('pending_review');
                $table->string('created_by_type', 24);
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestamps();
                $table->index(['session_plan_purchase_id', 'status'], 'prepaid_settle_purchase_status');
                $table->unique(['booking_id', 'context'], 'prepaid_settle_booking_ctx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prepaid_plan_settlement_reviews');
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                foreach (['plan_no_show_actor', 'plan_no_show_recorded_at', 'plan_cancel_reason', 'plan_cancel_actor'] as $column) {
                    if (Schema::hasColumn('bookings', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};