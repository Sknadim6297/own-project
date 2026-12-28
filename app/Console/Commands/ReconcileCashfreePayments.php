<?php

namespace App\Console\Commands;

use App\Services\Payments\CashfreePaymentReconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ReconcileCashfreePayments extends Command
{
    protected $signature = 'cashfree:reconcile {--limit=50 : Maximum durable orders to inspect}';

    protected $description = 'Recover captured Cashfree payments that were not finalized by checkout.';

    public function handle(CashfreePaymentReconciler $reconciler): int
    {
        $lock = Cache::lock('cashfree-reconcile', 240);
        if (! $lock->get()) {
            $this->warn('Cashfree reconciliation is already running.');

            return self::SUCCESS;
        }

        try {
            $summary = $reconciler->reconcileOpenOrders((int) $this->option('limit'));
            $this->info(sprintf(
                'Checked %d, finalized %d, unpaid %d, recovery %d',
                $summary['checked'],
                $summary['finalized'],
                $summary['unpaid'],
                $summary['recovery']
            ));
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
