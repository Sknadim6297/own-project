<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('professional_plan_purchases')) {
            return;
        }

        Schema::table('professional_plan_purchases', function (Blueprint $table) {
            if (! Schema::hasColumn('professional_plan_purchases', 'is_sandbox_payment')) {
                $table->boolean('is_sandbox_payment')->default(false)->after('payment_method');
            }
        });

        if (! Schema::hasTable('cashfree_payment_orders')) {
            return;
        }

        $sandboxPurchaseIds = DB::table('cashfree_payment_orders')
            ->where('source', 'professional_plan')
            ->whereNotNull('finalized_record_id')
            ->where('status', 'finalized')
            ->pluck('finalized_record_id')
            ->filter()
            ->unique()
            ->values();

        if ($sandboxPurchaseIds->isEmpty()) {
            return;
        }

        $toMark = DB::table('professional_plan_purchases')
            ->whereIn('id', $sandboxPurchaseIds)
            ->where('payment_status', 'success')
            ->where('payment_method', 'cashfree')
            ->whereNull('start_date')
            ->whereNull('end_date')
            ->pluck('id');

        if ($toMark->isNotEmpty()) {
            DB::table('professional_plan_purchases')
                ->whereIn('id', $toMark)
                ->update(['is_sandbox_payment' => true]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('professional_plan_purchases')) {
            return;
        }

        Schema::table('professional_plan_purchases', function (Blueprint $table) {
            if (Schema::hasColumn('professional_plan_purchases', 'is_sandbox_payment')) {
                $table->dropColumn('is_sandbox_payment');
            }
        });
    }
};