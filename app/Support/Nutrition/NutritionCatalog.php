<?php

namespace App\Support\Nutrition;

class NutritionCatalog
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const MEAL_TYPES = [
        'breakfast' => 'Breakfast',
        'lunch' => 'Lunch',
        'snacks' => 'Snacks',
        'dinner' => 'Dinner',
    ];

    public const SEXES = [
        'f' => 'Woman',
        'm' => 'Man',
    ];

    /** Four activity levels from the latest client HTML (ACT multipliers). */
    public const ACTIVITY_LEVELS = [
        'sitting' => ['label' => 'Mostly sitting', 'multiplier' => 1.2, 'index' => 0],
        'light' => ['label' => 'Light activity', 'multiplier' => 1.375, 'index' => 1],
        'active' => ['label' => 'Active', 'multiplier' => 1.55, 'index' => 2],
        'very_active' => ['label' => 'Very active', 'multiplier' => 1.725, 'index' => 3],
    ];

    public const TARGET_MODES = [
        'recommended' => 'Recommended target',
        'custom' => 'Own calorie target',
    ];

    public const PREPARATION_STATES = [
        'raw' => 'Raw',
        'cooked' => 'Cooked',
        'packaged' => 'Packaged',
        'unknown' => 'Unspecified',
    ];

    /**
     * Catalogue types aligned to the Food Master List / Plates worksheets.
     * Keys are stable storage values; labels are human-readable.
     */
    public const CATALOGUE_TYPES = [
        'packaged_off' => 'Packaged OFF',
        'home_dish' => 'Home dish',
        'raw_ifct_full' => 'Raw IFCT full',
        'raw_household' => 'Raw household',
        'brand_checked' => 'Brand checked',
        'common_food' => 'Common foods',
        'complete_plate' => 'Complete plates',
    ];

    /** Map exact Excel "Type" cell values to catalogue_type keys. */
    public const EXCEL_TYPE_MAP = [
        'Packaged (Open Food Facts)' => 'packaged_off',
        'Home dish' => 'home_dish',
        'Raw food (full IFCT list)' => 'raw_ifct_full',
        'Raw food' => 'raw_household',
        'Brand (label-checked)' => 'brand_checked',
        'Common food' => 'common_food',
        'Plate' => 'complete_plate',
    ];

    public const REFERENCE_BASES = [
        'per_100g' => 'Per 100 g',
        'per_100ml' => 'Per 100 ml',
        'per_serving' => 'Per defined serving',
    ];

    public const EQUIVALENT_UNITS = [
        'g' => 'Grams',
        'ml' => 'Millilitres',
    ];

    public const VERIFICATION_STATUSES = [
        'unverified' => 'Imported / unreviewed',
        'needs_verification' => 'Needs verification',
        'source_approved' => 'Source-approved (not professionally verified)',
        'verified' => 'Professionally verified',
        'rejected' => 'Rejected',
    ];

    public const NUTRIENT_COMPLETENESS = [
        'incomplete' => 'Incomplete',
        'macros_present' => 'Macros present',
        'complete' => 'Complete (as supplied)',
    ];

    /** Latest client HTML shows eight frequent foods. */
    public const FREQUENT_FOODS_LIMIT = 8;

    public const MASTER_WORKBOOK = [
        'key' => 'food_master_2026',
        'filename' => 'YuktiOne Food Master List for Developer.xlsx',
        'label' => 'YuktiOne Food Master List for Developer',
        'expected_foods' => 10853,
        'expected_measures' => 16769,
        'expected_plates' => 35,
        'expected_meal_ideas' => 249,
    ];

    public const IMPORT_SOURCES = [
        '350' => [
            'key' => '350',
            'filename' => 'YuktiOne_350_Indian_Food_Masterlist.xlsx',
            'label' => '350 Indian Food Masterlist',
            'nutrients_expected' => false,
        ],
        '700' => [
            'key' => '700',
            'filename' => 'YuktiOne_700_Food_Database_Populated.xlsx',
            'label' => '700 Food Database Populated',
            'nutrients_expected' => true,
        ],
        'food_master_2026' => [
            'key' => 'food_master_2026',
            'filename' => 'YuktiOne Food Master List for Developer.xlsx',
            'label' => 'YuktiOne Food Master List for Developer',
            'nutrients_expected' => true,
        ],
    ];

    public const IMPORT_PATH = 'nutrition/imports';

    /** Units that map 1:1 to grams when used as mass. */
    public const MASS_UNITS = ['g', 'gram', 'grams'];

    /** Units that map 1:1 to millilitres when used as volume. No density assumed. */
    public const VOLUME_UNITS = ['ml', 'millilitre', 'millilitres', 'milliliter', 'milliliters'];

    public static function importAbsolutePath(string $sourceKey): string
    {
        $meta = self::IMPORT_SOURCES[$sourceKey] ?? null;
        if (! $meta) {
            throw new \InvalidArgumentException('Unknown nutrition import source key.');
        }

        if ($sourceKey === 'food_master_2026') {
            return self::masterWorkbookPath();
        }

        return storage_path('app/'.self::IMPORT_PATH.'/'.$meta['filename']);
    }

    /**
     * Latest client Food Master workbook (source of truth — not a duplicate copy).
     */
    public static function masterWorkbookPath(): string
    {
        return base_path('html/'.self::MASTER_WORKBOOK['filename']);
    }

    public static function trackerHtmlPath(): string
    {
        return base_path('html/YuktiOne Calorie and Nutrition Tracker.html');
    }

    /**
     * @return list<string> Absolute paths to missing approved workbook files.
     */
    public static function missingImportWorkbooks(): array
    {
        $missing = [];
        foreach (self::IMPORT_SOURCES as $key => $meta) {
            $path = self::importAbsolutePath($key);
            if (! is_file($path)) {
                $missing[] = $path;
            }
        }

        return $missing;
    }

    public static function mealTypeFromWorkbook(string $label): ?string
    {
        $normalized = strtolower(trim($label));

        return match ($normalized) {
            'breakfast' => 'breakfast',
            'lunch' => 'lunch',
            'snacks', 'snack' => 'snacks',
            'dinner' => 'dinner',
            default => null,
        };
    }
}
