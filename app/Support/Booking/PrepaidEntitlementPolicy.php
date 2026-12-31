<?php

namespace App\Support\Booking;

use Carbon\Carbon;

final class PrepaidEntitlementPolicy
{
    public static function enabled(): bool
    {
        return (bool) config('yuktione_session_plans.prepaid_entitlement_lifecycle_enabled', false);
    }

    public static function proAdminEnabled(): bool
    {
        return (bool) config('yuktione_session_plans.prepaid_pro_admin_lifecycle_enabled', false);
    }

    public static function cutoffHours(): int
    {
        return max(1, (int) config('yuktione_session_plans.prepaid_cutoff_hours', 12));
    }

    public static function timezone(): string
    {
        return (string) config('yuktione_session_plans.timezone', 'Asia/Kolkata');
    }

    public static function isBeforeCutoff(Carbon $sessionStart): bool
    {
        $cutoff = now(self::timezone())->addHours(self::cutoffHours());

        return $sessionStart->greaterThan($cutoff);
    }

    /**
     * Customer-facing copy aligned with approved expert-profile HTML.
     *
     * @return array{lead: string, cancel: string, reschedule: string, flag_enabled: bool, cutoff_hours: int}
     */
    public static function copy(): array
    {
        $hours = self::cutoffHours();
        $enabled = self::enabled();

        return [
            'flag_enabled' => $enabled,
            'cutoff_hours' => $hours,
            'lead' => $enabled
                ? 'Free reschedule and session restoration on cancel when you act at least '.$hours.' hours before the session (IST). Late cancellation uses up that session. No cash refunds or wallet credits.'
                : 'Cancellation releases your time slot only. Prepaid session restoration policy is not active yet. No cash refunds or wallet credits.',
            'cancel' => $enabled
                ? 'Cancel at least '.$hours.' hours before the session to return it to your plan. Inside '.$hours.' hours, the session is used up. No payment is refunded.'
                : 'This cancels the appointment and frees the slot on the calendar.',
            'reschedule' => $enabled
                ? 'Reschedule at least '.$hours.' hours before the session. New time must be before your plan expires. No extra payment.'
                : 'Pick a new time before your plan expires. Standard reschedule limits apply.',
        ];
    }
}