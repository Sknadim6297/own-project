<?php

namespace App\Support\Nutrition;

use App\Models\NutritionFood;

/**
 * Separates nutrition review levels, licensing clearance, data quality, and publication.
 *
 * Review levels (verification_status):
 * - unverified: imported / unreviewed
 * - needs_verification: flagged for professional or deeper review
 * - source_approved: admin source-reviewed and approved as source-reported / estimated data
 * - verified: professionally verified nutrition data
 * - rejected: not publishable
 *
 * Source approval must never be presented as professional verification.
 */
class NutritionPublicationRules
{
    public const LICENSING_CLEARED = 'cleared';

    public const LICENSING_ATTRIBUTION = 'attribution_required';

    public const LICENSING_PERMISSION = 'permission_required';

    public const LICENSING_UNKNOWN = 'unknown';

    /**
     * Catalogue types the client workbook treats as practical source-reported data
     * that may be source-approved without being professionally verified.
     * IFCT/INDB still require separate licensing clearance before publish.
     *
     * @return list<string>
     */
    public function sourceApprovableCatalogueTypes(): array
    {
        return [
            'packaged_off',
            'brand_checked',
            'common_food',
            'complete_plate',
            'home_dish',
            'raw_ifct_full',
            'raw_household',
        ];
    }

    public function isProfessionallyVerified(NutritionFood $food): bool
    {
        return $food->verification_status === 'verified';
    }

    public function isSourceApproved(NutritionFood $food): bool
    {
        return $food->verification_status === 'source_approved';
    }

    /**
     * Statuses that may be published when licensing + data quality + flags allow.
     */
    public function hasPublishableReviewLevel(NutritionFood $food): bool
    {
        return in_array($food->verification_status, ['source_approved', 'verified'], true);
    }

    /**
     * @return array{status: string, label: string, blocks_publish: bool}
     */
    public function licensingState(NutritionFood $food): array
    {
        $license = mb_strtoupper(trim((string) ($food->source_license ?? '')));
        $source = mb_strtolower(trim((string) ($food->source_name ?? '').' '.($food->source_attribution ?? '')));

        $needsPermission = str_contains($license, 'IFCT')
            || str_contains($license, 'INDB')
            || str_contains($source, 'ifct')
            || str_contains($source, 'indb')
            || $food->catalogue_type === 'raw_ifct_full'
            || $food->catalogue_type === 'home_dish';

        if ($needsPermission) {
            if ($this->hasLicensingClearanceEvent($food)) {
                return [
                    'status' => self::LICENSING_CLEARED,
                    'label' => 'Licensing cleared (audit recorded)',
                    'blocks_publish' => false,
                ];
            }

            return [
                'status' => self::LICENSING_PERMISSION,
                'label' => 'Written permission / credit required (IFCT / INDB)',
                'blocks_publish' => true,
            ];
        }

        if (str_contains($license, 'ODBL') || $food->catalogue_type === 'packaged_off') {
            return [
                'status' => self::LICENSING_ATTRIBUTION,
                'label' => 'ODbL — attribution required (Open Food Facts)',
                'blocks_publish' => false,
            ];
        }

        // Client-composed / label-checked workbook rows without IFCT/INDB markers.
        if (in_array($food->catalogue_type, ['brand_checked', 'complete_plate', 'common_food'], true)) {
            return [
                'status' => self::LICENSING_ATTRIBUTION,
                'label' => 'Client source-reported — attribution / estimate disclaimer required',
                'blocks_publish' => false,
            ];
        }

        if ($food->catalogue_type === 'raw_household' && filled($food->source_name)) {
            return [
                'status' => self::LICENSING_ATTRIBUTION,
                'label' => 'Household / workbook source — confirm attribution before publish',
                'blocks_publish' => false,
            ];
        }

        return [
            'status' => self::LICENSING_UNKNOWN,
            'label' => 'License not classified — confirm before publish',
            'blocks_publish' => true,
        ];
    }

    /**
     * Automated data checks for source approval / publication readiness.
     * These are not professional nutrition verification.
     *
     * @return array{ok: bool, reasons: list<string>}
     */
    public function dataQualityState(NutritionFood $food): array
    {
        $reasons = [];

        if (! filled($food->name)) {
            $reasons[] = 'Name is missing.';
        }

        if (! filled($food->source_name) && ! filled($food->source_attribution) && ! filled($food->source_license)) {
            $reasons[] = 'Source provenance is missing.';
        }

        $kcal = $food->calories_kcal !== null ? (float) $food->calories_kcal : null;
        $protein = $food->protein_g !== null ? (float) $food->protein_g : null;
        $carbs = $food->carbs_g !== null ? (float) $food->carbs_g : null;
        $fat = $food->fat_g !== null ? (float) $food->fat_g : null;

        foreach (['calories_kcal' => $kcal, 'protein_g' => $protein, 'carbs_g' => $carbs, 'fat_g' => $fat] as $field => $value) {
            if ($value === null) {
                $reasons[] = "Required nutrient {$field} is missing.";
            } elseif (! is_finite($value) || $value < 0) {
                $reasons[] = "Nutrient {$field} is not a valid non-negative number.";
            }
        }

        if ($kcal !== null && ($kcal <= 0 || $kcal > 900)) {
            $reasons[] = 'Calories per reference basis must be greater than 0 and at most 900.';
        }

        if ($protein !== null && $carbs !== null && $fat !== null) {
            $macroSum = $protein + $carbs + $fat;
            if ($macroSum > 101) {
                $reasons[] = 'Protein + carbs + fat exceed 101 g per reference basis.';
            }
            if ($kcal !== null && $macroSum > 0) {
                $expected = (4 * $protein) + (4 * $carbs) + (9 * $fat);
                if ($expected > 0) {
                    $delta = abs($kcal - $expected) / $expected;
                    if ($delta > 0.25) {
                        $reasons[] = 'Energy does not match 4P+4C+9F within 25%.';
                    }
                }
            }
        }

        $hasServing = $food->relationLoaded('servings')
            ? $food->servings->isNotEmpty()
            : $food->servings()->exists();

        if (! $hasServing && $food->reference_basis !== 'per_100g' && $food->reference_basis !== 'per_100ml') {
            $reasons[] = 'No serving measurement and reference basis is not per 100 g/ml.';
        }

        if ($food->relationLoaded('servings')) {
            foreach ($food->servings as $serving) {
                $qty = $serving->quantity !== null ? (float) $serving->quantity : null;
                if ($qty !== null && (! is_finite($qty) || $qty <= 0)) {
                    $reasons[] = 'Serving quantity must be a positive number.';
                    break;
                }
            }
        }

        if ($food->catalogue_type === 'complete_plate' && $food->relationLoaded('plateComponents')) {
            $unresolved = $food->plateComponents->whereNull('component_food_id')->count();
            if ($unresolved > 0) {
                $reasons[] = $unresolved.' plate component reference(s) are unresolved.';
            }
        }

        return [
            'ok' => $reasons === [],
            'reasons' => $reasons,
        ];
    }

    /**
     * Eligibility to mark a row source-approved (not professionally verified).
     *
     * @return array{eligible: bool, reasons: list<string>}
     */
    public function sourceApprovalEligibility(NutritionFood $food): array
    {
        $reasons = [];

        if ($food->verification_status === 'rejected') {
            $reasons[] = 'Rejected foods cannot be source-approved.';
        }
        if ($food->verification_status === 'verified') {
            $reasons[] = 'Already professionally verified — leave verification status unchanged.';
        }
        if ($food->verification_status === 'source_approved') {
            $reasons[] = 'Already source-approved.';
        }
        if ($food->is_flagged) {
            $reasons[] = 'Food is flagged for review'.($food->flag_reason ? ': '.$food->flag_reason : '.');
        }
        if ($food->requires_deep_fry_review) {
            $reasons[] = 'Deep-fried estimate requires nutritionist review before source approval.';
        }
        if ($food->verification_status === 'needs_verification') {
            $reasons[] = 'Marked needs verification — resolve the nutrition review flag first.';
        }
        if (! in_array((string) $food->catalogue_type, $this->sourceApprovableCatalogueTypes(), true)) {
            $reasons[] = 'Catalogue type is not eligible for source approval.';
        }

        $quality = $this->dataQualityState($food);
        if (! $quality['ok']) {
            $reasons = array_merge($reasons, $quality['reasons']);
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
            'already_done' => in_array($food->verification_status, ['source_approved', 'verified'], true),
        ];
    }

    /**
     * @return array{
     *     eligible: bool,
     *     reasons: list<string>,
     *     review_ok: bool,
     *     verification_ok: bool,
     *     professionally_verified: bool,
     *     source_approved: bool,
     *     licensing_ok: bool,
     *     nutrition_review_ok: bool,
     *     data_quality_ok: bool,
     *     rejected: bool
     * }
     */
    public function publishEligibility(NutritionFood $food): array
    {
        $reasons = [];
        $rejected = $food->verification_status === 'rejected';
        $professionallyVerified = $this->isProfessionallyVerified($food);
        $sourceApproved = $this->isSourceApproved($food);
        $reviewOk = $this->hasPublishableReviewLevel($food);

        if ($rejected) {
            $reasons[] = 'Rejected foods cannot be published.';
        } elseif (! $reviewOk) {
            $reasons[] = 'Food must be source-approved or professionally verified before publication.';
        }

        $licensing = $this->licensingState($food);
        $licensingOk = ! $licensing['blocks_publish'];
        if (! $licensingOk) {
            $reasons[] = $licensing['label'];
        }

        $nutritionReviewOk = ! $food->is_flagged && ! $food->requires_deep_fry_review;
        if ($food->is_flagged) {
            $reasons[] = 'Food is flagged for review'.($food->flag_reason ? ': '.$food->flag_reason : '.');
        }
        if ($food->requires_deep_fry_review) {
            $reasons[] = 'Deep-fried estimate requires nutritionist review.';
        }

        $quality = $this->dataQualityState($food);
        if (! $quality['ok']) {
            $reasons = array_merge($reasons, $quality['reasons']);
        }

        return [
            'eligible' => $reviewOk && $licensingOk && $nutritionReviewOk && $quality['ok'] && ! $rejected,
            'reasons' => $reasons,
            'review_ok' => $reviewOk,
            // Backward-compatible alias: publishable review level (source-approved OR verified).
            'verification_ok' => $reviewOk,
            'professionally_verified' => $professionallyVerified,
            'source_approved' => $sourceApproved,
            'licensing_ok' => $licensingOk,
            'nutrition_review_ok' => $nutritionReviewOk,
            'data_quality_ok' => $quality['ok'],
            'rejected' => $rejected,
        ];
    }

    /**
     * Customer-facing attribution + estimate disclaimer (concise; no UI redesign).
     *
     * @return array{attribution_line: string|null, nutrition_disclaimer: string|null, review_level_label: string}
     */
    public function customerSourcePresentation(NutritionFood $food): array
    {
        $bits = [];
        $license = mb_strtoupper(trim((string) ($food->source_license ?? '')));

        if ($food->catalogue_type === 'packaged_off' || str_contains($license, 'ODBL')) {
            $bits[] = 'Data: Open Food Facts, ODbL';
        } elseif (filled($food->source_attribution)) {
            $bits[] = (string) $food->source_attribution;
        } elseif (filled($food->source_name)) {
            $bits[] = (string) $food->source_name;
        }

        $disclaimer = null;
        if ($food->catalogue_type === 'packaged_off' || str_contains($license, 'ODBL')) {
            $disclaimer = 'Label values may vary — check your pack.';
        } elseif ($this->isSourceApproved($food) && ! $this->isProfessionallyVerified($food)) {
            $disclaimer = 'Source-reported estimate; preparation and serving size vary.';
        } elseif ($this->isProfessionallyVerified($food)) {
            $disclaimer = 'Professionally verified reference values; preparation can still vary.';
        } else {
            $disclaimer = 'Nutritional values are estimates and can vary with preparation.';
        }

        $reviewLabel = match ($food->verification_status) {
            'verified' => 'Professionally verified',
            'source_approved' => 'Source-approved estimate',
            'needs_verification' => 'Needs verification',
            'rejected' => 'Rejected',
            default => 'Imported / unreviewed',
        };

        return [
            'attribution_line' => $bits === [] ? null : implode(' · ', $bits),
            'nutrition_disclaimer' => $disclaimer,
            'review_level_label' => $reviewLabel,
        ];
    }

    private function hasLicensingClearanceEvent(NutritionFood $food): bool
    {
        if ($food->relationLoaded('reviewEvents')) {
            return $food->reviewEvents->contains(
                fn ($event) => ($event->action ?? '') === 'clear_licensing'
            );
        }

        return $food->reviewEvents()
            ->where('action', 'clear_licensing')
            ->exists();
    }
}
