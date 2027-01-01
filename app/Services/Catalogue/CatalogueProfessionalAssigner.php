<?php

namespace App\Services\Catalogue;

use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\SubService;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Migration-only catalogue assignment. Runtime admin/registration writes profiles directly.
 * Never overrides a valid hub when {@see isLocked()} or unless reconcile migration runs.
 */
class CatalogueProfessionalAssigner
{
    public function __construct(
        private readonly ExpertConsultationCatalogue $catalogue,
        private readonly ExpertConsultationAccess $access,
        private readonly CatalogueMaster $master,
    ) {}

    /**
     * @return array{migrated: int, reconciled: int, subs_enriched: int, skipped_locked: int, unassigned: int}
     */
    public function migrate(bool $reconcileOfferings = false): array
    {
        $migrated = 0;
        $reconciled = 0;
        $subs_enriched = 0;
        $skipped_locked = 0;
        $unassigned = 0;

        Professional::query()
            ->with(['profile', 'professionalServices.service', 'professionalServices.subServices'])
            ->where('status', 'accepted')
            ->orderBy('id')
            ->chunk(100, function ($chunk) use ($reconcileOfferings, &$migrated, &$reconciled, &$subs_enriched, &$skipped_locked, &$unassigned) {
                foreach ($chunk as $professional) {
                    if ($this->isLocked($professional)) {
                        $skipped_locked++;

                        continue;
                    }

                    $currentHub = $this->activeHubSlugOnProfile($professional);
                    $offeringKey = $this->offeringKeyForProfessional($professional);
                    $expectedHub = $this->catalogue->catalogueHubSlugForOfferingKey($offeringKey)
                        ?? $this->inferFitnessHubFromProfileText($professional);

                    $fitnessHub = $this->inferFitnessHubFromProfileText($professional);
                    if ($reconcileOfferings && $fitnessHub === 'physical-fitness' && $currentHub === 'nutrition-and-diet') {
                        $this->writeAssignment($professional, 'physical-fitness', $this->inferSubSlugs($professional, 'physical-fitness'));
                        $reconciled++;

                        continue;
                    }

                    if ($currentHub && $expectedHub && $currentHub !== $expectedHub && $reconcileOfferings) {
                        $this->writeAssignment($professional, $expectedHub, $this->inferSubSlugs($professional, $expectedHub));
                        $reconciled++;

                        continue;
                    }

                    if ($currentHub) {
                        if ($this->enrichSubcategories($professional, $currentHub)) {
                            $subs_enriched++;
                        }

                        continue;
                    }

                    $hub = $expectedHub ?? $this->inferHubFromLegacySubs($professional);
                    if ($hub && $this->writeAssignment($professional, $hub, $this->inferSubSlugs($professional, $hub))) {
                        $migrated++;

                        continue;
                    }

                    $unassigned++;
                }
            });

        return compact('migrated', 'reconciled', 'subs_enriched', 'skipped_locked', 'unassigned');
    }

    public function lockAssignment(Professional $professional): void
    {
        if (! $professional->profile) {
            return;
        }

        if (Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            $professional->profile->catalogue_mapping_locked = true;
            $professional->profile->save();

            return;
        }

        if (Schema::hasColumn('profiles', 'catalogue_assignment_locked')) {
            $professional->profile->catalogue_assignment_locked = true;
            $professional->profile->save();
        }
    }

    private function isLocked(Professional $professional): bool
    {
        if (Schema::hasColumn('profiles', 'catalogue_mapping_locked')) {
            return (bool) $professional->profile?->catalogue_mapping_locked;
        }

        return Schema::hasColumn('profiles', 'catalogue_assignment_locked')
            && (bool) $professional->profile?->catalogue_assignment_locked;
    }

    private function activeHubSlugOnProfile(Professional $professional): ?string
    {
        $id = (int) ($professional->profile?->expert_category_id ?? 0);
        if ($id <= 0) {
            return null;
        }
        $row = ExpertCategory::query()->active()->find($id);
        if (! $row || ! in_array($row->slug, $this->master->hubSlugs(), true)) {
            return null;
        }

        return (string) $row->slug;
    }

    private function offeringKeyForProfessional(Professional $professional): ?string
    {
        $ps = $this->access->canonicalProfessionalService($professional) ?? $professional->professionalServices->first();
        if ($ps?->service) {
            $class = $this->catalogue->classifyService($ps->service);
            if (($class['role'] ?? '') === 'consultation_offering' && ! empty($class['key'])) {
                return (string) $class['key'];
            }
        }

        return $this->catalogue->offeringKeyForSpecialization((string) ($professional->profile?->specialization ?? ''));
    }

    private function inferFitnessHubFromProfileText(Professional $professional): ?string
    {
        $hay = Str::lower(implode(' ', array_filter([
            $professional->profile?->specialization,
            $professional->profile?->education,
            $professional->professionalServices->first()?->service_name,
            $professional->professionalServices->first()?->tags,
        ])));

        if ($hay === '') {
            return null;
        }

        if (preg_match('/\b(zumba|physical trainer|personal trainer|fitness trainer|yoga|pilates|workout)\b/', $hay)) {
            return 'physical-fitness';
        }

        return null;
    }

    private function inferHubFromLegacySubs(Professional $professional): ?string
    {
        foreach ($professional->professionalServices as $ps) {
            foreach ($ps->subServices as $sub) {
                $map = ExpertConsultationCatalogue::LEGACY_SUB_TO_CATALOGUE_SUB[Str::lower((string) $sub->slug)] ?? null;
                if ($map) {
                    return $map[0];
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function inferSubSlugs(Professional $professional, string $hubSlug): array
    {
        $allowed = $this->master->subcategoriesForHub($hubSlug)->pluck('slug')->all();
        $out = [];
        foreach ($this->existingSubSlugs($professional) as $slug) {
            if (in_array($slug, $allowed, true)) {
                $out[] = $slug;
            }
        }

        $hay = Str::lower(implode(' ', array_filter([
            $professional->profile?->specialization,
            $professional->professionalServices->first()?->tags,
            $professional->professionalServices->first()?->service_name,
        ])));

        if ($hubSlug === 'physical-fitness') {
            if (str_contains($hay, 'zumba')) {
                $out[] = 'zumba-and-dance-fitness';
            }
            if (preg_match('/\byoga\b/', $hay)) {
                $out[] = 'yoga';
            }
            if (preg_match('/\b(personal train|trainer|fat loss|toning|mobility)\b/', $hay)) {
                $out[] = str_contains($hay, 'mobility') ? 'mobility-and-flexibility' : (str_contains($hay, 'fat') ? 'fat-loss-and-toning' : 'personal-training');
            }
        }

        foreach ($this->existingSubSlugs($professional) as $slug) {
            $map = ExpertConsultationCatalogue::LEGACY_SUB_TO_CATALOGUE_SUB[Str::lower($slug)] ?? null;
            if ($map && $map[0] === $hubSlug) {
                $out[] = $map[1];
            }
        }

        return array_values(array_unique(array_intersect($out, $allowed)));
    }

    /**
     * @return list<string>
     */
    private function existingSubSlugs(Professional $professional): array
    {
        $slugs = [];
        foreach ($professional->professionalServices as $ps) {
            foreach ($ps->subServices as $sub) {
                $slugs[] = (string) $sub->slug;
            }
        }

        return array_values(array_unique($slugs));
    }

    private function enrichSubcategories(Professional $professional, string $hubSlug): bool
    {
        if ($this->existingSubSlugs($professional) !== []) {
            return false;
        }
        $subs = $this->inferSubSlugs($professional, $hubSlug);
        if ($subs === []) {
            return false;
        }

        return $this->attachSubs($professional, $hubSlug, $subs);
    }

    /**
     * @param  list<string>  $subSlugs
     */
    private function writeAssignment(Professional $professional, string $hubSlug, array $subSlugs): bool
    {
        if (! Schema::hasTable('expert_categories') || ! Schema::hasColumn('profiles', 'expert_category_id')) {
            return false;
        }

        $category = ExpertCategory::query()->active()->where('slug', $hubSlug)->first();
        if (! $category || ! $professional->profile) {
            return false;
        }

        $professional->profile->expert_category_id = (int) $category->id;
        $professional->profile->save();

        if ($subSlugs !== []) {
            $this->attachSubs($professional, $hubSlug, $subSlugs);
        }

        return true;
    }

    /**
     * @param  list<string>  $subSlugs
     */
    private function attachSubs(Professional $professional, string $hubSlug, array $subSlugs): bool
    {
        $ps = $this->access->canonicalProfessionalService($professional) ?? $professional->professionalServices->first();
        $hubService = $this->master->hubBySlug($hubSlug);
        if (! $ps || ! $hubService) {
            return false;
        }

        $ids = SubService::query()
            ->active()
            ->where('service_id', (int) $hubService->id)
            ->whereIn('slug', $subSlugs)
            ->pluck('id')
            ->all();
        if ($ids === []) {
            return false;
        }

        $ps->subServices()->sync($ids);

        return true;
    }
}