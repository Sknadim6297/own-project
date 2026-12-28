<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ReportPaymentEnvironments extends Command
{
    protected $signature = 'payments:environment-report';

    protected $description = 'Summarize verified payment_environment classification counts (read-only).';

    public function handle(): int
    {
        $tables = [
            'bookings' => 'Bookings',
            'additional_services' => 'Additional services',
            'event_bookings' => 'Event bookings',
            'professional_plan_purchases' => 'Plan purchases',
            'cashfree_payment_orders' => 'Cashfree orders',
        ];

        foreach ($tables as $table => $label) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'payment_environment') && $table !== 'cashfree_payment_orders') {
                if ($table === 'cashfree_payment_orders' && Schema::hasTable($table) && Schema::hasColumn($table, 'gateway_environment')) {
                    $this->reportCashfreeOrders();
                }

                continue;
            }

            if (! Schema::hasColumn($table, 'payment_environment')) {
                continue;
            }

            $this->info($label);
            $rows = \DB::table($table)
                ->selectRaw('payment_environment, COUNT(*) as total')
                ->groupBy('payment_environment')
                ->orderBy('payment_environment')
                ->get();

            if ($rows->isEmpty()) {
                $this->line('  (no rows)');

                continue;
            }

            foreach ($rows as $row) {
                $env = $row->payment_environment ?: PaymentEnvironment::UNKNOWN;
                $this->line(sprintf('  %-10s %d', $env, (int) $row->total));
            }
        }

        return self::SUCCESS;
    }

    private function reportCashfreeOrders(): void
    {
        $this->info('Cashfree orders (gateway_environment column)');
        $rows = \DB::table('cashfree_payment_orders')
            ->selectRaw('gateway_environment, COUNT(*) as total')
            ->groupBy('gateway_environment')
            ->orderBy('gateway_environment')
            ->get();
        foreach ($rows as $row) {
            $env = $row->gateway_environment ?: 'unclassified';
            $this->line(sprintf('  %-12s %d', $env, (int) $row->total));
        }
    }
}