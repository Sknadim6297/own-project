<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashfree_payment_orders', function (Blueprint $table) {
            $table->id();
            $table->string('merchant_order_id', 64)->unique();
            $table->string('source', 64)->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('professional_id')->nullable()->index();
            $table->unsignedInteger('expected_amount_paise');
            $table->char('currency', 3)->default('INR');
            $table->json('intent_snapshot');
            $table->string('status', 32)->default('open')->index();
            $table->string('gateway_payment_id', 64)->nullable()->unique();
            $table->string('recovery_reason', 64)->nullable();
            $table->text('recovery_detail')->nullable();
            $table->unsignedBigInteger('finalized_record_id')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cashfree_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 128)->unique();
            $table->string('event_type', 64)->nullable();
            $table->string('merchant_order_id', 64)->nullable()->index();
            $table->string('gateway_payment_id', 64)->nullable()->index();
            $table->string('status', 32)->default('received')->index();
            $table->char('payload_sha256', 64);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashfree_webhook_events');
        Schema::dropIfExists('cashfree_payment_orders');
    }
};
