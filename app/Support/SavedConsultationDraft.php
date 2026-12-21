<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * A customer's explicitly saved consultation draft, kept outside the web session so it
 * survives logout. It is only a selection: slots, plan and price are revalidated on reopen.
 */
final class SavedConsultationDraft
{
    private const DAYS = 14;

    public static function remember(int $userId, array $bookingData): void
    {
        Cache::put(self::key($userId), $bookingData, now()->addDays(self::DAYS));
    }

    public static function get(int $userId): ?array
    {
        $draft = Cache::get(self::key($userId));

        return is_array($draft) && ($draft['draft_owner_id'] ?? null) === $userId ? $draft : null;
    }

    /** Restores the saved draft only into an empty session; an in-progress selection is never replaced. */
    public static function restoreInto(int $userId): void
    {
        if (! session()->has('booking_data') && ($draft = self::get($userId))) {
            session(['booking_data' => $draft]);
        }
    }

    /** The draft the confirm page will show for this customer. */
    public static function currentDraftId(int $userId): ?string
    {
        return session()->has('booking_data')
            ? session('booking_data.draft_id')
            : (self::get($userId)['draft_id'] ?? null);
    }

    public static function forget(int $userId, ?string $draftId): void
    {
        if ($draftId !== null && (self::get($userId)['draft_id'] ?? null) === $draftId) {
            Cache::forget(self::key($userId));
        }
    }

    private static function key(int $userId): string
    {
        return 'consultation-draft:'.$userId;
    }
}
