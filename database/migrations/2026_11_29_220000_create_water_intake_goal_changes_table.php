<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('water_intake_goal_changes')) {
            Schema::create('water_intake_goal_changes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('effective_on');
                $table->unsignedInteger('goal_ml');
                $table->timestamps();
                $table->unique(['user_id', 'effective_on']);
                $table->index(['user_id', 'effective_on']);
            });
        }

        if (! Schema::hasTable('water_intake_settings')) {
            return;
        }

        $rows = DB::table('water_intake_settings')->select(['user_id', 'daily_goal_ml', 'goal_changed_at', 'created_at'])->get();
        foreach ($rows as $row) {
            $source = $row->goal_changed_at ?: $row->created_at;
            $effective = $source
                ? \Carbon\CarbonImmutable::parse($source)->timezone('Asia/Kolkata')->toDateString()
                : \Carbon\CarbonImmutable::now('Asia/Kolkata')->toDateString();

            DB::table('water_intake_goal_changes')->updateOrInsert(
                ['user_id' => $row->user_id, 'effective_on' => $effective],
                [
                    'goal_ml' => (int) $row->daily_goal_ml,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('water_intake_goal_changes');
    }
};
