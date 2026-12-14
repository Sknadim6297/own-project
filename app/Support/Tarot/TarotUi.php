<?php

namespace App\Support\Tarot;

/**
 * Presentation helpers for Tarot Reflection UI only.
 * Does not alter deck meanings, draw security, or catalog content.
 */
final class TarotUi
{
    /**
     * Short disclaimer shown on the focus (Step 1) screen — matches journey HTML.
     */
    public static function focusScreenNote(): string
    {
        return "For personal reflection only. Cards don't predict the future or what others think.";
    }

    /**
     * Footer note on reveal/results (s5) — matches journey HTML `.note`.
     */
    public static function resultsScreenNote(): string
    {
        return 'For personal reflection only, not prediction or professional advice.';
    }

    /**
     * @return array{icon: string, emoji: string, blurb: string, svg: string}
     */
    public static function categoryPresentation(string $key): array
    {
        return match ($key) {
            'love-relationships' => [
                'icon' => 'heart',
                'emoji' => '',
                'blurb' => 'Connection and emotional clarity',
                'svg' => '<path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/>',
            ],
            'career-work' => [
                'icon' => 'briefcase',
                'emoji' => '',
                'blurb' => 'Direction and work choices',
                'svg' => '<rect x="4" y="8" width="16" height="11" rx="2"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
            ],
            'money-finances' => [
                'icon' => 'wallet',
                'emoji' => '',
                'blurb' => 'Security and money habits',
                'svg' => '<rect x="3" y="7" width="18" height="12" rx="2"/><path d="M16 13h2M3 10h18"/>',
            ],
            'personal-growth' => [
                'icon' => 'sprout',
                'emoji' => '',
                'blurb' => 'Self-awareness and habits',
                'svg' => '<path d="M12 21V11M12 11c0-4 3-6 7-6 0 4-3 6-7 6zM12 14c0-3-2-5-6-5 0 3 2 5 6 5z"/>',
            ],
            'life-direction' => [
                'icon' => 'compass',
                'emoji' => '',
                'blurb' => 'Values and next steps',
                'svg' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
            ],
            'general-guidance' => [
                'icon' => 'sparkles',
                'emoji' => '',
                'blurb' => 'A broad look at today',
                'svg' => '<path d="M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2z"/>',
            ],
            default => [
                'icon' => 'sparkles',
                'emoji' => '',
                'blurb' => 'Reflective guidance for your question.',
                'svg' => '<path d="M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2z"/>',
            ],
        };
    }

    public static function categoryIcon(string $key): string
    {
        return self::categoryPresentation($key)['icon'];
    }

    /** Inline SVG path markup for focus cards (journey HTML parity). */
    public static function categorySvg(string $key): string
    {
        return self::categoryPresentation($key)['svg'];
    }

    /** @deprecated Use categoryIcon(); retained for API shape compatibility. */
    public static function categoryEmoji(string $key): string
    {
        return self::categoryPresentation($key)['emoji'];
    }

    public static function suitIcon(?string $suit, string $arcana = 'minor'): string
    {
        if ($arcana === 'major') {
            return 'sparkles';
        }

        return match ($suit) {
            'wands' => 'asterisk',
            'cups' => 'heart',
            'swords' => 'swords',
            'pentacles' => 'circle-dot',
            default => 'sparkles',
        };
    }

    /** @deprecated Use suitIcon(); retained for API glyph consumers. */
    public static function suitGlyph(?string $suit, string $arcana = 'minor'): string
    {
        return '';
    }

    public static function suitLabel(?string $suit, string $arcana = 'minor'): string
    {
        if ($arcana === 'major') {
            return 'Major Arcana';
        }

        return match ($suit) {
            'wands' => 'Wands',
            'cups' => 'Cups',
            'swords' => 'Swords',
            'pentacles' => 'Pentacles',
            default => 'Minor Arcana',
        };
    }

    public static function imageUrl(?string $imagePath): ?string
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return null;
        }

        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return $imagePath;
        }

        $publicRelative = ltrim($imagePath, '/');
        if (is_file(public_path($publicRelative))) {
            return asset($publicRelative);
        }

        if (is_file(public_path('storage/'.$publicRelative))) {
            return asset('storage/'.$publicRelative);
        }

        return asset($publicRelative);
    }
}
