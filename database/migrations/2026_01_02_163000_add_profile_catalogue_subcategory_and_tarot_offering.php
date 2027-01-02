<?php

use App\Models\ExpertCategory;
use App\Models\Service;
use App\Services\CategoryCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persist canonical registration subcategory on profiles and ensure Tarot bookable offering exists.
 * Idempotent: resolves rows by canonical slugs only (no hardcoded numeric ids).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('profiles') && ! Schema::hasColumn('profiles', 'catalogue_subcategory_id')) {
            Schema::table('profiles', function (Blueprint $table) {
                $table->foreignId('catalogue_subcategory_id')
                    ->nullable()
                    ->after('consultation_service_id')
                    ->constrained('sub_services')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasTable('services') || ! Schema::hasTable('expert_categories')) {
            return;
        }

        $hubSlug = 'tarot-reading';
        $expertCategoryId = ExpertCategory::query()->where('slug', $hubSlug)->value('id');

        $hubService = Service::query()->where('slug', $hubSlug)->first();
        if ($hubService instanceof Service) {
            $hubService->update([
                'is_bookable' => false,
                'show_on_homepage' => true,
                'show_in_explore_tools' => false,
            ]);
        }

        $catalog = app(CategoryCatalog::class);
        $offering = $catalog->ensureConsultationOffering('tarot-card-reading');

        if ($offering instanceof Service && $expertCategoryId) {
            $updates = array_filter([
                'status' => $offering->status !== 'active' ? 'active' : null,
                'is_bookable' => $offering->is_bookable ? null : true,
                'expert_category_id' => (int) $offering->expert_category_id !== (int) $expertCategoryId
                    ? $expertCategoryId
                    : null,
                'show_on_homepage' => $offering->show_on_homepage ? null : false,
                'show_in_explore_tools' => $offering->show_in_explore_tools ? null : false,
            ], fn ($value) => $value !== null);

            if ($updates !== []) {
                $offering->update($updates);
            }
        }

        $catalog->ensureActiveConsultationOfferingsForHub($hubSlug);
    }

    public function down(): void
    {
        if (Schema::hasTable('profiles') && Schema::hasColumn('profiles', 'catalogue_subcategory_id')) {
            Schema::table('profiles', function (Blueprint $table) {
                $table->dropConstrainedForeignId('catalogue_subcategory_id');
            });
        }
    }
};