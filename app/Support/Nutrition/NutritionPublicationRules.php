<?php

namespace App\Support\Nutrition;

use App\Models\NutritionFood;

/**
 * Separates nutrition verification, licensing clearance, and publication eligibility.
 * Does not invent verification — only classifies publish readiness from stored fields + audit events.
 */
class NutritionPublicationRules
{
    public const LICENSING_CLEARED = 'cleared';

    public const LICENSING_ATTRIBUTION = 'attribution_required';

    public const LICENSING_PERMISSION = 'permission_required';

    public const LICENSING_UNKNOWN = 'unknown';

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
                'label' => 'ODbL — attribution required',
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
     * @return array{
     *     eligible: bool,
     *     reasons: list<string>,
     *     verification_ok: bool,
     *     licensing_ok: bool,
     *     nutrition_review_ok: bool,
     *     rejected: bool
     * }
     */
    public function publishEligibility(NutritionFood $food): array
    {
        $reasons = [];
        $rejected = $food->verification_status === 'rejected';
        $verificationOk = $food->verification_status === 'verified';
        if ($rejected) {
            $reasons[] = 'Rejected foods cannot be published.';
        } elseif (! $verificationOk) {
            $reasons[] = 'Nutrition verification is not complete (must be Verified).';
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

        return [
            'eligible' => $verificationOk && $licensingOk && $nutritionReviewOk && ! $rejected,
            'reasons' => $reasons,
            'verification_ok' => $verificationOk,
            'licensing_ok' => $licensingOk,
            'nutrition_review_ok' => $nutritionReviewOk,
            'rejected' => $rejected,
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
