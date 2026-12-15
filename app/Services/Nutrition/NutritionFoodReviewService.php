<?php

namespace App\Services\Nutrition;

use App\Models\NutritionFood;
use App\Models\NutritionFoodReviewEvent;
use App\Support\Nutrition\NutritionPublicationRules;
use InvalidArgumentException;

class NutritionFoodReviewService
{
    public function transition(
        NutritionFood $food,
        string $action,
        ?int $adminId,
        ?string $sourceBasis,
        ?string $notes,
        ?string $toStatus = null,
        ?bool $publish = null
    ): NutritionFood {
        $fromStatus = $food->verification_status;
        $fromPublished = (bool) $food->is_published;
        $rules = app(NutritionPublicationRules::class);

        if ($action === 'verify') {
            if (! filled($sourceBasis)) {
                throw new InvalidArgumentException('Professional verification requires an identifiable source basis.');
            }
            if (! filled($notes)) {
                throw new InvalidArgumentException('Professional verification requires review notes.');
            }
            $food->verification_status = 'verified';
            $food->source_verified_at = now();
        } elseif ($action === 'source_approve') {
            if (! filled($sourceBasis)) {
                throw new InvalidArgumentException('Source approval requires identifiable source evidence / basis.');
            }
            if (! filled($notes)) {
                throw new InvalidArgumentException('Source approval requires audit notes.');
            }
            if ($food->verification_status === 'verified') {
                throw new InvalidArgumentException('Food is already professionally verified; do not downgrade via source approval.');
            }
            $eligibility = $rules->sourceApprovalEligibility($food);
            if (! $eligibility['eligible']) {
                throw new InvalidArgumentException(implode(' ', $eligibility['reasons']));
            }
            // Source-reported approval only — never sets professionally verified timestamp.
            $food->verification_status = 'source_approved';
            $food->source_verified_at = null;
        } elseif ($action === 'needs_verification') {
            $food->verification_status = 'needs_verification';
            $food->source_verified_at = null;
            $food->is_published = false;
        } elseif ($action === 'reject') {
            $food->verification_status = 'rejected';
            $food->is_published = false;
            $food->source_verified_at = null;
        } elseif ($action === 'unpublish') {
            $food->is_published = false;
        } elseif ($action === 'clear_licensing') {
            if (! filled($sourceBasis)) {
                throw new InvalidArgumentException('Licensing clearance requires an identifiable permission / credit basis.');
            }
            if (! filled($notes)) {
                throw new InvalidArgumentException('Licensing clearance requires review notes.');
            }
            // Licensing clearance is recorded only via audit events; review level and publish stay separate.
        } elseif ($action === 'publish') {
            $eligibility = $rules->publishEligibility($food);
            if (! $eligibility['eligible']) {
                throw new InvalidArgumentException(implode(' ', $eligibility['reasons']));
            }
            $food->is_published = true;
        } elseif ($action === 'update_status') {
            if ($toStatus === null) {
                throw new InvalidArgumentException('Target status is required.');
            }
            $food->verification_status = $toStatus;
            if ($toStatus !== 'verified') {
                $food->source_verified_at = null;
                if ($publish === false || $toStatus === 'rejected' || $toStatus === 'needs_verification') {
                    $food->is_published = false;
                }
            }
        } else {
            throw new InvalidArgumentException('Unknown review action.');
        }

        if ($publish === true) {
            $eligibility = $rules->publishEligibility($food);
            if (! $eligibility['eligible']) {
                throw new InvalidArgumentException(implode(' ', $eligibility['reasons']));
            }
            $food->is_published = true;
        }

        $food->save();

        NutritionFoodReviewEvent::query()->create([
            'nutrition_food_id' => $food->id,
            'admin_id' => $adminId,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $food->verification_status,
            'from_published' => $fromPublished,
            'to_published' => (bool) $food->is_published,
            'source_basis' => $sourceBasis,
            'notes' => $notes,
        ]);

        return $food;
    }
}
