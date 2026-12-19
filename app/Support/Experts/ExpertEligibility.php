<?php

namespace App\Support\Experts;

use App\Models\Professional;
use App\Services\ExpertCategoryRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Single public-visibility and booking-eligibility rule for experts.
 *
 * Public surfaces may show only approved, active, fully configured,
 * booking-eligible professionals. Owners and admins may preview otherwise.
 */
class ExpertEligibility
{
    /** @var list<int>|null */
    private ?array $publicIds = null;

    public function __construct(
        private readonly ExpertCategoryRegistry $registry,
    ) {
    }

    public function constrainPublic(Builder $query): void
    {
        $ids = $this->publicIds();
        $query->whereIn($query->getModel()->getQualifiedKeyName(), $ids !== [] ? $ids : [0]);
    }

    /**
     * @return list<int>
     */
    public function publicIds(): array
    {
        if ($this->publicIds !== null) {
            return $this->publicIds;
        }

        return $this->publicIds = Professional::query()
            ->with(['profile', 'professionalServices.service'])
            ->where('status', 'accepted')
            ->where('active', true)
            ->whereHas('profile')
            ->get()
            ->filter(fn (Professional $professional) => $this->isPubliclyVisible($professional))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function isPubliclyVisible(?Professional $professional): bool
    {
        if (! $professional) {
            return false;
        }

        $professional->loadMissing(['profile', 'professionalServices.service']);

        return $professional->status === 'accepted'
            && (bool) $professional->active
            && $professional->profile !== null
            && $this->registry->professionalConsultationIsBookable($professional);
    }

    public function bookingBlockReason(?Professional $professional): ?string
    {
        if (! $professional) {
            return 'This expert is no longer available for booking.';
        }

        if (! $professional->profile) {
            $professional->loadMissing('profile');
        }

        if (! $professional->profile) {
            return 'This expert profile is incomplete.';
        }

        return $this->registry->bookingBlockReason($professional);
    }

    public function canPreview(Professional $professional): bool
    {
        if (Auth::guard('admin')->check()) {
            return true;
        }

        $owner = Auth::guard('professional')->user();

        return $owner !== null && (int) $owner->id === (int) $professional->id;
    }

    /**
     * @return array{label: string, detail: string}|null
     */
    public function previewBanner(?Professional $professional): ?array
    {
        if (! $professional || $this->isPubliclyVisible($professional)) {
            return null;
        }

        $status = strtolower(trim((string) $professional->status));
        $label = match (true) {
            $status === 'pending' => 'Pending approval',
            $status === 'rejected' => 'Rejected',
            $status === 'accepted' && ! (bool) $professional->active => 'Suspended',
            $this->registry->professionalHasOpenMappingReview((int) $professional->id) => 'Under review',
            default => 'Not publicly visible',
        };

        $detail = $this->bookingBlockReason($professional)
            ?: 'This profile is hidden from public listings until it is approved, active and booking-eligible.';

        return [
            'label' => $label,
            'detail' => $detail.' Only you and YuktiOne admins can preview this page.',
        ];
    }
}
