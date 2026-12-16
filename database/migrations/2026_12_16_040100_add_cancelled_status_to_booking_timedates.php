<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_timedates') && DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE booking_timedates MODIFY status ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        // Intentionally retain the additive status so existing cancellations are never invalidated.
    }
};
