<?php

use App\Services\ToolRegistryRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tool_categories') || ! Schema::hasTable('tools')) {
            throw new RuntimeException(
                'Cannot register Guided Meditations: tool_categories/tools tables are missing. Apply the tool registry foundation migrations first.'
            );
        }

        if (! Schema::hasTable('psychology_guided_meditation_sessions')) {
            Schema::create('psychology_guided_meditation_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('meditation_key', 32);
                $table->unsignedSmallInteger('duration_minutes');
                $table->unsignedTinyInteger('mood_after')->nullable();
                $table->string('language', 2);
                $table->json('reflections')->nullable();
                $table->timestamp('completed_at')->useCurrent();
                $table->timestamps();
                $table->index(['user_id', 'completed_at']);
            });
        }

        app(ToolRegistryRegistrar::class)->register();

        if (! DB::table('tools')->where('slug', 'guided-meditations')->exists()) {
            throw new RuntimeException(
                'Guided Meditations registration failed: tools.slug=guided-meditations was not created.'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('psychology_guided_meditation_sessions');
    }
};
