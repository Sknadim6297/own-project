<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('psychology_gratitude_entries') && !Schema::hasColumn('psychology_gratitude_entries', 'feelings')) {
            Schema::table('psychology_gratitude_entries', function (Blueprint $table) {
                $table->json('feelings')->nullable()->after('something_about_myself');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('psychology_gratitude_entries') && Schema::hasColumn('psychology_gratitude_entries', 'feelings')) {
            Schema::table('psychology_gratitude_entries', function (Blueprint $table) {
                $table->dropColumn('feelings');
            });
        }
    }
};
