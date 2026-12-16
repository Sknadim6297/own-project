<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_purchase_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referral_attribution_id')->unique();
            $table->unsignedBigInteger('campaign_version_id');
            $table->enum('purchase_type', ['session', 'tool', 'programme']);
            $table->string('purchase_reference', 100);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['purchase_type', 'purchase_reference'], 'ref_claim_purchase_unique');
            $table->foreign(['referral_attribution_id', 'campaign_version_id'], 'ref_claim_attribution_version_fk')
                ->references(['id', 'campaign_version_id'])->on('referral_attributions')->restrictOnDelete();
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_claim_id')->unique()->constrained('referral_purchase_claims')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->enum('status', ['pending', 'earned', 'void', 'reversed'])->default('pending');
            $table->timestamp('earned_at')->nullable();
            $table->timestamps();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE referral_rewards ADD CONSTRAINT ref_reward_positive CHECK (amount_paise > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referral_purchase_claims');
    }
};
