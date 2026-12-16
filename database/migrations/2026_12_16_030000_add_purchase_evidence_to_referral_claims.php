<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referral_purchase_claims', function (Blueprint $table) {
            $table->string('payment_reference', 100)->nullable()->unique('ref_claim_payment_reference_unique');
            $table->string('order_reference', 100)->nullable()->index('ref_claim_order_reference_index');
            $table->timestamp('payment_evidence_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('referral_purchase_claims', function (Blueprint $table) {
            $table->dropUnique('ref_claim_payment_reference_unique');
            $table->dropIndex('ref_claim_order_reference_index');
            $table->dropColumn(['payment_reference', 'order_reference', 'payment_evidence_at']);
        });
    }
};
