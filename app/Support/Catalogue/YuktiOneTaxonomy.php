<?php

namespace App\Support\Catalogue;

/**
 * User-facing taxonomy labels (9 categories · 45 subcategories catalogue).
 * Database table names (`services`, `sub_services`) are unchanged.
 */
final class YuktiOneTaxonomy
{
    public const CATEGORY_SINGULAR = 'Category';

    public const CATEGORY_PLURAL = 'Categories';

    public const SUBCATEGORY_SINGULAR = 'Subcategory';

    public const SUBCATEGORY_PLURAL = 'Subcategories';

    /** @deprecated UI copy only — replaces legacy “Service” hub label where it means catalogue category. */
    public const LEGACY_SERVICE_LABEL = 'Category';

    /** @deprecated UI copy only — replaces legacy “Sub Service” where it means catalogue subcategory. */
    public const LEGACY_SUB_SERVICE_LABEL = 'Subcategory';

    public static function categoryLabel(): string
    {
        return self::CATEGORY_SINGULAR;
    }

    public static function categoriesLabel(): string
    {
        return self::CATEGORY_PLURAL;
    }

    public static function subcategoryLabel(): string
    {
        return self::SUBCATEGORY_SINGULAR;
    }

    public static function subcategoriesLabel(): string
    {
        return self::SUBCATEGORY_PLURAL;
    }
}