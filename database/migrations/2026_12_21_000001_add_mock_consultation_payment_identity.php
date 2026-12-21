<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_checkout_intents', function (Blueprint $table) {
            $table->string('mock_order_reference', 64)->nullable()->unique();
            $table->string('mock_payment_reference', 64)->nullable()->unique();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('is_mock_payment')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('is_mock_payment'));
        Schema::table('consultation_checkout_intents', function (Blueprint $table) {
            $table->dropUnique(['mock_order_reference']);
            $table->dropUnique(['mock_payment_reference']);
            $table->dropColumn(['mock_order_reference', 'mock_payment_reference']);
        });
    }
};
