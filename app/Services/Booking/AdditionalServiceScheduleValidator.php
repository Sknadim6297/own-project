<?php

namespace App\Services\Booking;

use App\Support\Booking\AdditionalServiceLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AdditionalServiceScheduleValidator
{
    /**
     * @return array{service_date: string, service_start_time: string, service_end_time: string}
     */
    public static function validate(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'service_date' => 'required|date|after_or_equal:today',
            'service_start_time' => 'required|string|max:20',
            'service_end_time' => 'required|string|max:20',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $start = AdditionalServiceLifecycle::normalizeTimeInput((string) $request->input('service_start_time'));
        $end = AdditionalServiceLifecycle::normalizeTimeInput((string) $request->input('service_end_time'));

        if (! AdditionalServiceLifecycle::validateScheduleTimes($start, $end)) {
            throw ValidationException::withMessages([
                'service_end_time' => 'End time must be after the start time.',
            ]);
        }

        return [
            'service_date' => (string) $request->input('service_date'),
            'service_start_time' => $start,
            'service_end_time' => $end,
        ];
    }
}