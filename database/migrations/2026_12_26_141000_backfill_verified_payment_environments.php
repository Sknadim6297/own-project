<?php

use App\Services\Payments\PaymentEnvironmentBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        $counts = app(PaymentEnvironmentBackfill::class)->run();
        Log::info('payment_environment_backfill_complete', $counts);
    }

    public function down(): void
    {
        // Non-destructive: classification is evidence-derived; down does not revert amounts or statuses.
    }
};