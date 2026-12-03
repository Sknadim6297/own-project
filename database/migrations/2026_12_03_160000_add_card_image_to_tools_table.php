<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tools') || Schema::hasColumn('tools', 'card_image')) {
            return;
        }

        Schema::table('tools', function (Blueprint $table) {
            $table->string('card_image', 255)->nullable()->after('icon');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tools') || ! Schema::hasColumn('tools', 'card_image')) {
            return;
        }

        Schema::table('tools', function (Blueprint $table) {
            $table->dropColumn('card_image');
        });
    }
};
