<?php

namespace App\Support\Nutrition;

use App\Models\NutritionMealEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Publication-aware catalogue visibility with an explicit local draft preview gate.
 */
class NutritionCatalogueAccess
{
    public function previewConfigured(): bool
    {
        if (app()->environment('production')) {
            return false;
        }

        return (bool) config('yuktione.nutrition.catalogue_preview.enabled', false);
    }

    public function canPreviewDrafts(?User $user): bool
    {
        if (! $this->previewConfigured() || ! $user) {
            return false;
        }

        // Explicit developer allow-list is required — never open drafts to every customer.
        $allowedIds = config('yuktione.nutrition.catalogue_preview.allowed_user_ids', []);
        if (! is_array($allowedIds) || $allowedIds === []) {
            return false;
        }

        return in_array((int) $user->id, array_map('intval', $allowedIds), true);
    }

    /**
     * Public users: published + not rejected.
     * Authorized local preview users: also unpublished drafts (still not rejected).
     */
    public function scopeAccessible(Builder $query, ?User $user): Builder
    {
        $query->where('verification_status', '!=', 'rejected');

        if ($this->canPreviewDrafts($user)) {
            return $query;
        }

        return $query->where('is_published', true);
    }

    public function foodIsAccessible($food, ?User $user): bool
    {
        if (! $food || $food->verification_status === 'rejected') {
            return false;
        }
        if ($food->is_published) {
            return true;
        }

        return $this->canPreviewDrafts($user);
    }

    /**
     * Allow an authenticated owner to reopen a food they already logged,
     * even if the catalogue row is later unpublished. Does not expose the food in search.
     */
    public function foodIsReadableForUser($food, ?User $user): bool
    {
        if ($this->foodIsAccessible($food, $user)) {
            return true;
        }
        if (! $food || ! $user || $food->verification_status === 'rejected') {
            return false;
        }

        return NutritionMealEntry::query()
            ->where('user_id', (int) $user->id)
            ->where('nutrition_food_id', (int) $food->id)
            ->exists();
    }
}
