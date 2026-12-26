<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_checkout_intents', function (Blueprint $table) {
            $table->string('payment_gateway', 32)->nullable()->after('user_id');
            $table->string('gateway_environment', 16)->nullable()->after('payment_gateway');
            $table->string('gateway_merchant_order_id', 64)->nullable()->unique()->after('razorpay_order_id');
            $table->string('cashfree_cf_order_id', 64)->nullable()->after('gateway_merchant_order_id');
            $table->string('gateway_payment_id', 64)->nullable()->unique()->after('razorpay_payment_id');
            $table->string('payment_session_id', 512)->nullable()->after('gateway_payment_id');
            $table->timestamp('order_expires_at')->nullable()->after('payment_session_id');
        });

        Schema::table('consultation_gateway_events', function (Blueprint $table) {
            $table->string('payment_gateway', 32)->nullable()->after('event_type');
            $table->string('gateway_merchant_order_id', 64)->nullable()->index()->after('razorpay_order_id');
            $table->string('gateway_payment_id', 64)->nullable()->index()->after('razorpay_payment_id');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_gateway', 32)->nullable()->after('payment_id');
            $table->string('gateway_merchant_order_id', 64)->nullable()->after('razorpay_order_id');
            $table->string('cashfree_cf_order_id', 64)->nullable()->after('gateway_merchant_order_id');
            $table->boolean('is_sandbox_payment')->default(false)->after('is_mock_payment');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'payment_gateway',
                'gateway_merchant_order_id',
                'cashfree_cf_order_id',
                'is_sandbox_payment',
            ]);
        });

        Schema::table('consultation_gateway_events', function (Blueprint $table) {
            $table->dropColumn(['payment_gateway', 'gateway_merchant_order_id', 'gateway_payment_id']);
        });

        Schema::table('consultation_checkout_intents', function (Blueprint $table) {
            $table->dropUnique(['gateway_merchant_order_id']);
            $table->dropUnique(['gateway_payment_id']);
            $table->dropColumn([
                'payment_gateway',
                'gateway_environment',
                'gateway_merchant_order_id',
                'cashfree_cf_order_id',
                'gateway_payment_id',
                'payment_session_id',
                'order_expires_at',
            ]);
        });
    }
};