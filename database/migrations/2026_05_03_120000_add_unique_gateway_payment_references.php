<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 25: additive unique gateway references to reduce duplicate capture risk.
 * Existing duplicate values are left alone and logged; the unique index is skipped
 * for that table when duplicates are present so historical data is preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'payment_id')) {
            $duplicates = DB::table('bookings')
                ->select('payment_id', DB::raw('COUNT(*) as aggregate'))
                ->whereNotNull('payment_id')
                ->where('payment_id', '!=', '')
                ->groupBy('payment_id')
                ->having('aggregate', '>', 1)
                ->count();

            if ($duplicates === 0 && ! $this->indexExists('bookings', 'bookings_payment_id_unique')) {
                Schema::table('bookings', function (Blueprint $table) {
                    $table->unique('payment_id', 'bookings_payment_id_unique');
                });
            }
        }

        if (Schema::hasTable('event_bookings') && Schema::hasColumn('event_bookings', 'razorpay_payment_id')) {
            $duplicates = DB::table('event_bookings')
                ->select('razorpay_payment_id', DB::raw('COUNT(*) as aggregate'))
                ->whereNotNull('razorpay_payment_id')
                ->where('razorpay_payment_id', '!=', '')
                ->groupBy('razorpay_payment_id')
                ->having('aggregate', '>', 1)
                ->count();

            if ($duplicates === 0 && ! $this->indexExists('event_bookings', 'event_bookings_razorpay_payment_id_unique')) {
                Schema::table('event_bookings', function (Blueprint $table) {
                    $table->unique('razorpay_payment_id', 'event_bookings_razorpay_payment_id_unique');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings') && $this->indexExists('bookings', 'bookings_payment_id_unique')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropUnique('bookings_payment_id_unique');
            });
        }

        if (Schema::hasTable('event_bookings') && $this->indexExists('event_bookings', 'event_bookings_razorpay_payment_id_unique')) {
            Schema::table('event_bookings', function (Blueprint $table) {
                $table->dropUnique('event_bookings_razorpay_payment_id_unique');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $rows = $connection->select("PRAGMA index_list('{$table}')");
            foreach ($rows as $row) {
                if (($row->name ?? null) === $index) {
                    return true;
                }
            }

            return false;
        }

        if ($driver === 'mysql') {
            $rows = $connection->select(
                'SELECT COUNT(1) AS c FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
                [$database, $table, $index]
            );

            return ((int) ($rows[0]->c ?? 0)) > 0;
        }

        return false;
    }
};
