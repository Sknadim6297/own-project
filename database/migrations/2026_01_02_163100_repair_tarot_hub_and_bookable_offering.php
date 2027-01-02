<?php

use App\Models\ExpertCategory;
use App\Models\Service;
use App\Services\CategoryCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Repairs environments where the catalogue hub row `tarot-reading` was mistaken for the bookable offering.
 */
return new class extends Migration
{
    public function up(): void
    {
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
        // No-op: keep repaired offering and hub separation.
    }
};