<?php

namespace App\Services;

use App\Models\CategoryTool;
use App\Models\ExpertCategory;
use App\Models\Profile;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Models\SubService;
use App\Models\Tool;
use App\Support\Catalogue\YuktiOneServiceCatalogue;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Database-driven Category queries for homepage, Explore Tools, and discovery.
 * Product Category rows live in the `services` table.
 */
class CategoryCatalog
{
    /**
     * Fallback presentation when DB categories are empty (pre-seed / tests).
     *
     * @var array<string, array{label: string, tone: string, icon: string}>
     */
    public const FALLBACK_CATEGORIES = ToolsCatalog::CATEGORIES;

    /**
     * Legacy public hub / tools slugs → canonical Category slug.
     *
     * @var array<string, string>
     */
    public const SLUG_ALIASES = [
        'mental-health' => 'mental-wellness',
        'career-business' => 'career-counselling',
        'money-finance' => 'finance-and-investments',
        'parenting' => 'mental-wellness',
        'spirituality' => 'mental-wellness',
        'health-wellness' => 'physical-fitness',
        'relationships' => 'mental-wellness',
        'lifestyle' => 'mental-wellness',
        'creativity' => 'mental-wellness',
        'nutrition-fitness' => 'nutrition-and-diet',
        'astrology-tarot' => 'astrology',
        'nutrition' => 'nutrition-and-diet',
        'fitness' => 'physical-fitness',
        'tax-matters' => 'tax-consulting',
        'investments' => 'finance-and-investments',
        'tarot' => 'tarot-reading',
        'consult-psychologists' => 'mental-wellness',
        'psychologists' => 'mental-wellness',
        'psychologist' => 'mental-wellness',
        'consult-nutritionists' => 'nutrition-and-diet',
        'nutritionists' => 'nutrition-and-diet',
        'nutritionist' => 'nutrition-and-diet',
        'consult-physical-trainers' => 'physical-fitness',
        'physical-trainers' => 'physical-fitness',
        'consult-career-counsellor' => 'career-counselling',
        'career-counsellor' => 'career-counselling',
        'consult-business-counsellor' => 'business-consulting',
        'business-counsellor' => 'business-consulting',
        'consult-accounting-tax' => 'tax-consulting',
        'consult-financial-experts' => 'finance-and-investments',
        'financial-experts' => 'finance-and-investments',
        'consult-estate-will' => 'finance-and-investments',
        'consult-astrologers' => 'astrology',
        'astrologers' => 'astrology',
        'astrologer' => 'astrology',
    ];

    /**
     * Legacy public slugs with no catalogue hub — send visitors to All Categories.
     *
     * @var list<string>
     */
    public const PUBLIC_INDEX_REDIRECT_SLUGS = [
        'consult-interior-designers',
        'interior-designers',
        'interior-designer',
        'consult-influencers',
        'influencers',
        'influencer',
        'consult-image-consultant',
        'image-consultant',
        'image-consultants',
    ];

    /**
     * Compound legacy keys that expand to multiple categories.
     *
     * @var array<string, list<string>>
     */
    public const GROUP_ALIASES = ToolsCatalog::CATEGORY_GROUP_ALIASES;

    /**
     * Default discovery needles for the nine client categories.
     *
     * @var array<string, list<string>>
     */
    public const DEFAULT_NEEDLES = [
        'mental-wellness' => ['mental', 'psycholog', 'psychiatr', 'mindset', 'therap', 'parent', 'child', 'spirit', 'meditat'],
        'career-counselling' => ['career', 'job', 'coach', 'counsel'],
        'nutrition-and-diet' => ['nutrition', 'diet', 'food', 'weight'],
        'physical-fitness' => ['fitness', 'workout', 'trainer', 'yoga', 'zumba'],
        'astrology' => ['astro', 'horoscope', 'vastu', 'kundli'],
        'tarot-reading' => ['tarot'],
        'business-consulting' => ['business', 'consult', 'cfo', 'marketing'],
        'tax-consulting' => ['tax', 'account', 'gst', 'itr'],
        'finance-and-investments' => ['finance', 'money', 'invest', 'estate', 'insurance', 'mutual'],
        'nutrition' => ['nutrition', 'diet', 'food'],
        'fitness' => ['fitness', 'workout', 'trainer', 'yoga'],
        'tarot' => ['tarot'],
        'tax-matters' => ['tax', 'account'],
        'investments' => ['finance', 'money', 'invest', 'estate'],
    ];

    /**
     * Default tones / icons for presentation when DB fields are empty.
     *
     * @var array<string, array{tone: string, icon: string}>
     */
    public const DEFAULT_PRESENTATION = [
        'mental-wellness' => ['tone' => 'mint', 'icon' => 'lotus'],
        'career-counselling' => ['tone' => 'lilac', 'icon' => 'career'],
        'nutrition-and-diet' => ['tone' => 'mint', 'icon' => 'nutrition'],
        'physical-fitness' => ['tone' => 'mint', 'icon' => 'fitness'],
        'astrology' => ['tone' => 'lavender', 'icon' => 'moon'],
        'tarot-reading' => ['tone' => 'lavender', 'icon' => 'tarot'],
        'business-consulting' => ['tone' => 'lilac', 'icon' => 'chart'],
        'tax-consulting' => ['tone' => 'cream', 'icon' => 'coins'],
        'finance-and-investments' => ['tone' => 'cream', 'icon' => 'finance'],
        'nutrition' => ['tone' => 'mint', 'icon' => 'nutrition'],
        'fitness' => ['tone' => 'mint', 'icon' => 'fitness'],
        'tarot' => ['tone' => 'lavender', 'icon' => 'tarot'],
        'tax-matters' => ['tone' => 'cream', 'icon' => 'coins'],
        'investments' => ['tone' => 'cream', 'icon' => 'finance'],
    ];

    /**
     * @return list<array{slug: string, name: string, whatsapp_code: ?string, url: string}>
     */
    public function catalogueSubcategoriesForSlug(string $slug): array
    {
        if (! Schema::hasTable('sub_services') || ! Schema::hasColumn('sub_services', 'whatsapp_code')) {
            return [];
        }
        $service = $this->findBySlug($this->canonicalizeSlug($slug) ?? $slug);
        if (! $service) {
            return [];
        }

        return $service->subServices()
            ->active()
            ->ordered()
            ->get(['id', 'slug', 'name', 'whatsapp_code'])
            ->map(fn ($sub) => [
                'id' => (int) $sub->id,
                'slug' => (string) $sub->slug,
                'name' => (string) $sub->name,
                'whatsapp_code' => $sub->whatsapp_code,
                'url' => route('categories.show', ['category' => $service->slug, 'sub' => $sub->slug]),
            ])
            ->values()
            ->all();
    }

    private static ?bool $categoriesAvailable = null;

    private static ?bool $categoryToolTable = null;

    public function categoriesAvailable(): bool
    {
        return self::$categoriesAvailable ??= Schema::hasTable('services')
            && Schema::hasColumn('services', 'show_on_homepage');
    }

    /**
     * Canonical public hub slugs (9 catalogue categories).
     *
     * @return list<string>
     */
    public static function catalogueHubSlugs(): array
    {
        $fromDb = app(Catalogue\CatalogueMaster::class)->hubSlugs();

        return $fromDb !== []
            ? $fromDb
            : collect(YuktiOneServiceCatalogue::categories())->pluck('slug')->all();
    }

    public function isCatalogueHubSlug(?string $slug): bool
    {
        if ($slug === null || $slug === '') {
            return false;
        }

        return in_array($slug, self::catalogueHubSlugs(), true);
    }

    /**
     * Public category hubs from the services table, in catalogue order.
     *
     * @return Collection<int, Service>
     */
    public function publicHubs(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return Cache::remember('yuktione.catalog.public-hubs', 300, function () {
            $slugs = self::catalogueHubSlugs();
            $rows = Service::query()
                ->active()
                ->whereIn('slug', $slugs)
                ->get()
                ->keyBy('slug');

            return collect($slugs)
                ->map(fn (string $slug) => $rows->get($slug))
                ->filter()
                ->values();
        });
    }

    /**
     * Resolve a public category request to a catalogue hub slug.
     * Returns null when the slug is unknown or should not render a category page.
     */
    public function publicHubSlug(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        if (in_array($slug, self::PUBLIC_INDEX_REDIRECT_SLUGS, true)) {
            return null;
        }

        $canonical = $this->canonicalizeSlug($slug) ?? $slug;
        if ($this->isCatalogueHubSlug($canonical) && $this->publicHubs()->contains(fn (Service $hub) => $hub->slug === $canonical)) {
            return $canonical;
        }

        return null;
    }

    public function shouldRedirectPublicCategoryToIndex(?string $slug): bool
    {
        return is_string($slug) && in_array($slug, self::PUBLIC_INDEX_REDIRECT_SLUGS, true);
    }

    /**
     * Active expert categories that match the 9 catalogue hubs (registration).
     *
     * @return Collection<int, ExpertCategory>
     */
    public function registrationHubs(): Collection
    {
        if (! Schema::hasTable('expert_categories')) {
            return collect();
        }

        $slugs = self::catalogueHubSlugs();
        $rows = ExpertCategory::query()
            ->active()
            ->whereIn('slug', $slugs)
            ->ordered()
            ->get(['id', 'name', 'slug', 'booking_mode']);

        $bySlug = $rows->keyBy('slug');

        return collect($slugs)
            ->map(fn (string $slug) => $bySlug->get($slug))
            ->filter()
            ->values();
    }

    /**
     * Catalogue subcategory options for professional registration.
     *
     * @return list<array{id: int, name: string, slug: string}>
     */
    public function registrationConsultationOptions(int $categoryId): array
    {
        $hub = $this->resolveCanonicalHubExpertCategoryById($categoryId);
        if (! $hub) {
            return [];
        }

        $service = $this->findBySlug($hub->slug);
        if (! $service || ! Schema::hasTable('sub_services')) {
            return [];
        }

        return $service->subServices()
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug'])
            ->map(fn (SubService $sub) => [
                'id' => (int) $sub->id,
                'name' => (string) $sub->name,
                'slug' => (string) $sub->slug,
            ])
            ->values()
            ->all();
    }

    /**
     * Bookable consultation offering IDs that belong to a catalogue hub.
     *
     * @return list<int>
     */
    public function bookableServiceIdsForHub(string $hubSlug): array
    {
        [$slugs, $names] = $this->consultationOfferingMatchKeysForHub($hubSlug);
        if ($slugs === [] && $names === []) {
            return [];
        }

        return Service::query()
            ->bookableActive()
            ->where(function ($query) use ($slugs, $names) {
                if ($slugs !== []) {
                    $query->whereIn('slug', $slugs);
                }
                if ($names !== []) {
                    $method = $slugs !== [] ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('name', $names);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Activate legacy consultation offering rows for a catalogue hub and attach the hub expert category.
     */
    public function ensureActiveConsultationOfferingsForHub(string $hubSlug): int
    {
        if (! Schema::hasTable('expert_categories')) {
            return 0;
        }

        $expert = ExpertCategory::query()->where('slug', $hubSlug)->first();
        if (! $expert) {
            return 0;
        }

        [$slugs, $names] = $this->consultationOfferingMatchKeysForHub($hubSlug);
        if ($slugs === [] && $names === []) {
            return 0;
        }

        return Service::query()
            ->bookable()
            ->where(function ($query) use ($slugs, $names) {
                if ($slugs !== []) {
                    $query->whereIn('slug', $slugs);
                }
                if ($names !== []) {
                    $method = $slugs !== [] ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('name', $names);
                }
            })
            ->update([
                'status' => 'active',
                'expert_category_id' => $expert->id,
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array{0: list<string>, 1: list<string>}
     */
    private function consultationOfferingMatchKeysForHub(string $hubSlug): array
    {
        $keys = [];
        $slugs = [];
        $names = [];
        foreach (ExpertConsultationCatalogue::OFFERING_TO_CATALOGUE_HUB as $key => $slug) {
            if ($slug === $hubSlug) {
                $keys[] = $key;
            }
        }

        $offerings = \App\Support\Experts\ExpertConsultationCatalogue::CONSULTATION_OFFERINGS;
        foreach ($offerings as $offering) {
            if (in_array($offering['key'], $keys, true)) {
                $slugs = array_merge($slugs, $offering['slugs']);
                $names = array_merge($names, $offering['names']);
            }
        }

        return [
            array_values(array_unique(array_filter($slugs))),
            array_values(array_unique(array_filter($names))),
        ];
    }

    /**
     * Primary bookable offering used when a new applicant picks a catalogue subcategory.
     */
    public function primaryBookableOfferingForHub(string $hubSlug): ?Service
    {
        $ids = $this->bookableServiceIdsForHub($hubSlug);
        if ($ids === []) {
            return null;
        }

        return Service::query()->bookableActive()->whereIn('id', $ids)->orderBy('display_order')->orderBy('id')->first();
    }

    /**
     * Ensure a legacy consultation offering row exists (name/slug from catalogue seed definitions).
     */
    public function ensureConsultationOffering(string $offeringKey): ?Service
    {
        $catalogue = app(ExpertConsultationCatalogue::class);
        $services = Service::query()
            ->orderBy('id')
            ->get()
            ->reject(fn (Service $service) => $this->isCatalogueHubSlug((string) $service->slug));
        $existing = $catalogue->findConsultationService($services, $offeringKey);
        if ($existing && ! $this->isCatalogueHubSlug((string) $existing->slug)) {
            return $existing;
        }

        $meta = null;
        foreach (ExpertConsultationCatalogue::CONSULTATION_OFFERINGS as $offering) {
            if ($offering['key'] === $offeringKey) {
                $meta = $offering;
                break;
            }
        }
        if (! $meta) {
            return null;
        }

        $hubSlug = $catalogue->catalogueHubSlugForOfferingKey($offeringKey);
        $expertCategoryId = $hubSlug
            ? ExpertCategory::query()->where('slug', $hubSlug)->value('id')
            : null;

        $slug = $meta['slugs'][0] ?? $catalogue->canonicalConsultationSlug($offeringKey);
        $name = $meta['names'][0] ?? $offeringKey;

        return Service::query()->create([
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
            'is_bookable' => true,
            'expert_category_id' => $expertCategoryId,
            'show_on_homepage' => false,
            'show_in_explore_tools' => false,
        ]);
    }

    /**
     * @return list<Service>
     */
    public function bookableConsultationOfferingsForHub(string $hubSlug): array
    {
        $ids = $this->bookableServiceIdsForHub($hubSlug);
        if ($ids === []) {
            return [];
        }

        return Service::query()
            ->bookableActive()
            ->whereIn('id', $ids)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function catalogueSubcategoryForHub(int $subId, string $hubSlug): ?SubService
    {
        $hub = $this->findBySlug($hubSlug);
        if (! $hub || ! Schema::hasTable('sub_services')) {
            return null;
        }

        return SubService::query()
            ->active()
            ->where('service_id', $hub->id)
            ->whereKey($subId)
            ->first();
    }

    /**
     * Resolve expert_categories.id for canonical catalogue subcategory dropdowns.
     * Accepts a catalogue hub expert category id, hub service id, consultation offering id, or subcategory id.
     */
    public function expertCategoryIdForSubcategoryOptions(int $categoryId = 0, int $serviceOrSubId = 0): ?int
    {
        if ($categoryId > 0) {
            $hub = $this->resolveCanonicalHubExpertCategoryById($categoryId);

            return $hub ? (int) $hub->id : null;
        }

        if ($serviceOrSubId <= 0) {
            return null;
        }

        if (Schema::hasTable('sub_services')) {
            $sub = SubService::query()->active()->find($serviceOrSubId);
            if ($sub) {
                $hubService = Service::query()->find($sub->service_id);
                if ($hubService && $this->isCatalogueHubSlug($hubService->slug)) {
                    return ExpertCategory::query()->active()->where('slug', $hubService->slug)->value('id');
                }
            }
        }

        $service = Service::query()->find($serviceOrSubId);
        if (! $service) {
            return null;
        }

        if ($this->isCatalogueHubSlug($service->slug)) {
            return ExpertCategory::query()->active()->where('slug', $service->slug)->value('id');
        }

        foreach (self::catalogueHubSlugs() as $hubSlug) {
            if (in_array((int) $service->id, $this->bookableServiceIdsForHub($hubSlug), true)) {
                return ExpertCategory::query()->active()->where('slug', $hubSlug)->value('id');
            }
        }

        return null;
    }

    /**
     * Canonical 9-hub expert category for a professional profile (no free-text specialization guessing).
     */
    public function resolveCatalogueHubForProfessional(Professional $professional): ?ExpertCategory
    {
        $professional->loadMissing('profile');
        $profile = $professional->profile;
        if (! $profile) {
            return null;
        }

        if ($profile->expert_category_id) {
            $hub = $this->resolveCanonicalHubExpertCategoryById((int) $profile->expert_category_id);
            if ($hub) {
                return $hub;
            }
        }

        if ($profile->consultation_service_id) {
            $offering = Service::query()->find($profile->consultation_service_id);
            if ($offering) {
                $hub = $this->resolveCanonicalHubForConsultationOffering($offering);
                if ($hub) {
                    return $hub;
                }
            }
        }

        $link = $professional->professionalServices->first();
        if ($link?->service_id) {
            $linked = Service::query()->find($link->service_id);
            if ($linked) {
                return $this->resolveCanonicalHubForConsultationOffering($linked);
            }
        }

        return null;
    }

    public function resolveCanonicalHubExpertCategoryById(int $expertCategoryId): ?ExpertCategory
    {
        if ($expertCategoryId <= 0 || ! Schema::hasTable('expert_categories')) {
            return null;
        }

        $row = ExpertCategory::query()->find($expertCategoryId);
        if (! $row) {
            return null;
        }

        if ($this->isCatalogueHubSlug($row->slug)) {
            return ExpertCategory::query()->active()->where('slug', $row->slug)->first() ?? $row;
        }

        $canonicalSlug = $this->canonicalHubSlugFromLegacyExpertCategorySlug((string) $row->slug);
        if ($canonicalSlug === null) {
            return null;
        }

        return ExpertCategory::query()->active()->where('slug', $canonicalSlug)->first();
    }

    /**
     * Move profile.expert_category_id from legacy Explore rows onto the active catalogue hub row.
     *
     * @return array{migrated: int, unresolved: int, by_hub: array<string, int>}
     */
    public function migrateProfileExpertCategoryIdsToCanonicalHubs(): array
    {
        if (! Schema::hasTable('profiles') || ! Schema::hasColumn('profiles', 'expert_category_id')) {
            return ['migrated' => 0, 'unresolved' => 0, 'by_hub' => []];
        }

        $migrated = 0;
        $unresolved = 0;
        $byHub = [];

        Professional::query()
            ->with('profile')
            ->whereHas('profile', fn ($p) => $p->whereNotNull('expert_category_id'))
            ->orderBy('id')
            ->chunk(100, function ($chunk) use (&$migrated, &$unresolved, &$byHub) {
                foreach ($chunk as $professional) {
                    $profile = $professional->profile;
                    if (! $profile?->expert_category_id) {
                        continue;
                    }

                    $professional->loadMissing(['professionalServices.service', 'professionalServices.subServices']);
                    $hub = $this->resolveCatalogueHubForProfessional($professional)
                        ?? $this->resolveCanonicalHubExpertCategoryById((int) $profile->expert_category_id);
                    if (! $hub) {
                        $unresolved++;

                        continue;
                    }

                    if ((int) $hub->id !== (int) $profile->expert_category_id) {
                        $profile->expert_category_id = (int) $hub->id;
                        $profile->save();
                        $migrated++;
                    }

                    $hubSlug = (string) $hub->slug;
                    $byHub[$hubSlug] = ($byHub[$hubSlug] ?? 0) + 1;
                }
            });

        ExpertCategory::clearCaches();

        return [
            'migrated' => $migrated,
            'unresolved' => $unresolved,
            'by_hub' => $byHub,
        ];
    }

    /**
     * All expert_categories.id values whose canonical public hub is the given catalogue slug.
     * Includes legacy Explore rows (e.g. mental-health) that alias to the same hub.
     *
     * @return list<int>
     */
    public function expertCategoryIdsForPublicHub(string $hubSlug): array
    {
        $canonical = $this->publicHubSlug($hubSlug);
        if ($canonical === null && $this->isCatalogueHubSlug($hubSlug)) {
            $canonical = $hubSlug;
        }
        if ($canonical === null) {
            $canonical = $this->canonicalizeSlug($hubSlug);
        }
        if ($canonical === null || $canonical === '') {
            return [];
        }

        if (! Schema::hasTable('expert_categories')) {
            return [];
        }

        return Cache::remember('yuktione.hub-expert-category-ids.'.$canonical, 300, function () use ($canonical) {
            $id = ExpertCategory::query()->active()->where('slug', $canonical)->value('id');

            return $id ? [(int) $id] : [];
        });
    }

    /**
     * Active catalogue sub-service for a hub slug, or null if the slug is outside this hub.
     */
    public function subServiceInHub(string $hubSlug, string $subSlug): ?SubService
    {
        $subSlug = trim($subSlug);
        if ($subSlug === '' || ! Schema::hasTable('sub_services')) {
            return null;
        }

        $canonical = $this->publicHubSlug($hubSlug) ?? ($this->isCatalogueHubSlug($hubSlug) ? $hubSlug : null);
        if ($canonical === null) {
            return null;
        }

        $hubService = $this->findBySlug($canonical);
        if (! $hubService) {
            return null;
        }

        return SubService::query()
            ->active()
            ->where('service_id', (int) $hubService->id)
            ->where('slug', $subSlug)
            ->first();
    }

    public function resolveCanonicalHubForConsultationOffering(Service $offering): ?ExpertCategory
    {
        $classifier = app(ExpertConsultationCatalogue::class);
        $class = $classifier->classifyService($offering);
        if (($class['role'] ?? '') !== 'consultation_offering') {
            return null;
        }

        $hubSlug = $this->canonicalHubSlugForOfferingKey((string) ($class['key'] ?? ''));
        if ($hubSlug === null || ! $this->isCatalogueHubSlug($hubSlug)) {
            return null;
        }

        return ExpertCategory::query()->active()->where('slug', $hubSlug)->first();
    }

    /**
     * Map legacy consultation offering keys to one of the nine catalogue hub slugs.
     */
    public function canonicalHubSlugForOfferingKey(string $offeringKey): ?string
    {
        $offeringKey = trim($offeringKey);
        if ($offeringKey === '') {
            return null;
        }

        $direct = app(ExpertConsultationCatalogue::class)->catalogueHubSlugForOfferingKey($offeringKey);
        if ($direct !== null && $this->isCatalogueHubSlug($direct)) {
            return $direct;
        }

        $legacyCategory = app(ExpertConsultationCatalogue::class)->categoryForOfferingKey($offeringKey);
        if ($legacyCategory === null) {
            return null;
        }

        return $this->canonicalHubSlugFromLegacyExploreCategory($legacyCategory, $offeringKey);
    }

    public function canonicalHubSlugFromLegacyExpertCategorySlug(string $slug): ?string
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        if ($this->isCatalogueHubSlug($slug)) {
            return $slug;
        }

        $canonical = $this->canonicalizeSlug($slug);
        if ($canonical !== null && $this->isCatalogueHubSlug($canonical)) {
            return $canonical;
        }

        $aliases = YuktiOneServiceCatalogue::legacyHubSlugAliases();

        return $aliases[$slug] ?? null;
    }

  /** Legacy explore category slug → canonical hub (offering key disambiguates compound hubs). */
    public function canonicalHubSlugFromLegacyExploreCategory(string $legacyCategory, string $offeringKey): ?string
    {
        $legacyCategory = trim($legacyCategory);
        if ($legacyCategory === '') {
            return null;
        }

        if ($this->isCatalogueHubSlug($legacyCategory)) {
            return $legacyCategory;
        }

        $fromAlias = $this->canonicalizeSlug($legacyCategory);
        if ($fromAlias !== null && $this->isCatalogueHubSlug($fromAlias)) {
            return $fromAlias;
        }

        $legacyAliases = YuktiOneServiceCatalogue::legacyHubSlugAliases();
        if (isset($legacyAliases[$legacyCategory]) && $this->isCatalogueHubSlug($legacyAliases[$legacyCategory])) {
            return $legacyAliases[$legacyCategory];
        }

        return match ($legacyCategory) {
            'nutrition-fitness' => match ($offeringKey) {
                'nutritionists' => 'nutrition-and-diet',
                'physical-trainers' => 'physical-fitness',
                default => null,
            },
            'money-finance' => match ($offeringKey) {
                'financial-experts', 'estate-will' => 'finance-and-investments',
                'accounting-tax' => 'tax-consulting',
                default => null,
            },
            'career-business' => match ($offeringKey) {
                'career-counsellor' => 'career-counselling',
                'business-counsellor' => 'business-consulting',
                default => null,
            },
            'mental-health' => 'mental-wellness',
            default => null,
        };
    }

    public const MAPPING_REQUIRED_LABEL = 'Mapping required';

    public function canonicalHubLabel(string $hubSlug): ?string
    {
        foreach (YuktiOneServiceCatalogue::categories() as $cat) {
            if ($cat['slug'] === $hubSlug) {
                return (string) $cat['name'];
            }
        }

        return ExpertCategory::query()->active()->where('slug', $hubSlug)->value('name');
    }

    public function categoryLabelForHub(?ExpertCategory $hub): string
    {
        if (! $hub) {
            return self::MAPPING_REQUIRED_LABEL;
        }

        return $this->canonicalHubLabel($hub->slug) ?? $hub->name;
    }

    /**
     * How many catalogue subcategories a mapped professional may attach to their owned service (current hub only).
     */
    public function maxSubcategorySelectionsForHub(?ExpertCategory $hub): int
    {
        if (! $hub) {
            return 0;
        }

        return count($this->registrationConsultationOptions((int) $hub->id));
    }

    /**
     * User-visible catalogue category for a professional (never a legacy consultation offering name).
     */
    public function displayCategoryLabelForProfessional(Professional $professional): string
    {
        return $this->categoryLabelForHub($this->resolveCatalogueHubForProfessional($professional));
    }

    /**
     * User-visible catalogue category for a professional service row.
     */
    public function displayCategoryLabelForProfessionalService(?Professional $professional, ?ProfessionalService $link): string
    {
        if ($professional) {
            $hub = $this->resolveCatalogueHubForProfessional($professional);
            if ($hub) {
                return $this->categoryLabelForHub($hub);
            }
        }

        $service = $link?->service;
        if ($service) {
            $hub = $this->resolveCanonicalHubForConsultationOffering($service);
            if ($hub) {
                return $this->categoryLabelForHub($hub);
            }
        }

        return self::MAPPING_REQUIRED_LABEL;
    }

    public function catalogueSubcategoryForProfile(?Profile $profile): ?SubService
    {
        if (! $profile || ! Schema::hasColumn('profiles', 'catalogue_subcategory_id')) {
            return null;
        }

        $id = (int) ($profile->catalogue_subcategory_id ?? 0);
        if ($id <= 0) {
            return null;
        }

        return SubService::query()->active()->find($id);
    }

    /**
     * @return list<string>
     */
    public function catalogueSubcategoryNamesForProfessional(Professional $professional): array
    {
        $labels = app(\App\Support\Experts\ExpertListingSubcategories::class)->labels($professional);
        if ($labels !== []) {
            return $labels;
        }

        $sub = $this->catalogueSubcategoryForProfile($professional->profile);
        if ($sub) {
            return [(string) $sub->name];
        }

        return [];
    }

    public function catalogueServiceOfferedLabel(Professional $professional): string
    {
        $professional->loadMissing('profile');
        $hub = $this->resolveCatalogueHubForProfessional($professional);
        if (! $hub) {
            return self::MAPPING_REQUIRED_LABEL;
        }

        $hubLabel = $this->categoryLabelForHub($hub);
        $subs = $this->catalogueSubcategoryNamesForProfessional($professional);
        if (count($subs) === 1) {
            return $hubLabel.' → '.$subs[0];
        }

        return $hubLabel;
    }

    /**
     * API/listing compatibility: catalogue subcategory or hub label, else stored profile.specialization.
     */
    public function legacyCompatibleSpecializationLabel(?Professional $professional): ?string
    {
        if (! $professional) {
            return null;
        }

        $professional->loadMissing('profile');
        $subs = $this->catalogueSubcategoryNamesForProfessional($professional);
        if ($subs !== []) {
            return $subs[0];
        }

        $hub = $this->resolveCatalogueHubForProfessional($professional);
        if ($hub) {
            return $this->categoryLabelForHub($hub);
        }

        $legacy = trim((string) ($professional->profile?->specialization ?? ''));

        return $legacy !== '' ? $legacy : null;
    }

    /**
     * Canonical 9-hub options for user-facing dropdowns and API payloads.
     *
     * @return list<array{id: int, name: string, slug: string, booking_mode: string|null}>
     */
    public function catalogueHubOptionsForUi(): array
    {
        return $this->registrationHubs()
            ->map(fn (ExpertCategory $hub) => [
                'id' => $hub->id,
                'name' => $this->categoryLabelForHub($hub),
                'slug' => $hub->slug,
                'booking_mode' => $hub->booking_mode,
            ])
            ->values()
            ->all();
    }

    /**
     * Compare the approved static catalogue to active hub rows and sub_services in the database.
     *
     * @return array{
     *     ok: bool,
     *     expected_categories: int,
     *     expected_subcategories: int,
     *     hubs_in_db: int,
     *     subs_in_db: int,
     *     categories: list<array{slug: string, name: string, expected_subs: int, db_subs: int, ok: bool, missing_slugs: list<string>, extra_slugs: list<string>}>
     * }
     */
    public function verifyApprovedCatalogueInDatabase(): array
    {
        $categories = YuktiOneServiceCatalogue::categories();
        $rows = [];
        $expectedSubs = 0;
        $dbSubs = 0;

        foreach ($categories as $category) {
            $slug = (string) $category['slug'];
            $expected = $category['subcategories'] ?? [];
            $expectedSubs += count($expected);
            $expectedSlugs = collect($expected)->pluck('slug')->all();
            $hubService = $this->findBySlug($slug);
            $actualSubs = $hubService
                ? $hubService->subServices()->active()->ordered()->get(['slug'])
                : collect();
            $actualSlugs = $actualSubs->pluck('slug')->map(fn ($s) => (string) $s)->all();
            $dbSubs += count($actualSlugs);
            $missing = array_values(array_diff($expectedSlugs, $actualSlugs));
            $extra = array_values(array_diff($actualSlugs, $expectedSlugs));
            $rows[] = [
                'slug' => $slug,
                'name' => (string) $category['name'],
                'expected_subs' => count($expectedSlugs),
                'db_subs' => count($actualSlugs),
                'ok' => $missing === [] && $extra === [] && $hubService !== null,
                'missing_slugs' => $missing,
                'extra_slugs' => $extra,
            ];
        }

        $hubsInDb = collect($rows)->filter(fn (array $row) => $this->findBySlug($row['slug']) !== null)->count();

        return [
            'ok' => collect($rows)->every(fn (array $row) => $row['ok']) && $hubsInDb === count($categories),
            'expected_categories' => count($categories),
            'expected_subcategories' => $expectedSubs,
            'hubs_in_db' => $hubsInDb,
            'subs_in_db' => $dbSubs,
            'categories' => $rows,
        ];
    }

    /**
     * @return Collection<int, Service>
     */
    public function allActive(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return Cache::remember('yuktione.catalog.categories', 300, function () {
            return Service::query()->active()->ordered()->get();
        });
    }

    /**
     * @return Collection<int, Service>
     */
    public function forHomepage(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return $this->publicHubs();
    }

    /**
     * Canonical Category Management slugs used by Explore Tools filters.
     *
     * @return list<string>
     */
    public static function toolsCategorySlugs(): array
    {
        return array_keys(self::DEFAULT_PRESENTATION);
    }

    /**
     * @return Collection<int, Service>
     */
    public function forExploreTools(): Collection
    {
        if (! $this->categoriesAvailable()) {
            return collect();
        }

        return Cache::remember('yuktione.catalog.explore-tool-categories', 300, function () {
            $catalogueHubs = $this->publicHubs();
            $catalogueSlugs = self::catalogueHubSlugs();

            // Approved nine catalogue hubs always drive /tools filters (even when show_in_explore_tools is off).
            $extras = Service::query()
                ->exploreTools()
                ->when($catalogueHubs->isNotEmpty(), fn ($query) => $query->whereNotIn('slug', $catalogueSlugs))
                ->ordered()
                ->get();

            if ($catalogueHubs->isNotEmpty()) {
                return $catalogueHubs->concat($extras)->values();
            }

            return Service::query()->exploreTools()->ordered()->get();
        });
    }

    /**
     * Presentation map keyed by slug for ToolsCatalog / views.
     *
     * @return array<string, array{label: string, tone: string, icon: string, id?: int}>
     */
    public function toolsCategoryMap(): array
    {
        $rows = $this->forExploreTools();
        if ($rows->isEmpty()) {
            return self::FALLBACK_CATEGORIES;
        }

        $map = [];
        foreach ($rows as $category) {
            $presentation = self::DEFAULT_PRESENTATION[$category->slug] ?? ['tone' => 'mint', 'icon' => 'leaf'];
            $map[$category->slug] = [
                'label' => $category->name,
                'tone' => $category->tone ?: $presentation['tone'],
                'icon' => $category->icon_name ?: $presentation['icon'],
                'id' => $category->id,
            ];
        }

        return $map;
    }

    /**
     * Discovery map for ExploreCatalog-compatible consumers.
     *
     * @return array<string, array{label: string, tone: string, icon: string, needles: list<string>}>
     */
    public function discoveryCategoryMap(): array
    {
        $rows = $this->publicHubs();
        if ($rows->isEmpty()) {
            $legacy = [];
            foreach (self::catalogueHubSlugs() as $slug) {
                $presentation = self::DEFAULT_PRESENTATION[$slug] ?? ['tone' => 'mint', 'icon' => 'leaf'];
                $legacy[$slug] = [
                    'label' => self::FALLBACK_CATEGORIES[$slug]['label'] ?? $slug,
                    'tone' => $presentation['tone'],
                    'icon' => $presentation['icon'],
                    'needles' => self::DEFAULT_NEEDLES[$slug] ?? [],
                ];
            }

            return $legacy;
        }

        $map = [];
        foreach ($rows as $category) {
            $presentation = self::DEFAULT_PRESENTATION[$category->slug] ?? ['tone' => 'mint', 'icon' => 'leaf'];
            $map[$category->slug] = [
                'label' => $category->name,
                'tone' => $category->tone ?: $presentation['tone'],
                'icon' => $category->icon_name ?: $presentation['icon'],
                'needles' => is_array($category->discovery_needles) && $category->discovery_needles !== []
                    ? $category->discovery_needles
                    : (self::DEFAULT_NEEDLES[$category->slug] ?? []),
            ];
        }

        return $map;
    }

    public function findBySlug(string $slug): ?Service
    {
        $canonical = $this->canonicalizeSlug($slug) ?? $slug;

        if (! $this->categoriesAvailable()) {
            return null;
        }

        return Service::query()->where('slug', $canonical)->first();
    }

    public function canonicalizeSlug(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        if (isset(self::GROUP_ALIASES[$slug])) {
            return self::GROUP_ALIASES[$slug][0] ?? null;
        }

        return self::SLUG_ALIASES[$slug] ?? $slug;
    }

    /**
     * Expand a request category (including compound aliases) to tool category slugs.
     *
     * @return list<string>
     */
    public function expandToToolSlugs(?string $slug): array
    {
        if ($slug === null || $slug === '') {
            return [];
        }

        if (isset(self::GROUP_ALIASES[$slug])) {
            return self::GROUP_ALIASES[$slug];
        }

        $canonical = $this->canonicalizeSlug($slug);

        return $canonical ? [$canonical] : [];
    }

    /**
     * tool slug => category slug from pivot (with TOOL_PLACEMENT fallback).
     *
     * @return array<string, string>
     */
    public function toolCategoryPlacement(): array
    {
        if (! (self::$categoryToolTable ??= Schema::hasTable('category_tool'))) {
            return $this->legacyToolPlacement();
        }

        return Cache::remember('yuktione.catalog.category-tool-map', 300, function () {
            $pivot = CategoryTool::query()
                ->where('is_visible', true)
                ->with(['category:id,slug', 'tool:id,slug'])
                ->orderBy('display_order')
                ->get();

            if ($pivot->isEmpty()) {
                return $this->legacyToolPlacement();
            }

            $map = [];
            foreach ($pivot as $row) {
                if (! $row->tool || ! $row->category) {
                    continue;
                }
                // First assignment wins (lowest display_order).
                if (! isset($map[$row->tool->slug])) {
                    $map[$row->tool->slug] = $this->canonicalizeSlug($row->category->slug)
                        ?? $row->category->slug;
                }
            }

            return $map !== [] ? $map : $this->legacyToolPlacement();
        });
    }

    /**
     * @return array<string, string>
     */
    private function legacyToolPlacement(): array
    {
        $map = [];
        foreach (ToolsCatalog::legacyToolPlacement() as $toolSlug => $meta) {
            $map[$toolSlug] = $this->canonicalizeSlug($meta['tools']) ?? $meta['tools'];
        }

        return $map;
    }

    public function redirectTargetForLegacySlug(string $slug): ?string
    {
        if (isset(self::GROUP_ALIASES[$slug])) {
            return self::GROUP_ALIASES[$slug][0] ?? null;
        }

        if (isset(self::SLUG_ALIASES[$slug])) {
            return self::SLUG_ALIASES[$slug];
        }

        return null;
    }
}
