<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: freeze journey composition + optional user reflection note on save
 * (journey HTML #rt + Dev Logic §7 reflection text), without touching existing rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tarot_readings', function (Blueprint $table) {
            if (! Schema::hasColumn('tarot_readings', 'journey_json')) {
                $table->json('journey_json')->nullable()->after('overall_reflection');
            }
            if (! Schema::hasColumn('tarot_readings', 'user_note')) {
                $table->text('user_note')->nullable()->after('journey_json');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tarot_readings', function (Blueprint $table) {
            if (Schema::hasColumn('tarot_readings', 'user_note')) {
                $table->dropColumn('user_note');
            }
            if (Schema::hasColumn('tarot_readings', 'journey_json')) {
                $table->dropColumn('journey_json');
            }
        });
    }
};
