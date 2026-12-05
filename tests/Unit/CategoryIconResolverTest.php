<?php

namespace Tests\Unit;

use App\Support\CategoryIconResolver;
use Tests\TestCase;

class CategoryIconResolverTest extends TestCase
{
    public function test_resolves_all_supplied_category_icon_slugs(): void
    {
        $resolver = new CategoryIconResolver();
        $icons = [
            'career-counselling' => 'career-counselling.svg',
            'mental-wellness' => 'mental-wellness.svg',
            'nutrition' => 'nutrition.svg',
            'fitness' => 'fitness.svg',
            'business-consulting' => 'business-consulting.svg',
            'astrology' => 'astrology.svg',
            'tarot' => 'tarot.svg',
            'tax-matters' => 'accounting-tax.svg',
            'investments' => 'investments.svg',
            'image-consultant' => 'image-consultant.svg',
        ];

        foreach ($icons as $slug => $filename) {
            $url = $resolver->resolve($slug);

            $this->assertNotNull($url);
            $this->assertStringEndsWith('/'.$filename, $url);
            $this->assertFileExists(public_path('assets/experts/decorations/images/yuktione-10-category-icons/category-icons/'.$filename));
        }
    }

    public function test_normalizes_category_name_variations_and_keeps_unknown_fallbacks(): void
    {
        $resolver = new CategoryIconResolver();

        $this->assertStringEndsWith('/mental-wellness.svg', $resolver->resolve('Psychology / Mental Wellness'));
        $this->assertStringEndsWith('/nutrition.svg', $resolver->resolve('Nutrition / Healthy Living'));
        $this->assertStringEndsWith('/business-consulting.svg', $resolver->resolve('Business Consulting / Business Counsellor'));
        $this->assertStringEndsWith('/astrology.svg', $resolver->resolve('Astrology / Astrologers'));
        $this->assertStringEndsWith('/accounting-tax.svg', $resolver->resolve('Accounting / Tax Matters / Tax Experts'));
        $this->assertStringEndsWith('/investments.svg', $resolver->resolve('Investments / Investment Experts'));
        $this->assertNull($resolver->resolve('an-unmapped-category'));
    }

    public function test_resolves_existing_database_slug_variants(): void
    {
        $resolver = new CategoryIconResolver();
        $slugs = [
            'top-accounting-tax-filing-consultant-online-services-india' => 'accounting-tax.svg',
            'top-online-astrologers-india' => 'astrology.svg',
            'best-online-business-counsellor-india' => 'business-consulting.svg',
            'best-career-counsellor-online-india' => 'career-counselling.svg',
            'estate-and-will-planners' => 'investments.svg',
            'best-online-professional-image-consultant-india' => 'image-consultant.svg',
            'best-dieticians-nutritionists-online-india' => 'nutrition.svg',
            'best-physical-trainers-online-india' => 'fitness.svg',
            'best-online-psychologists-india' => 'mental-wellness.svg',
        ];

        foreach ($slugs as $slug => $filename) {
            $this->assertStringEndsWith('/'.$filename, $resolver->resolve($slug));
        }
    }

    public function test_category_glyph_uses_custom_asset_or_existing_fallback(): void
    {
        $customIcon = view('frontend.partials.category-glyph', [
            'icon' => 'lotus',
            'categorySlug' => 'mental-wellness',
        ])->render();
        $fallbackIcon = view('frontend.partials.category-glyph', [
            'icon' => 'career',
            'categorySlug' => 'unmapped-category',
        ])->render();

        $this->assertStringContainsString('mental-wellness.svg', $customIcon);
        $this->assertStringContainsString('<svg', $fallbackIcon);
        $this->assertStringNotContainsString('yk-category-icon-svg', $fallbackIcon);
    }
}
