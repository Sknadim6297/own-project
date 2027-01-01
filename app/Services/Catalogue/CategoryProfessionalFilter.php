<?php

namespace App\Services\Catalogue;

use App\Services\CategoryCatalog;
use App\Services\ExploreCatalog;
use App\Services\ExpertCategoryRegistry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Centralized expert filtering for catalogue hubs, subcategories, and specializations.
 * Used by website browse, category detail, mobile API, and admin list constraints.
 */
class CategoryProfessionalFilter
{
    public function __construct(
        private readonly ExpertCategoryRegistry $registry,
        private readonly CategoryCatalog $catalog,
        private readonly ExploreCatalog $explore,
    ) {}

    public function applyCategory(Builder $query, string $categorySlug): void
    {
        $this->explore->constrainExpertsToCategory($query, $categorySlug);
    }

    /**
     * Exact subcategory match within the parent hub only (pivot table; no tag fallback).
     */
    public function applySubcategory(Builder $query, string $hubSlug, string $subSlug): void
    {
        $sub = $this->catalog->subServiceInHub($hubSlug, $subSlug);
        if (! $sub) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas(
            'professionalServices.subServices',
            fn (Builder $pivot) => $pivot->where('sub_services.id', (int) $sub->id)
        );
    }

    /**
     * Profile specialization slug (exact variants). Optionally scoped to a hub when both filters are set.
     */
    public function applySpecialization(Builder $query, string $specializationSlug, ?string $hubSlug = null): void
    {
        if ($hubSlug !== null && $hubSlug !== '') {
            $this->applyCategory($query, $hubSlug);
        }

        $this->explore->constrainExpertsToSpecialization($query, $specializationSlug);
    }
}