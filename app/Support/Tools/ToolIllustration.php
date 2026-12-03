<?php

namespace App\Support\Tools;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Presentation-only: maps a tool (slug / icon key) to its 3D illustration file.
 * Shared by the /tools catalogue cards and the home "Try Our Tools" strip so both show the same art.
 * Optional per-tool card_image overrides the default mapping when the value is eligible.
 */
class ToolIllustration
{
    public const DIRECTORY = 'frontend/assets/img/tools-illustrations/';

    public const MEDIA_DIRECTORY = 'tool-card-images';

    public const BROWSE_VALUE = '__browse__';

    /**
     * Distinct illustration filenames currently used by public tool cards.
     *
     * @var list<string>
     */
    private const CATALOG_FILES = [
        'daily-mood-3d.webp',
        'career-interest-3d.webp',
        'bmi-bmr-3d.webp',
        'tarot-reflection-3d.webp',
        'monthly-money-3d.webp',
        'parenting-stress-3d.webp',
        'mindfulness-calm-3d.webp',
        'digital-journal-3d.webp',
    ];

    /**
     * @return string|null Filename inside DIRECTORY, or null when no illustration exists for the tool.
     */
    public static function for(string $slug, string $icon): ?string
    {
        return match (true) {
            $slug === 'daily-mood-check-in', $icon === 'mood' => 'daily-mood-3d.webp',
            $slug === 'career-interest-test', $icon === 'career' => 'career-interest-3d.webp',
            $slug === 'bmi-bmr-calculator', $icon === 'bmi' => 'bmi-bmr-3d.webp',
            $slug === 'tarot-reflection', $icon === 'tarot' => 'tarot-reflection-3d.webp',
            $slug === 'monthly-money-planner' => 'monthly-money-3d.webp',
            $slug === 'parenting-stress-check' => 'parenting-stress-3d.webp',
            $slug === 'daily-mindfulness-calm' => 'mindfulness-calm-3d.webp',
            $slug === 'digital-journal', $icon === 'journal' => 'digital-journal-3d.webp',
            $icon === 'finance', $icon === 'coins', $icon === 'goal' => 'monthly-money-3d.webp',
            $icon === 'parenting', $icon === 'family' => 'parenting-stress-3d.webp',
            $icon === 'lotus', $icon === 'gratitude' => 'mindfulness-calm-3d.webp',
            $icon === 'skills' => 'career-interest-3d.webp',
            $icon === 'weight', $icon === 'nutrition', $icon === 'water' => 'bmi-bmr-3d.webp',
            default => null,
        };
    }

    /**
     * Public URL for the card image, or null when the card should use the SVG icon fallback.
     */
    public static function resolveSrc(?string $cardImage, string $slug, string $icon): ?string
    {
        if (filled($cardImage) && self::isEligible((string) $cardImage)) {
            return self::publicUrl((string) $cardImage);
        }

        $file = self::for($slug, $icon);

        return $file ? self::rootUrl(self::DIRECTORY.$file) : null;
    }

    /**
     * Dropdown / JSON options for the admin Tool Card Image field.
     *
     * @return list<array{value: string, label: string, url: string, group: string}>
     */
    public static function adminOptions(?string $selected = null, string $slug = '', string $icon = ''): array
    {
        $options = [];
        $seen = [];

        $defaultUrl = self::resolveSrc(null, $slug, $icon);
        $options[] = [
            'value' => '',
            'label' => 'Use current default image',
            'url' => $defaultUrl ?? '',
            'group' => 'default',
            'removable' => false,
        ];
        $seen[''] = true;

        foreach (self::CATALOG_FILES as $file) {
            $path = public_path(self::DIRECTORY.$file);
            if (! is_file($path)) {
                continue;
            }
            $value = self::staticValue($file);
            if (isset($seen[$value])) {
                continue;
            }
            $seen[$value] = true;
            $options[] = [
                'value' => $value,
                'label' => self::readableName($file),
                'url' => self::rootUrl(self::DIRECTORY.$file),
                'group' => 'catalog',
                'removable' => true,
            ];
        }

        foreach (self::mediaFiles() as $file) {
            $value = self::mediaValue($file);
            if (isset($seen[$value])) {
                continue;
            }
            $seen[$value] = true;
            $options[] = [
                'value' => $value,
                'label' => self::readableName($file),
                'url' => self::publicUrl($value) ?? '',
                'group' => 'media',
                'removable' => true,
            ];
        }

        if (filled($selected) && ! isset($seen[$selected]) && self::isEligible($selected)) {
            $options[] = [
                'value' => $selected,
                'label' => self::readableName(basename(str_replace('\\', '/', $selected))),
                'url' => self::publicUrl($selected) ?? '',
                'group' => 'selected',
                'removable' => self::isMediaValue($selected),
            ];
        }

        $options[] = [
            'value' => self::BROWSE_VALUE,
            'label' => 'Browse / Upload in File Manager…',
            'url' => '',
            'group' => 'browse',
            'removable' => false,
        ];

        return $options;
    }

    public static function isEligible(string $value): bool
    {
        $value = trim($value);
        if ($value === '' || $value === self::BROWSE_VALUE) {
            return false;
        }

        if (str_contains($value, '..') || str_contains($value, "\0")) {
            return false;
        }

        if (self::isStaticValue($value)) {
            $file = self::staticFilename($value);

            return $file !== null && is_file(public_path(self::DIRECTORY.$file));
        }

        if (self::isMediaValue($value)) {
            $file = self::mediaFilename($value);

            return $file !== null && Storage::disk('public')->exists(self::MEDIA_DIRECTORY.'/'.$file);
        }

        return false;
    }

    public static function publicUrl(string $value): ?string
    {
        if (self::isStaticValue($value)) {
            $file = self::staticFilename($value);

            return $file ? self::rootUrl(self::DIRECTORY.$file) : null;
        }

        if (self::isMediaValue($value)) {
            $file = self::mediaFilename($value);

            return $file ? self::rootUrl('storage/'.self::MEDIA_DIRECTORY.'/'.$file) : null;
        }

        return null;
    }

    /**
     * Host-relative URL so admin preview works on 127.0.0.1 even when APP_URL is localhost.
     */
    public static function rootUrl(string $path): string
    {
        return '/'.ltrim(str_replace('\\', '/', $path), '/');
    }

    public static function staticValue(string $filename): string
    {
        return 'static:'.ltrim(str_replace('\\', '/', $filename), '/');
    }

    public static function mediaValue(string $filename): string
    {
        return 'media:'.ltrim(str_replace('\\', '/', $filename), '/');
    }

    /**
     * @return list<string>
     */
    public static function mediaFiles(): array
    {
        if (! Storage::disk('public')->exists(self::MEDIA_DIRECTORY)) {
            Storage::disk('public')->makeDirectory(self::MEDIA_DIRECTORY);
        }

        $files = Storage::disk('public')->files(self::MEDIA_DIRECTORY);
        $names = [];
        foreach ($files as $path) {
            $name = basename($path);
            if (self::isImageFilename($name)) {
                $names[] = $name;
            }
        }

        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    public static function ensureMediaDirectory(): void
    {
        if (! Storage::disk('public')->exists(self::MEDIA_DIRECTORY)) {
            Storage::disk('public')->makeDirectory(self::MEDIA_DIRECTORY);
        }
    }

    /**
     * Keep the original file name when possible; append -2, -3… if that name already exists.
     */
    public static function uniqueMediaFilename(string $originalName): string
    {
        self::ensureMediaDirectory();

        $base = Str::slug(pathinfo($originalName, PATHINFO_FILENAME));
        $base = $base !== '' ? $base : 'tool-card';
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'webp');
        if (! preg_match('/^(jpe?g|png|gif|webp)$/', $ext)) {
            $ext = 'webp';
        }

        $candidate = $base.'.'.$ext;
        if (! Storage::disk('public')->exists(self::MEDIA_DIRECTORY.'/'.$candidate)) {
            return $candidate;
        }

        $n = 2;
        while (Storage::disk('public')->exists(self::MEDIA_DIRECTORY.'/'.$base.'-'.$n.'.'.$ext)) {
            $n++;
        }

        return $base.'-'.$n.'.'.$ext;
    }

    /**
     * Delete an uploaded media card image. Built-in catalog (static:) files are never deleted.
     */
    public static function deleteMediaValue(string $value): bool
    {
        $value = trim($value);
        if (! self::isMediaValue($value)) {
            return false;
        }

        $file = self::mediaFilename($value);
        if ($file === null) {
            return false;
        }

        $path = self::MEDIA_DIRECTORY.'/'.$file;
        if (! Storage::disk('public')->exists($path)) {
            return false;
        }

        return (bool) Storage::disk('public')->delete($path);
    }

    public static function readableName(string $filename): string
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);

        return Str::of($base)->replace(['-', '_'], ' ')->title()->toString();
    }

    private static function isStaticValue(string $value): bool
    {
        return str_starts_with($value, 'static:');
    }

    private static function isMediaValue(string $value): bool
    {
        return str_starts_with($value, 'media:');
    }

    private static function staticFilename(string $value): ?string
    {
        $file = basename(substr($value, strlen('static:')));

        return self::isImageFilename($file) ? $file : null;
    }

    private static function mediaFilename(string $value): ?string
    {
        $file = basename(substr($value, strlen('media:')));

        return self::isImageFilename($file) ? $file : null;
    }

    private static function isImageFilename(string $filename): bool
    {
        if ($filename === '' || $filename !== basename($filename)) {
            return false;
        }

        return (bool) preg_match('/^[A-Za-z0-9._-]+\.(jpe?g|png|gif|webp)$/i', $filename);
    }
}
