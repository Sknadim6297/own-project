<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Account-owned My Packs custom packaged foods. Private to the owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nutrition_user_pack_foods')) {
            return;
        }

        Schema::create('nutrition_user_pack_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->decimal('pack_size', 10, 4)->nullable();
            $table->string('pack_size_unit', 8)->nullable();
            $table->decimal('serving_size', 10, 4)->nullable();
            $table->string('serving_size_unit', 8)->nullable();
            $table->string('label_basis', 20)->default('per_100g');
            $table->decimal('calories_kcal', 10, 4)->nullable();
            $table->decimal('protein_g', 10, 4)->nullable();
            $table->decimal('carbs_g', 10, 4)->nullable();
            $table->decimal('fat_g', 10, 4)->nullable();
            $table->decimal('fibre_g', 10, 4)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
            $table->index(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_user_pack_foods');
    }
};
