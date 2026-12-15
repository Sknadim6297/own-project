<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionFood extends Model
{
    protected $table = 'nutrition_foods';

    protected $fillable = [
        'client_food_id',
        'nutrition_food_category_id',
        'name',
        'normalized_name',
        'brand',
        'variant',
        'description',
        'alternative_names',
        'catalogue_type',
        'food_group',
        'preparation_state',
        'reference_basis',
        'calories_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'fibre_g',
        'is_vegetarian',
        'sugar_g',
        'sodium_mg',
        'saturated_fat_g',
        'source_name',
        'source_url',
        'notes',
        'source_attribution',
        'source_license',
        'verification_status',
        'nutrient_completeness',
        'is_flagged',
        'flag_reason',
        'requires_deep_fry_review',
        'plate_composition_text',
        'source_verified_at',
        'is_published',
        'import_batch',
        'import_row_ref',
        'import_identity',
        'nutrition_import_batch_id',
    ];

    protected $casts = [
        'calories_kcal' => 'decimal:4',
        'protein_g' => 'decimal:4',
        'carbs_g' => 'decimal:4',
        'fat_g' => 'decimal:4',
        'fibre_g' => 'decimal:4',
        'sugar_g' => 'decimal:4',
        'sodium_mg' => 'decimal:4',
        'saturated_fat_g' => 'decimal:4',
        'alternative_names' => 'array',
        // is_vegetarian intentionally uncast so null (unknown) stays distinct from false.
        'is_flagged' => 'boolean',
        'requires_deep_fry_review' => 'boolean',
        'is_published' => 'boolean',
        'source_verified_at' => 'datetime',
    ];

    /**
     * @return list<string>
     */
    public function alternativeNameList(): array
    {
        $names = $this->alternative_names;
        if (! is_array($names)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($name) => is_string($name) ? trim($name) : '',
            $names
        )));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(NutritionFoodCategory::class, 'nutrition_food_category_id');
    }

    public function servings(): HasMany
    {
        return $this->hasMany(NutritionFoodServing::class);
    }

    public function plateComponents(): HasMany
    {
        return $this->hasMany(NutritionPlateComponent::class, 'plate_food_id');
    }

    public function sideOptions(): HasMany
    {
        return $this->hasMany(NutritionFoodSideOption::class, 'nutrition_food_id');
    }

    public function mealIdeas(): HasMany
    {
        return $this->hasMany(NutritionMealIdea::class, 'nutrition_food_id');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(NutritionImportBatch::class, 'nutrition_import_batch_id');
    }

    public function reviewEvents(): HasMany
    {
        return $this->hasMany(NutritionFoodReviewEvent::class);
    }

    public function duplicateReviews(): HasMany
    {
        return $this->hasMany(NutritionDuplicateReview::class);
    }

    public function scopeCatalogueVisible(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where('verification_status', '!=', 'rejected');
    }

    public function scopeOfCatalogueType(Builder $query, string $type): Builder
    {
        return $query->where('catalogue_type', $type);
    }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified';
    }

    public function isCompletePlate(): bool
    {
        return $this->catalogue_type === 'complete_plate';
    }
}
