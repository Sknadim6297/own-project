<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            if (! Schema::hasColumn('professionals', 'professional_terms_accepted_at')) {
                $table->timestamp('professional_terms_accepted_at')->nullable()->after('active');
            }
            if (! Schema::hasColumn('professionals', 'professional_terms_version')) {
                $table->string('professional_terms_version', 32)->nullable()->after('professional_terms_accepted_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            if (Schema::hasColumn('professionals', 'professional_terms_version')) {
                $table->dropColumn('professional_terms_version');
            }
            if (Schema::hasColumn('professionals', 'professional_terms_accepted_at')) {
                $table->dropColumn('professional_terms_accepted_at');
            }
        });
    }
};