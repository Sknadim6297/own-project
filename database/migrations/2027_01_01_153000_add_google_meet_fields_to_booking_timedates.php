<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_timedates', function (Blueprint $table) {
            if (! Schema::hasColumn('booking_timedates', 'meeting_provider')) {
                $table->string('meeting_provider', 32)->nullable()->after('meeting_link');
            }
            if (! Schema::hasColumn('booking_timedates', 'google_calendar_event_id')) {
                $table->string('google_calendar_event_id', 255)->nullable()->after('meeting_provider');
                $table->index('google_calendar_event_id', 'booking_timedates_google_event_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('booking_timedates', function (Blueprint $table) {
            if (Schema::hasColumn('booking_timedates', 'google_calendar_event_id')) {
                $table->dropIndex('booking_timedates_google_event_idx');
                $table->dropColumn('google_calendar_event_id');
            }
            if (Schema::hasColumn('booking_timedates', 'meeting_provider')) {
                $table->dropColumn('meeting_provider');
            }
        });
    }
};
