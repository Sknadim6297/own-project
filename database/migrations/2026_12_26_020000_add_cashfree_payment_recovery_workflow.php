<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashfree_payment_orders', function (Blueprint $table) {
            $table->boolean('auto_retry_blocked')->default(false)->after('recovery_detail');
            $table->json('proposed_slot')->nullable()->after('auto_retry_blocked');
            $table->timestamp('customer_approved_at')->nullable()->after('proposed_slot');
            $table->timestamp('refund_review_at')->nullable()->after('customer_approved_at');
        });

        Schema::create('cashfree_recovery_events', function (Blueprint $table) {
            $table->id();
            $table->string('merchant_order_id', 64)->index();
            $table->string('action', 64)->index();
            $table->string('actor_type', 32)->default('system');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->text('detail')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashfree_recovery_events');
        Schema::table('cashfree_payment_orders', function (Blueprint $table) {
            $table->dropColumn([
                'auto_retry_blocked',
                'proposed_slot',
                'customer_approved_at',
                'refund_review_at',
            ]);
        });
    }
};
