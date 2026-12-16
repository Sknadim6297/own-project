<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('referral_credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('referral_credit_accounts')->restrictOnDelete();
            $table->foreignId('referral_reward_id')->nullable()->unique()->constrained('referral_rewards')->restrictOnDelete();
            $table->enum('kind', ['grant', 'spend', 'expire', 'restore', 'reversal']);
            $table->unsignedBigInteger('amount_paise');
            $table->string('idempotency_key', 150)->unique();
            $table->string('source_type', 40);
            $table->string('source_reference', 100);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['id', 'account_id'], 'ref_credit_entry_account_unique');
            $table->unique(['account_id', 'kind', 'source_type', 'source_reference'], 'ref_credit_entry_source_unique');
            $table->index(['account_id', 'created_at', 'id'], 'ref_credit_history_index');
        });

        Schema::create('referral_credit_lots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('grant_entry_id')->unique();
            $table->timestamp('expires_at');

            $table->unique(['id', 'account_id'], 'ref_credit_lot_account_unique');
            $table->index(['account_id', 'expires_at', 'id'], 'ref_credit_lot_expiry_index');
            $table->foreign(['grant_entry_id', 'account_id'], 'ref_credit_lot_grant_fk')
                ->references(['id', 'account_id'])->on('referral_credit_entries')->restrictOnDelete();
        });

        Schema::create('referral_credit_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('entry_id');
            $table->unsignedBigInteger('lot_id');
            $table->unsignedBigInteger('amount_paise');

            $table->unique(['entry_id', 'lot_id'], 'ref_credit_allocation_entry_lot_unique');
            $table->foreign(['entry_id', 'account_id'], 'ref_credit_allocation_entry_fk')
                ->references(['id', 'account_id'])->on('referral_credit_entries')->restrictOnDelete();
            $table->foreign(['lot_id', 'account_id'], 'ref_credit_allocation_lot_fk')
                ->references(['id', 'account_id'])->on('referral_credit_lots')->restrictOnDelete();
        });

        Schema::create('referral_credit_reservations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('lot_id');
            $table->string('checkout_reference', 100);
            $table->unsignedBigInteger('amount_paise');
            $table->enum('status', ['held', 'released', 'consumed'])->default('held');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'checkout_reference', 'lot_id'], 'ref_credit_hold_checkout_lot_unique');
            $table->index(['lot_id', 'account_id', 'status'], 'ref_credit_lot_hold_status_index');
            $table->foreign(['lot_id', 'account_id'], 'ref_credit_hold_lot_fk')
                ->references(['id', 'account_id'])->on('referral_credit_lots')->restrictOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE referral_credit_entries ADD CONSTRAINT ref_credit_entry_valid CHECK (
                amount_paise > 0 AND ((kind = 'grant' AND referral_reward_id IS NOT NULL)
                OR (kind <> 'grant' AND referral_reward_id IS NULL)))");
            DB::statement('ALTER TABLE referral_credit_allocations ADD CONSTRAINT ref_credit_allocation_positive CHECK (amount_paise > 0)');
            DB::statement('ALTER TABLE referral_credit_reservations ADD CONSTRAINT ref_credit_hold_positive CHECK (amount_paise > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_credit_reservations');
        Schema::dropIfExists('referral_credit_allocations');
        Schema::dropIfExists('referral_credit_lots');
        Schema::dropIfExists('referral_credit_entries');
        Schema::dropIfExists('referral_credit_accounts');
    }
};
