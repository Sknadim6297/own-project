<?php

use App\Models\Profile;
use App\Models\SubService;
use App\Services\CategoryCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill catalogue_subcategory_id only when specialization text or consultation_service_id
 * matches exactly one active subcategory under the profile's canonical hub. Never guesses.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('profiles')
            || ! Schema::hasColumn('profiles', 'catalogue_subcategory_id')
            || ! Schema::hasTable('sub_services')) {
            return;
        }

        $catalog = app(CategoryCatalog::class);

        Profile::query()
            ->whereNull('catalogue_subcategory_id')
            ->whereNotNull('expert_category_id')
            ->orderBy('id')
            ->chunkById(100, function ($profiles) use ($catalog) {
                foreach ($profiles as $profile) {
                    $hub = $catalog->resolveCanonicalHubExpertCategoryById((int) $profile->expert_category_id);
                    if (! $hub) {
                        continue;
                    }

                    $hubService = $catalog->findBySlug((string) $hub->slug);
                    if (! $hubService) {
                        continue;
                    }

                    $candidateId = $this->matchByConsultationServiceId($profile, (int) $hubService->id)
                        ?? $this->matchBySpecializationText($profile, (int) $hubService->id);

                    if ($candidateId) {
                        $profile->forceFill(['catalogue_subcategory_id' => $candidateId])->saveQuietly();
                    }
                }
            });
    }

    public function down(): void
    {
        // Non-destructive backfill only.
    }

    private function matchByConsultationServiceId(Profile $profile, int $hubServiceId): ?int
    {
        $serviceId = (int) ($profile->consultation_service_id ?? 0);
        if ($serviceId <= 0) {
            return null;
        }

        $sub = SubService::query()
            ->active()
            ->where('service_id', $hubServiceId)
            ->whereKey($serviceId)
            ->first();

        return $sub ? (int) $sub->id : null;
    }

    private function matchBySpecializationText(Profile $profile, int $hubServiceId): ?int
    {
        $text = trim((string) ($profile->specialization ?? ''));
        if ($text === '') {
            return null;
        }

        $matches = SubService::query()
            ->active()
            ->where('service_id', $hubServiceId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($text)])
            ->get(['id']);

        return $matches->count() === 1 ? (int) $matches->first()->id : null;
    }
};