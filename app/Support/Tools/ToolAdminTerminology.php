<?php

namespace App\Support\Tools;

/**
 * Admin copy for the tools registry — clarifies registry categories vs module keys vs Explore catalogue hubs.
 */
final class ToolAdminTerminology
{
    /**
     * Nearest YuktiOne consultation catalogue hub name(s) for a tool registry category slug.
     * Display hints only; registry names and slugs in the database are unchanged.
     *
     * @return list<string>
     */
    public static function catalogueHubHintsForRegistrySlug(?string $registrySlug): array
    {
        return match ($registrySlug) {
            'psychology' => ['Mental Wellness'],
            'career-guidance' => ['Career Counselling'],
            'nutrition' => ['Nutrition & Diet', 'Physical Fitness'],
            'astrology-tarot' => ['Astrology', 'Tarot Reading'],
            'money-finance' => ['Finance & Investments'],
            'parenting', 'spirituality' => ['Mental Wellness'],
            default => [],
        };
    }

    public static function formatCatalogueHubHints(?string $registrySlug): string
    {
        $hints = self::catalogueHubHintsForRegistrySlug($registrySlug);

        return $hints === [] ? '—' : implode(', ', $hints);
    }
}