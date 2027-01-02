<?php

namespace App\Support\Experts;

use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Semantic Experts catalogue. Mapping uses names/slugs only — never numeric service IDs.
 *
 * Explore Tools hubs (Mental Wellness, Tax Matters, …) share the `services` table
 * with historical consultation offerings (Psychologists, Nutritionists, …).
 * Those two roles must not be collapsed by ID coincidence across environments.
 */
class ExpertConsultationCatalogue
{
    /**
     * Historical consultation offerings that professionals book against.
     *
     * @var list<array{key: string, category: string, names: list<string>, slugs: list<string>}>
     */
    public const CONSULTATION_OFFERINGS = [
        [
            'key' => 'psychologists',
            'category' => 'mental-health',
            'names' => ['Psychologists', 'Psychologist'],
            'slugs' => ['consult-psychologists', 'psychologists', 'psychologist', 'best-online-psychologists-india'],
        ],
        [
            'key' => 'astrologers',
            'category' => 'astrology-tarot',
            'names' => ['Astrologers', 'Astrologer'],
            'slugs' => ['consult-astrologers', 'astrologers', 'astrologer'],
        ],
        [
            'key' => 'career-counsellor',
            'category' => 'career-business',
            'names' => ['Career Counsellor', 'Career Counsellors', 'Career Counselor', 'Career Counselors'],
            'slugs' => ['consult-career-counsellor', 'career-counsellor', 'career-counsellors', 'career-counselor', 'career-counselors'],
        ],
        [
            'key' => 'business-counsellor',
            'category' => 'career-business',
            'names' => ['Business Counsellor', 'Business Counsellors', 'Business Counselor', 'Business Consultant'],
            'slugs' => ['consult-business-counsellor', 'business-counsellor', 'business-counsellors', 'business-counselor', 'business-consultant'],
        ],
        [
            'key' => 'estate-will',
            'category' => 'money-finance',
            'names' => ['Estate and Will Planners', 'Estate and Will Planner'],
            'slugs' => ['consult-estate-will', 'estate-and-will-planners', 'estate-will-planners'],
        ],
        [
            'key' => 'accounting-tax',
            'category' => 'money-finance',
            'names' => ['Accounting and tax experts', 'Accounting and Tax Experts', 'Tax experts'],
            'slugs' => ['consult-accounting-tax', 'accounting-and-tax-experts', 'accounting-tax-experts'],
        ],
        [
            'key' => 'image-consultant',
            'category' => 'lifestyle',
            'names' => ['Image Consultant', 'Image Consultants'],
            'slugs' => ['consult-image-consultant', 'image-consultant', 'image-consultants'],
        ],
        [
            'key' => 'influencers',
            'category' => 'lifestyle',
            'names' => ['Influencers', 'Influencer'],
            'slugs' => ['consult-influencers', 'influencers', 'influencer'],
        ],
        [
            'key' => 'interior-designers',
            'category' => 'creativity',
            'names' => ['Interior Designers', 'Interior Designer'],
            'slugs' => ['consult-interior-designers', 'interior-designers', 'interior-designer'],
        ],
        [
            'key' => 'financial-experts',
            'category' => 'money-finance',
            'names' => ['Financial Experts', 'Financial Expert'],
            'slugs' => ['consult-financial-experts', 'financial-experts', 'financial-expert'],
        ],
        [
            'key' => 'nutritionists',
            'category' => 'nutrition-fitness',
            'names' => ['Nutritionists', 'Nutritionist', 'Dietitian', 'Dietician'],
            'slugs' => ['consult-nutritionists', 'nutritionists', 'nutritionist', 'dietitian', 'dietician'],
        ],
        [
            'key' => 'physical-trainers',
            'category' => 'nutrition-fitness',
            'names' => ['Physical Trainers', 'Physical Trainer'],
            'slugs' => ['consult-physical-trainers', 'physical-trainers', 'physical-trainer'],
        ],
        [
            'key' => 'tarot-card-reading',
            'category' => 'astrology-tarot',
            'names' => ['Tarrot Card Reading', 'Tarot Card Reading'],
            'slugs' => ['consult-tarot-card-reading', 'tarrot-card-reading', 'tarot-card-reading'],
        ],
    ];

    /**
     * Consultation child offerings that historically lived on Explore hubs.
     * Matched by name/slug only — never by numeric IDs.
     *
     * @var list<array{key: string, offering: string, names: list<string>, slugs: list<string>}>
     */
    public const CONSULTATION_SUBSERVICES = [
        [
            'key' => 'tarot-card-reading',
            'offering' => 'astrologers',
            'names' => ['Tarrot Card Reading', 'Tarot Card Reading', 'Tarot Reading'],
            'slugs' => ['tarrot-card-reading', 'tarot-card-reading', 'tarot-reading'],
        ],
        [
            'key' => 'palm-reading',
            'offering' => 'astrologers',
            'names' => ['Palm reading', 'Palm Reading', 'Palmistry'],
            'slugs' => ['palm-reading', 'palmistry'],
        ],
        [
            'key' => 'vastu-consultant',
            'offering' => 'astrologers',
            'names' => ['Vastu Consultant', 'Vastu', 'Vastu Consultation'],
            'slugs' => ['vastu-consultant', 'vastu', 'vastu-consultation'],
        ],
    ];

    /**
     * Canonical Explore Tools category rows stored in `services`.
     * These are discovery hubs, not consultation offerings.
     *
     * @var list<array{slug: string, names: list<string>, related_hub: string}>
     */
    public const EXPLORE_HUBS = [
        ['slug' => 'mental-wellness', 'names' => ['Mental Wellness'], 'related_hub' => 'mental-health'],
        ['slug' => 'career-counselling', 'names' => ['Career Counselling', 'Career Counseling'], 'related_hub' => 'career-business'],
        ['slug' => 'nutrition', 'names' => ['Nutrition'], 'related_hub' => 'nutrition-fitness'],
        ['slug' => 'fitness', 'names' => ['Fitness'], 'related_hub' => 'nutrition-fitness'],
        ['slug' => 'astrology', 'names' => ['Astrology'], 'related_hub' => 'astrology-tarot'],
        ['slug' => 'tarot', 'names' => ['Tarot'], 'related_hub' => 'astrology-tarot'],
        ['slug' => 'business-consulting', 'names' => ['Business Consulting'], 'related_hub' => 'career-business'],
        ['slug' => 'tax-matters', 'names' => ['Tax Matters'], 'related_hub' => 'money-finance'],
        ['slug' => 'investments', 'names' => ['Investments'], 'related_hub' => 'money-finance'],
        // Production Tools chip; preserved as an Explore hub row, not the consultation offering.
        ['slug' => 'best-online-interior-designers-india', 'names' => ['Interior Designers'], 'related_hub' => 'creativity'],
    ];

    /**
     * Specialization aliases that resolve to a consultation offering key.
     *
     * @var array<string, string>
     */
    /**
     * Approved 9×45 catalogue hub slug for each consultation offering key (no compound hubs).
     *
     * @var array<string, string>
     */
    public const OFFERING_TO_CATALOGUE_HUB = [
        'psychologists' => 'mental-wellness',
        'nutritionists' => 'nutrition-and-diet',
        'physical-trainers' => 'physical-fitness',
        'career-counsellor' => 'career-counselling',
        'business-counsellor' => 'business-consulting',
        'accounting-tax' => 'tax-consulting',
        'financial-experts' => 'finance-and-investments',
        'estate-will' => 'finance-and-investments',
        'astrologers' => 'astrology',
        'tarot-card-reading' => 'tarot-reading',
    ];

    /** @var array<string, array{0: string, 1: string}> legacy sub slug → [hub slug, catalogue sub slug] */
    public const LEGACY_SUB_TO_CATALOGUE_SUB = [
        'tarrot-card-reading' => ['tarot-reading', 'general-life-guidance'],
        'tarot-card-reading' => ['tarot-reading', 'general-life-guidance'],
        'tarot-reading' => ['tarot-reading', 'general-life-guidance'],
        'weight-management' => ['nutrition-and-diet', 'weight-management'],
        'diet-planning' => ['nutrition-and-diet', 'diet-planning'],
        'will-and-estate-planning' => ['finance-and-investments', 'will-and-estate-planning'],
        'vedic-astrology' => ['astrology', 'vedic-astrology'],
        'vastu' => ['astrology', 'vastu'],
        'vastu-consultant' => ['astrology', 'vastu'],
    ];

    public const SPECIALIZATION_ALIASES = [
        'psychologist' => 'psychologists',
        'psychologists' => 'psychologists',
        'dietitian' => 'nutritionists',
        'dietician' => 'nutritionists',
        'nutritionist' => 'nutritionists',
        'nutritionists' => 'nutritionists',
        'astrologer' => 'astrologers',
        'astrologers' => 'astrologers',
        'physical trainer' => 'physical-trainers',
        'physical trainers' => 'physical-trainers',
        'image consultant' => 'image-consultant',
        'influencer' => 'influencers',
        'influencers' => 'influencers',
        'interior designer' => 'interior-designers',
        'interior designers' => 'interior-designers',
        'career counsellor' => 'career-counsellor',
        'career counselor' => 'career-counsellor',
        'business counsellor' => 'business-counsellor',
        'business counselor' => 'business-counsellor',
        'accounting and tax experts' => 'accounting-tax',
        'estate and will planners' => 'estate-will',
        'financial experts' => 'financial-experts',
        'financial expert' => 'financial-experts',
        'personal finance experts' => 'financial-experts',
        'personal finance expert' => 'financial-experts',
    ];

    public function normalize(?string $value): string
    {
        return Str::of((string) $value)->lower()->trim()->replaceMatches('/\s+/', ' ')->toString();
    }

    /**
     * @return array{role: string, key: ?string, category: ?string, hub_slug: ?string}
     */
    public function classifyService(Service|array $service): array
    {
        $name = $this->normalize(is_array($service) ? ($service['name'] ?? '') : ($service->name ?? ''));
        $slug = $this->normalize(is_array($service) ? ($service['slug'] ?? '') : ($service->slug ?? ''));

        foreach (self::EXPLORE_HUBS as $hub) {
            if ($slug !== '' && $slug === $this->normalize($hub['slug'])) {
                return [
                    'role' => 'explore_hub',
                    'key' => $hub['slug'],
                    'category' => $hub['related_hub'],
                    'hub_slug' => $hub['slug'],
                ];
            }
        }

        foreach (self::CONSULTATION_OFFERINGS as $offering) {
            $names = array_map(fn ($n) => $this->normalize($n), $offering['names']);
            $slugs = array_map(fn ($s) => $this->normalize($s), $offering['slugs']);
            if (in_array($name, $names, true) || ($slug !== '' && in_array($slug, $slugs, true))) {
                return [
                    'role' => 'consultation_offering',
                    'key' => $offering['key'],
                    'category' => $offering['category'],
                    'hub_slug' => null,
                ];
            }
        }

        foreach (self::EXPLORE_HUBS as $hub) {
            $names = array_map(fn ($n) => $this->normalize($n), $hub['names']);
            if (in_array($name, $names, true)) {
                return [
                    'role' => 'explore_hub',
                    'key' => $hub['slug'],
                    'category' => $hub['related_hub'],
                    'hub_slug' => $hub['slug'],
                ];
            }
        }

        return [
            'role' => 'unknown',
            'key' => null,
            'category' => null,
            'hub_slug' => null,
        ];
    }

    public function offeringKeyForSpecialization(?string $specialization): ?string
    {
        $primary = $this->normalize(explode(',', (string) $specialization)[0] ?? '');
        if ($primary === '') {
            return null;
        }

        if (isset(self::SPECIALIZATION_ALIASES[$primary])) {
            return self::SPECIALIZATION_ALIASES[$primary];
        }

        foreach (self::CONSULTATION_OFFERINGS as $offering) {
            foreach ($offering['names'] as $name) {
                if ($this->normalize($name) === $primary) {
                    return $offering['key'];
                }
            }
        }

        return null;
    }

    public function categoryForOfferingKey(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }
        foreach (self::CONSULTATION_OFFERINGS as $offering) {
            if ($offering['key'] === $key) {
                return $offering['category'];
            }
        }

        return null;
    }

    public function catalogueHubSlugForOfferingKey(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        return self::OFFERING_TO_CATALOGUE_HUB[$key] ?? null;
    }

    public function offeringKeyForStoredName(?string $serviceName): ?string
    {
        return $this->offeringKeyForSpecialization($serviceName);
    }

    public function canonicalConsultationSlug(string $offeringKey): string
    {
        return 'consult-'.$offeringKey;
    }

    public function canonicalConsultationName(string $offeringKey): ?string
    {
        foreach (self::CONSULTATION_OFFERINGS as $offering) {
            if ($offering['key'] === $offeringKey) {
                return $offering['names'][0];
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Service>  $services
     */
    public function findConsultationService(Collection $services, string $offeringKey, bool $activeOnly = false): ?Service
    {
        $matches = $services->filter(function (Service $service) use ($offeringKey, $activeOnly) {
            $class = $this->classifyService($service);
            if ($class['role'] !== 'consultation_offering' || $class['key'] !== $offeringKey) {
                return false;
            }
            if ($activeOnly && $service->status !== 'active') {
                return false;
            }

            return true;
        })->values();

        if ($matches->count() !== 1) {
            return null;
        }

        return $matches->first();
    }

    public function familiesConflict(?string $specialization, ?Service $linked, ?string $denormalizedServiceName = null): ?string
    {
        $expectedKey = $this->offeringKeyForSpecialization($specialization);
        $linkedClass = $linked ? $this->classifyService($linked) : ['role' => 'unknown', 'key' => null, 'category' => null];
        $storedName = $this->normalize($denormalizedServiceName);
        $liveName = $linked ? $this->normalize($linked->name) : '';

        if ($storedName !== '' && $liveName !== '' && $storedName !== $liveName) {
            return 'professional_services.service_name ('.$denormalizedServiceName.') disagrees with services.name ('.$linked->name.') for service_id '.$linked->id;
        }

        if ($linkedClass['role'] === 'explore_hub') {
            return 'Linked services row is an Explore Tools hub ('.$linked->name.'), not a consultation offering';
        }

        if ($expectedKey && $linkedClass['role'] === 'consultation_offering' && $linkedClass['key'] !== $expectedKey) {
            return 'Specialization maps to '.$expectedKey.' but linked consultation offering is '.$linkedClass['key'];
        }

        if ($expectedKey && $linkedClass['role'] === 'unknown' && $linked) {
            $expectedCategory = $this->categoryForOfferingKey($expectedKey);
            if ($expectedCategory && $linkedClass['category'] && $linkedClass['category'] !== $expectedCategory) {
                return 'Specialization category '.$expectedCategory.' conflicts with linked service '.$linked->name;
            }
        }

        return null;
    }

    /**
     * @return array{key: ?string, offering: ?string, category: ?string}
     */
    public function classifySubService(object|array $subService): array
    {
        $name = $this->normalize(is_array($subService) ? ($subService['name'] ?? '') : ($subService->name ?? ''));
        $slug = $this->normalize(is_array($subService) ? ($subService['slug'] ?? '') : ($subService->slug ?? ''));

        foreach (self::CONSULTATION_SUBSERVICES as $definition) {
            $names = array_map(fn ($n) => $this->normalize($n), $definition['names']);
            $slugs = array_map(fn ($s) => $this->normalize($s), $definition['slugs']);
            if (in_array($name, $names, true) || ($slug !== '' && in_array($slug, $slugs, true))) {
                return [
                    'key' => $definition['key'],
                    'offering' => $definition['offering'],
                    'category' => $this->categoryForOfferingKey($definition['offering']),
                ];
            }
        }

        return [
            'key' => null,
            'offering' => null,
            'category' => null,
        ];
    }

    public function relatedHubSlugForCategory(?string $categorySlug): ?string
    {
        if ($categorySlug === null || $categorySlug === '') {
            return null;
        }
        foreach (self::EXPLORE_HUBS as $hub) {
            if ($hub['related_hub'] === $categorySlug) {
                return $hub['slug'];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function relatedHubSlugsForCategory(?string $categorySlug): array
    {
        if ($categorySlug === null || $categorySlug === '') {
            return [];
        }

        return array_values(array_map(
            fn (array $hub) => $hub['slug'],
            array_filter(self::EXPLORE_HUBS, fn (array $hub) => $hub['related_hub'] === $categorySlug)
        ));
    }
}
