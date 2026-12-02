<?php

namespace App\Support;

/**
 * Normalize legacy public copy to the current YuktiOne brand.
 */
final class BrandCopy
{
    public static function publicText(?string $text): string
    {
        $brand = (string) config('yuktione.name', 'YuktiOne');
        $value = (string) $text;

        $value = str_ireplace('tazen.in', 'yuktione.in', $value);

        return str_ireplace(['Tazen', 'Yuktione', 'YuktiOne'], $brand, $value);
    }
}
