<?php

namespace App\Support\Professional;

use App\Models\Professional;
use Illuminate\Database\Eloquent\Builder;

/**
 * Issues #3–#5 — unified application status + active flag for admin, API labels, and filters.
 */
final class ProfessionalLifecycle
{
    public const DISPLAY_PENDING = 'Pending';

    public const DISPLAY_APPROVED = 'Approved';

    public const DISPLAY_REJECTED = 'Rejected';

    public const DISPLAY_DEACTIVATED = 'Deactivated';

    /** Accepted but not active — customer-facing copy often uses Suspended. */
    public const DISPLAY_SUSPENDED = 'Suspended';

    public static function displayStatus(Professional $professional): string
    {
        $status = strtolower(trim((string) $professional->status));
        $active = (bool) $professional->active;

        if ($status === 'rejected') {
            return self::DISPLAY_REJECTED;
        }
        if ($status === 'pending') {
            return self::DISPLAY_PENDING;
        }
        if ($status === 'accepted') {
            return $active ? self::DISPLAY_APPROVED : self::DISPLAY_DEACTIVATED;
        }

        return self::formatUnknownStatus($professional->status);
    }

    public static function publicVisibilityLabel(Professional $professional): string
    {
        $status = strtolower(trim((string) $professional->status));
        $active = (bool) $professional->active;

        if ($status === 'accepted' && ! $active) {
            return self::DISPLAY_SUSPENDED;
        }

        return self::displayStatus($professional);
    }

    public static function formatUnknownStatus(mixed $status): string
    {
        $raw = trim((string) $status);

        return $raw !== '' ? ucfirst($raw) : 'Unknown';
    }

    public static function canToggleActive(Professional $professional): bool
    {
        return strtolower(trim((string) $professional->status)) === 'accepted';
    }

    public static function applyPendingState(Professional $professional): void
    {
        $professional->status = 'pending';
        $professional->active = false;
    }

    public static function applyApprovedState(Professional $professional): void
    {
        $professional->status = 'accepted';
        $professional->active = true;
    }

    public static function applyRejectedState(Professional $professional): void
    {
        $professional->status = 'rejected';
        $professional->active = false;
    }

    public static function scopeDashboardApproved(Builder $query): void
    {
        $query->where('status', 'accepted')->where('active', true);
    }

    public static function scopeDashboardInactive(Builder $query): void
    {
        $query->where(function (Builder $inner) {
            $inner->where('active', false)->orWhereNull('active');
        });
    }

    public static function applyAdminFilters(Builder $query, ?string $status, ?string $activeFilter): void
    {
        if ($status) {
            $query->where('status', $status);
        }

        if ($activeFilter === '1' || $activeFilter === 'true') {
            $query->where('active', true);
        } elseif ($activeFilter === '0' || $activeFilter === 'false') {
            $query->where(function (Builder $inner) {
                $inner->where('active', false)->orWhereNull('active');
            });
        }
    }
}