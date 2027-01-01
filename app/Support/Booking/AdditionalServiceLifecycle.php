<?php

namespace App\Support\Booking;

use App\Models\AdditionalService;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Issue #6 — unified schedule display, lifecycle status, and safe removal rules (web + API).
 */
final class AdditionalServiceLifecycle
{
    public const DISPLAY_PENDING = 'Pending';

    public const DISPLAY_APPROVED = 'Approved';

    public const DISPLAY_REJECTED = 'Rejected';

    public const DISPLAY_PAID = 'Paid';

    public const DISPLAY_CANCELLED = 'Cancelled';

    public static function displayStatus(AdditionalService $service): string
    {
        if ($service->removed_at !== null) {
            return self::DISPLAY_CANCELLED;
        }
        if ($service->admin_status === 'rejected') {
            return self::DISPLAY_REJECTED;
        }
        if ($service->payment_status === 'paid') {
            return self::DISPLAY_PAID;
        }
        if ($service->admin_status === 'approved') {
            return self::DISPLAY_APPROVED;
        }

        return self::DISPLAY_PENDING;
    }

    public static function displayStatusKey(AdditionalService $service): string
    {
        return Str::snake(self::displayStatus($service));
    }

    public static function canRemove(AdditionalService $service): bool
    {
        if ($service->removed_at !== null) {
            return false;
        }
        if ($service->payment_status === 'paid') {
            return false;
        }
        if (filled($service->payment_id) && $service->payment_status !== 'failed') {
            return false;
        }
        if ($service->admin_status === 'approved' || $service->admin_status === 'rejected') {
            return false;
        }
        if ((string) $service->consulting_status !== 'pending') {
            return false;
        }
        if ($service->user_status === 'paid') {
            return false;
        }

        return true;
    }

    public static function scheduleLabel(AdditionalService $service): ?string
    {
        if (! $service->service_date) {
            return null;
        }

        $date = Carbon::parse((string) $service->service_date)->format('M d, Y');
        $start = self::formatClockTime($service->service_start_time);
        $end = self::formatClockTime($service->service_end_time);

        if ($start !== null && $end !== null) {
            return $date.' · '.$start.' – '.$end;
        }

        return $date;
    }

    /**
     * @return array{date: ?string, start_time: ?string, end_time: ?string, label: ?string, timezone: string}
     */
    public static function schedulePayload(AdditionalService $service): array
    {
        return [
            'date' => $service->service_date ? Carbon::parse((string) $service->service_date)->toDateString() : null,
            'start_time' => self::formatClockTime24($service->service_start_time),
            'end_time' => self::formatClockTime24($service->service_end_time),
            'start_time_display' => self::formatClockTime($service->service_start_time),
            'end_time_display' => self::formatClockTime($service->service_end_time),
            'label' => self::scheduleLabel($service),
            'timezone' => config('meetings.timezone', 'Asia/Kolkata'),
        ];
    }

    public static function validateScheduleTimes(string $start, string $end): bool
    {
        try {
            $s = Carbon::createFromFormat('H:i', self::normalizeTimeInput($start));
            $e = Carbon::createFromFormat('H:i', self::normalizeTimeInput($end));
        } catch (\Throwable) {
            return false;
        }

        return $e->greaterThan($s);
    }

    public static function normalizeTimeInput(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return Carbon::createFromFormat('H:i', $value)->format('H:i');
        }
        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $value)) {
            return Carbon::createFromFormat('H:i:s', $value)->format('H:i');
        }

        return $value;
    }

    private static function formatClockTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse('1970-01-01 '.(string) $value)->format('g:i A');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function formatClockTime24(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse('1970-01-01 '.(string) $value)->format('H:i');
        } catch (\Throwable) {
            return null;
        }
    }
}