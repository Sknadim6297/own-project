<?php

use App\Services\Payments\PaymentEnvironmentBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Re-classify rows after tightening rules (Razorpay name/ID alone no longer implies live).
     */
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'payment_environment')) {
            return;
        }

        $counts = app(PaymentEnvironmentBackfill::class)->run();
        Log::info('payment_environment_reclassification_complete', $counts);
    }

    public function down(): void
    {
        // Evidence-derived values are not reverted.
    }
};