<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_checkout_intents', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('razorpay_order_id', 64)->nullable()->unique();
            $table->string('razorpay_payment_id', 64)->nullable()->unique();
            $table->unsignedBigInteger('expected_amount_paise');
            $table->char('currency', 3)->default('INR');
            $table->json('quote_snapshot');
            $table->string('status', 32)->default('creating');
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('booking_confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('consultation_gateway_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 128)->unique();
            $table->string('event_type', 64);
            $table->foreignId('checkout_intent_id')->nullable()
                ->constrained('consultation_checkout_intents')->nullOnDelete();
            $table->string('razorpay_order_id', 64)->nullable()->index();
            $table->string('razorpay_payment_id', 64)->nullable()->index();
            $table->string('gateway_status', 32)->nullable();
            $table->unsignedBigInteger('amount_paise')->nullable();
            $table->char('currency', 3)->nullable();
            $table->char('payload_sha256', 64);
            $table->timestamp('received_at');
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('consultation_checkout_intent_id')
                ->nullable()->unique('bookings_consultation_checkout_intent_unique')
                ->constrained('consultation_checkout_intents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['consultation_checkout_intent_id']);
            $table->dropUnique('bookings_consultation_checkout_intent_unique');
            $table->dropColumn('consultation_checkout_intent_id');
        });
        Schema::dropIfExists('consultation_gateway_events');
        Schema::dropIfExists('consultation_checkout_intents');
    }
};
