<?php

namespace App\Support\Catalogue;

/**
 * Explicit old → new catalogue mapping for professionals (by semantics, never by hard-coded DB IDs).
 * Unmapped professionals are left unchanged and reported by the sync command.
 */
final class YuktiOneCatalogueProfessionalMapping
{
    /**
     * Map consultation offering keys (ExpertConsultationCatalogue) and/or sub-service slugs
     * to canonical category slug + optional sub-service slugs professionals should hold.
     *
     * @return list<array{
     *     label: string,
     *     offering_keys?: list<string>,
     *     service_slugs?: list<string>,
     *     service_names?: list<string>,
     *     specialization_needles?: list<string>,
     *     old_sub_slugs?: list<string>,
     *     category_slug: string,
     *     sub_slugs?: list<string>
     * }>
     */
    public static function rules(): array
    {
        return [
            [
                'label' => 'Psychologists → Mental Wellness',
                'offering_keys' => ['psychologists'],
                'service_slugs' => ['psychologists', 'psychologist', 'consult-psychologists'],
                'specialization_needles' => ['psycholog', 'therap', 'counsel', 'mental'],
                'category_slug' => 'mental-wellness',
            ],
            [
                'label' => 'Nutritionists → Nutrition & Diet',
                'offering_keys' => ['nutritionists'],
                'service_slugs' => ['nutritionists', 'nutritionist', 'dietitian', 'dietician'],
                'specialization_needles' => ['nutrition', 'diet'],
                'old_sub_slugs' => ['weight-management', 'diet-planning'],
                'category_slug' => 'nutrition-and-diet',
                'sub_slugs' => ['weight-management'],
            ],
            [
                'label' => 'Physical trainers → Physical Fitness',
                'offering_keys' => ['physical-trainers'],
                'service_slugs' => ['physical-trainers', 'physical-trainer'],
                'specialization_needles' => ['trainer', 'fitness', 'yoga'],
                'category_slug' => 'physical-fitness',
            ],
            [
                'label' => 'Career counsellor → Career Counselling',
                'offering_keys' => ['career-counsellor'],
                'service_slugs' => ['career-counsellor', 'career-counsellors', 'consult-career-counsellor'],
                'specialization_needles' => ['career'],
                'category_slug' => 'career-counselling',
            ],
            [
                'label' => 'Business counsellor → Business Consulting',
                'offering_keys' => ['business-counsellor'],
                'service_slugs' => ['business-counsellor', 'business-consultant', 'consult-business-counsellor'],
                'specialization_needles' => ['business'],
                'category_slug' => 'business-consulting',
            ],
            [
                'label' => 'Tax experts → Tax Consulting',
                'offering_keys' => ['accounting-tax'],
                'service_slugs' => ['accounting-and-tax-experts', 'consult-accounting-tax'],
                'specialization_needles' => ['tax', 'account', 'gst', 'itr'],
                'category_slug' => 'tax-consulting',
            ],
            [
                'label' => 'Financial experts → Finance & Investments',
                'offering_keys' => ['financial-experts'],
                'service_slugs' => ['financial-experts', 'consult-financial-experts'],
                'specialization_needles' => ['finance', 'invest', 'mutual fund', 'insurance'],
                'category_slug' => 'finance-and-investments',
            ],
            [
                'label' => 'Estate planners → Finance & Investments (estate sub)',
                'offering_keys' => ['estate-will'],
                'service_slugs' => ['estate-and-will-planners', 'consult-estate-will'],
                'specialization_needles' => ['estate', 'will'],
                'category_slug' => 'finance-and-investments',
                'sub_slugs' => ['will-and-estate-planning'],
            ],
            [
                'label' => 'Astrologers → Astrology',
                'offering_keys' => ['astrologers'],
                'service_slugs' => ['astrologers', 'astrologer', 'consult-astrologers'],
                'specialization_needles' => ['astrolog', 'kundli', 'numerolog'],
                'old_sub_slugs' => ['palm-reading', 'tarot-card-reading', 'vastu-consultant', 'vastu'],
                'category_slug' => 'astrology',
                'sub_slugs' => ['vedic-astrology', 'vastu'],
            ],
            [
                'label' => 'Tarot subs → Tarot Reading',
                'old_sub_slugs' => ['tarrot-card-reading', 'tarot-card-reading', 'tarot-reading'],
                'specialization_needles' => ['tarot'],
                'category_slug' => 'tarot-reading',
                'sub_slugs' => ['general-life-guidance'],
            ],
            [
                'label' => 'Legacy interior / image / influencer (unchanged service, inactive hub only)',
                'offering_keys' => ['interior-designers', 'image-consultant', 'influencers'],
                'category_slug' => 'mental-wellness',
            ],
        ];
    }
}