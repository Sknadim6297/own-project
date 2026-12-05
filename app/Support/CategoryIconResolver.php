<?php

namespace App\Support;

use Illuminate\Support\Str;

class CategoryIconResolver
{
    private const ASSET_DIRECTORY = 'assets/experts/decorations/images/yuktione-10-category-icons/category-icons';

    private const ICONS = [
        'career-counselling' => 'career-counselling.svg',
        'career-counseling' => 'career-counselling.svg',
        'career-counsellor' => 'career-counselling.svg',
        'career-counselor' => 'career-counselling.svg',
        'career-business' => 'career-counselling.svg',
        'mental-wellness' => 'mental-wellness.svg',
        'mental-health' => 'mental-wellness.svg',
        'psychology' => 'mental-wellness.svg',
        'psychology-mental-wellness' => 'mental-wellness.svg',
        'best-online-psychologists-india' => 'mental-wellness.svg',
        'nutrition' => 'nutrition.svg',
        'healthy-living' => 'nutrition.svg',
        'nutrition-healthy-living' => 'nutrition.svg',
        'fitness' => 'fitness.svg',
        'vitality' => 'fitness.svg',
        'fitness-vitality' => 'fitness.svg',
        'business-consulting' => 'business-consulting.svg',
        'business-counselling' => 'business-consulting.svg',
        'business-counseling' => 'business-consulting.svg',
        'business-counsellor' => 'business-consulting.svg',
        'business-counselor' => 'business-consulting.svg',
        'business-consulting-business-counsellor' => 'business-consulting.svg',
        'business-consulting-business-counselor' => 'business-consulting.svg',
        'best-online-business-counsellor-india' => 'business-consulting.svg',
        'astrology' => 'astrology.svg',
        'astrologer' => 'astrology.svg',
        'astrologers' => 'astrology.svg',
        'astrology-astrologers' => 'astrology.svg',
        'astrology-tarot' => 'astrology.svg',
        'top-online-astrologers-india' => 'astrology.svg',
        'tarot' => 'tarot.svg',
        'accounting' => 'accounting-tax.svg',
        'accounting-tax' => 'accounting-tax.svg',
        'tax' => 'accounting-tax.svg',
        'tax-matters' => 'accounting-tax.svg',
        'tax-expert' => 'accounting-tax.svg',
        'tax-experts' => 'accounting-tax.svg',
        'accounting-tax-matters-tax-experts' => 'accounting-tax.svg',
        'top-accounting-tax-filing-consultant-online-services-india' => 'accounting-tax.svg',
        'investments' => 'investments.svg',
        'investment' => 'investments.svg',
        'investment-expert' => 'investments.svg',
        'investment-experts' => 'investments.svg',
        'investments-investment-experts' => 'investments.svg',
        'money-finance' => 'investments.svg',
        'finance' => 'investments.svg',
        'estate-and-will-planners' => 'investments.svg',
        'image-consultant' => 'image-consultant.svg',
        'best-online-professional-image-consultant-india' => 'image-consultant.svg',
        'best-dieticians-nutritionists-online-india' => 'nutrition.svg',
        'best-physical-trainers-online-india' => 'fitness.svg',
        'best-career-counsellor-online-india' => 'career-counselling.svg',
        'image-consultants' => 'image-consultant.svg',
        'image-consulting' => 'image-consultant.svg',
    ];

    public function resolve(?string $categorySlug): ?string
    {
        $slug = Str::slug((string) $categorySlug);
        $filename = self::ICONS[$slug] ?? null;

        return $filename === null
            ? null
            : asset(self::ASSET_DIRECTORY.'/'.$filename);
    }
}
