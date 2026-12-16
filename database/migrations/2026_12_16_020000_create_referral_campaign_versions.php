<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_campaign_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->unsignedBigInteger('friend_discount_paise');
            $table->unsignedBigInteger('inviter_reward_paise');
            $table->enum('reward_trigger', ['first_purchase_completed', 'first_purchase_paid']);
            $table->unsignedBigInteger('max_credit_per_payment_paise');
            $table->unsignedInteger('monthly_reward_limit');
            $table->unsignedInteger('credit_validity_months');
            $table->timestamp('created_at')->useCurrent();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE referral_campaign_versions ADD CONSTRAINT ref_campaign_version_valid CHECK (version > 0 AND credit_validity_months > 0)');
        }

        DB::table('referral_campaign_versions')->insert([
            'version' => 1,
            'friend_discount_paise' => 10_000,
            'inviter_reward_paise' => 10_000,
            'reward_trigger' => 'first_purchase_completed',
            'max_credit_per_payment_paise' => 10_000,
            'monthly_reward_limit' => 10,
            'credit_validity_months' => 12,
        ]);

        Schema::table('referral_attributions', function (Blueprint $table) {
            $table->foreignId('campaign_version_id')->nullable()
                ->constrained('referral_campaign_versions')->restrictOnDelete();
            $table->unique(['id', 'campaign_version_id'], 'ref_attribution_campaign_unique');
        });
    }

    public function down(): void
    {
        Schema::table('referral_attributions', function (Blueprint $table) {
            $table->dropUnique('ref_attribution_campaign_unique');
            $table->dropConstrainedForeignId('campaign_version_id');
        });

        Schema::dropIfExists('referral_campaign_versions');
    }
};
