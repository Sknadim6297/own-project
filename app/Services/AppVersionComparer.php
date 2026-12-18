<?php

namespace App\Services;

/**
 * Numeric semver-like comparison (1.2.10 > 1.2.9). Build numbers compared as integers.
 */
class AppVersionComparer
{
    /**
     * @return int negative if $left < $right, 0 if equal, positive if $left > $right
     */
    public static function compareVersions(string $left, string $right): int
    {
        $a = self::parseVersion($left);
        $b = self::parseVersion($right);
        $len = max(count($a), count($b));

        for ($i = 0; $i < $len; $i++) {
            $av = $a[$i] ?? 0;
            $bv = $b[$i] ?? 0;
            if ($av === $bv) {
                continue;
            }

            return $av <=> $bv;
        }

        return 0;
    }

    /**
     * True when installed is older than target (version first, then build).
     */
    public static function isOlderThan(
        string $installedVersion,
        int $installedBuild,
        string $targetVersion,
        int $targetBuild,
    ): bool {
        $cmp = self::compareVersions($installedVersion, $targetVersion);
        if ($cmp < 0) {
            return true;
        }
        if ($cmp > 0) {
            return false;
        }

        return $installedBuild < $targetBuild;
    }

    /**
     * @return list<int>
     */
    public static function parseVersion(string $version): array
    {
        $clean = strtolower(trim($version));
        $clean = preg_replace('/[^0-9.]+/', '.', $clean) ?? '';
        $parts = array_values(array_filter(explode('.', $clean), static fn ($p) => $p !== ''));

        if ($parts === []) {
            return [0];
        }

        return array_map(static fn ($p) => (int) $p, $parts);
    }
}
