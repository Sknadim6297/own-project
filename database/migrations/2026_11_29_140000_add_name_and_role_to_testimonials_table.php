<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('testimonials', function (Blueprint $table) {
            if (! Schema::hasColumn('testimonials', 'name')) {
                $table->string('name', 120)->nullable()->after('image');
            }
            if (! Schema::hasColumn('testimonials', 'role')) {
                $table->string('role', 160)->nullable()->after('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('testimonials', function (Blueprint $table) {
            if (Schema::hasColumn('testimonials', 'role')) {
                $table->dropColumn('role');
            }
            if (Schema::hasColumn('testimonials', 'name')) {
                $table->dropColumn('name');
            }
        });
    }
};
