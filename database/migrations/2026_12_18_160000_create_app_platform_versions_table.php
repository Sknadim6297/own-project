<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile app update notification — per-platform version policy (Android / iOS).
 * Defaults keep notifications off and policy optional so existing installs stay usable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_platform_versions')) {
            Schema::create('app_platform_versions', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 16)->unique(); // android | ios
                $table->boolean('notification_enabled')->default(false);
                $table->string('latest_version', 32)->default('1.0.0');
                $table->unsignedInteger('latest_build')->default(1);
                $table->string('minimum_version', 32)->default('1.0.0');
                $table->unsignedInteger('minimum_build')->default(1);
                $table->string('update_title', 120)->nullable();
                $table->text('update_message')->nullable();
                $table->text('release_notes')->nullable();
                $table->string('store_url', 500)->nullable();
                /** optional = soft prompt when outdated; mandatory = force when below latest (still requires valid store_url). */
                $table->string('update_policy', 16)->default('optional');
                $table->timestamps();
            });
        }

        $now = now();
        foreach (['android', 'ios'] as $platform) {
            $exists = DB::table('app_platform_versions')->where('platform', $platform)->exists();
            if ($exists) {
                continue;
            }
            DB::table('app_platform_versions')->insert([
                'platform' => $platform,
                'notification_enabled' => false,
                'latest_version' => '1.0.0',
                'latest_build' => 1,
                'minimum_version' => '1.0.0',
                'minimum_build' => 1,
                'update_title' => 'Update Available',
                'update_message' => 'A newer version of YuktiOne is available. Update to keep enjoying the latest features and improvements.',
                'release_notes' => null,
                'store_url' => null,
                'update_policy' => 'optional',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('admin_menus')) {
            $parent = DB::table('admin_menus')->where('name', 'manage_control')->first();
            $parentId = $parent?->id;

            $existing = DB::table('admin_menus')->where('name', 'app.versions')->first();
            if ($existing) {
                DB::table('admin_menus')->where('id', $existing->id)->update([
                    'display_name' => 'App Version Management',
                    'route_name' => 'admin.app-versions.edit',
                    'parent_id' => $parentId,
                    'order' => 30,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('admin_menus')->insert([
                    'name' => 'app.versions',
                    'display_name' => 'App Version Management',
                    'route_name' => 'admin.app-versions.edit',
                    'icon' => null,
                    'parent_id' => $parentId,
                    'order' => 30,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_menus')) {
            DB::table('admin_menus')->where('name', 'app.versions')->delete();
        }
        Schema::dropIfExists('app_platform_versions');
    }
};
