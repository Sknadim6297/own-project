<?php

namespace App\Support\Catalogue;

/**
 * Canonical YuktiOne consultation catalogue (9 categories, 45 sub-categories).
 * Seed source for DB master catalogue (approved YuktiOne Service Catalogue HTML). Runtime uses {@see CatalogueMaster}.
 */
final class YuktiOneServiceCatalogue
{
    public const VERSION = '2027-01-01-catalogue-final';

    public const CONFIRM_APPLY = 'sync-yuktione-catalogue-v1';

    /** @var list<string> */
    public const LEGACY_HUB_SLUGS_TO_RETIRE = [
        'nutrition',
        'fitness',
        'tax-matters',
        'investments',
        'tarot',
    ];

    /**
     * @return list<array{
     *     order: int,
     *     name: string,
     *     slug: string,
     *     booking_mode: 'paid'|'free_scoping',
     *     icon: string,
     *     subcategories: list<array{name: string, slug: string, whatsapp_code: string, order: int}>
     * }>
     */
    public static function categories(): array
    {
        return [
            self::cat(1, 'Mental Wellness', 'mental-wellness', 'paid', '🧠', [
                ['Relationship Counselling', 'relationship-counselling', 'MW-1'],
                ['Parenting & Family', 'parenting-and-family', 'MW-2'],
                ['Stress & Anxiety', 'stress-and-anxiety', 'MW-3'],
                ['Depression & Low Mood', 'depression-and-low-mood', 'MW-4'],
                ['Trauma Healing', 'trauma-healing', 'MW-5'],
                ['Personal Development', 'personal-development', 'MW-6'],
            ]),
            self::cat(2, 'Nutrition & Diet', 'nutrition-and-diet', 'paid', '🥗', [
                ['Weight Management', 'weight-management', 'ND-1'],
                ['Clinical Nutrition', 'clinical-nutrition', 'ND-2'],
                ['Diet Planning', 'diet-planning', 'ND-3'],
                ['Sports Nutrition', 'sports-nutrition', 'ND-4'],
                ['PCOS & Hormonal Nutrition', 'pcos-and-hormonal-nutrition', 'ND-5'],
            ]),
            self::cat(3, 'Physical Fitness', 'physical-fitness', 'paid', '💪', [
                ['Personal Training', 'personal-training', 'PF-1'],
                ['Yoga', 'yoga', 'PF-2'],
                ['Zumba & Dance Fitness', 'zumba-and-dance-fitness', 'PF-3'],
                ['Fat Loss & Toning', 'fat-loss-and-toning', 'PF-4'],
                ['Mobility & Flexibility', 'mobility-and-flexibility', 'PF-5'],
            ]),
            self::cat(4, 'Career Counselling', 'career-counselling', 'paid', '🎯', [
                ['Academic Counselling', 'academic-counselling', 'CC-1'],
                ['Study Abroad', 'study-abroad', 'CC-2'],
                ['Career Planning', 'career-planning', 'CC-3'],
                ['Job Guidance', 'job-guidance', 'CC-4'],
                ['Resume & Interview Preparation', 'resume-and-interview-preparation', 'CC-5'],
            ]),
            self::cat(5, 'Business Consulting', 'business-consulting', 'free_scoping', '📈', [
                ['Business Growth', 'business-growth', 'BC-1'],
                ['Business Coaching', 'business-coaching', 'BC-2'],
                ['Marketing Strategy', 'marketing-strategy', 'BC-3'],
                ['Business Research', 'business-research', 'BC-4'],
                ['Fractional CFO', 'fractional-cfo', 'BC-5'],
            ]),
            self::cat(6, 'Tax Consulting', 'tax-consulting', 'free_scoping', '🧾', [
                ['Income Tax & ITR Filing', 'income-tax-and-itr-filing', 'TX-1'],
                ['Tax Planning', 'tax-planning', 'TX-2'],
                ['GST & Compliance', 'gst-and-compliance', 'TX-3'],
                ['Tax Audit & Advisory', 'tax-audit-and-advisory', 'TX-4'],
            ]),
            self::cat(7, 'Finance & Investments', 'finance-and-investments', 'free_scoping', '💰', [
                ['Mutual Fund Investments', 'mutual-fund-investments', 'FI-1'],
                ['Financial Goal Planning', 'financial-goal-planning', 'FI-2'],
                ['Wealth Solutions', 'wealth-solutions', 'FI-3'],
                ['Insurance Solutions', 'insurance-solutions', 'FI-4'],
                ['Will & Estate Planning', 'will-and-estate-planning', 'FI-5'],
            ]),
            self::cat(8, 'Astrology', 'astrology', 'paid', '🔮', [
                ['Vedic Astrology', 'vedic-astrology', 'AS-1'],
                ['Kundli Analysis', 'kundli-analysis', 'AS-2'],
                ['Numerology', 'numerology', 'AS-3'],
                ['Career Astrology', 'career-astrology', 'AS-4'],
                ['Relationship & Marriage', 'relationship-and-marriage', 'AS-5'],
                ['Vastu', 'vastu', 'AS-6'],
            ]),
            self::cat(9, 'Tarot Reading', 'tarot-reading', 'paid', '🃏', [
                ['Love & Relationship', 'love-and-relationship', 'TR-1'],
                ['Career & Finance', 'career-and-finance', 'TR-2'],
                ['General Life Guidance', 'general-life-guidance', 'TR-3'],
                ['Yes/No Quick Questions', 'yes-no-quick-questions', 'TR-4'],
            ]),
        ];
    }

    /** @return array<string, string> */
    public static function legacyHubSlugAliases(): array
    {
        return [
            'nutrition' => 'nutrition-and-diet',
            'fitness' => 'physical-fitness',
            'tax-matters' => 'tax-consulting',
            'investments' => 'finance-and-investments',
            'tarot' => 'tarot-reading',
            'mental-health' => 'mental-wellness',
        ];
    }

    public static function whatsAppPrefill(string $categoryName, string $subName, string $code): string
    {
        return sprintf(
            "Hi YuktiOne, I'm looking for help with %s – %s. [%s]",
            $categoryName,
            $subName,
            $code
        );
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $subs
     * @return array<string, mixed>
     */
    private static function cat(int $order, string $name, string $slug, string $bookingMode, string $icon, array $subs): array
    {
        $subcategories = [];
        foreach ($subs as $index => [$subName, $subSlug, $waCode]) {
            $subcategories[] = [
                'order' => $index + 1,
                'name' => $subName,
                'slug' => $subSlug,
                'whatsapp_code' => $waCode,
            ];
        }

        return [
            'order' => $order,
            'name' => $name,
            'slug' => $slug,
            'booking_mode' => $bookingMode,
            'icon' => $icon,
            'subcategories' => $subcategories,
        ];
    }
}