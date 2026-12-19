<?php

namespace App\Services\Professional;

use App\Models\Availability;
use App\Models\Professional;
use App\Services\Dashboard\ProfessionalDashboardStats;
use App\Services\ExpertCategoryRegistry;
use App\Services\Mobile\ExpertBookingCatalog;
use App\Support\Experts\ExpertEligibility;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProfessionalAvailabilityManager
{
    public const DURATIONS = [30, 45, 60, 90, 120];

    public function __construct(
        private readonly ExpertEligibility $eligibility,
        private readonly ExpertCategoryRegistry $registry,
        private readonly ProfessionalDashboardStats $dashboard,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Professional $professional, ?string $searchMonth = null): array
    {
        $query = Availability::with('slots')->where('professional_id', $professional->id);
        if (is_string($searchMonth) && $searchMonth !== '') {
            $query->where('month', strtolower($searchMonth));
        }

        $rows = $query->orderBy('month')->get();

        return [
            'availability' => $rows->map(fn (Availability $row) => $this->present($row))->values()->all(),
            'available_months' => Availability::where('professional_id', $professional->id)->pluck('month')->unique()->sort()->values()->all(),
            'selectable_months' => $this->selectableMonths(),
            'session_durations' => self::DURATIONS,
            'timezone' => ExpertBookingCatalog::SLOT_TIMEZONE,
            'setup' => $this->dashboard->for($professional)['setup'],
            'eligibility' => $this->eligibilitySlice($professional),
        ];
    }

    public function findOwned(Professional $professional, int $id): Availability
    {
        $availability = Availability::with('slots')
            ->where('professional_id', $professional->id)
            ->where('id', $id)
            ->first();
        if (! $availability) {
            throw new ProfessionalModuleException('Availability not found.', 404);
        }

        return $availability;
    }

    /**
     * @return array{successful_months: list<string>, skipped_months: list<string>, message: string}
     */
    public function store(Request $request, Professional $professional): array
    {
        [$months, $duration, $weeklySlots] = $this->validatedPayload($request);
        $successfulMonths = [];
        $skippedMonths = [];

        try {
            DB::transaction(function () use ($months, $duration, $weeklySlots, $professional, &$successfulMonths, &$skippedMonths) {
                Professional::whereKey($professional->id)->lockForUpdate()->firstOrFail();
                foreach ($months as $month) {
                    if (Availability::where('professional_id', $professional->id)->where('month', $month)->exists()) {
                        $skippedMonths[] = $month;
                        continue;
                    }
                    $availability = Availability::create([
                        'professional_id' => $professional->id,
                        'month' => $month,
                        'session_duration' => $duration,
                        'weekdays' => json_encode([]),
                    ]);
                    $this->createSlots($availability, $weeklySlots);
                    $successfulMonths[] = $month;
                }
            });
        } catch (\Throwable $exception) {
            Log::error('Failed to create professional availability.', [
                'professional_id' => $professional->id,
                'exception' => $exception,
            ]);
            throw new ProfessionalModuleException('Availability could not be saved. No changes were applied; please try again.', 500);
        }

        return [
            'successful_months' => $successfulMonths,
            'skipped_months' => $skippedMonths,
            'message' => $this->resultMessage('created', $successfulMonths, $skippedMonths),
        ];
    }

    /**
     * @return array{successful_months: list<string>, skipped_months: list<string>, message: string}
     */
    public function update(Request $request, Professional $professional, int $id): array
    {
        [$months, $duration, $weeklySlots] = $this->validatedPayload($request);
        $availability = $this->findOwned($professional, $id);
        $selectedMonths = $months;
        $firstMonth = array_shift($selectedMonths);
        $successfulMonths = [];
        $skippedMonths = [];

        try {
            DB::transaction(function () use ($availability, $professional, $firstMonth, $selectedMonths, $weeklySlots, $duration, &$successfulMonths, &$skippedMonths) {
                Professional::whereKey($professional->id)->lockForUpdate()->firstOrFail();
                $conflict = Availability::where('professional_id', $professional->id)
                    ->where('month', $firstMonth)
                    ->where('id', '!=', $availability->id)
                    ->exists();

                if ($conflict) {
                    $skippedMonths[] = $firstMonth;
                } else {
                    $availability->update([
                        'month' => $firstMonth,
                        'session_duration' => $duration,
                        'weekdays' => json_encode([]),
                    ]);
                    $availability->availabilitySlots()->delete();
                    $this->createSlots($availability, $weeklySlots);
                    $successfulMonths[] = $firstMonth;
                }

                foreach ($selectedMonths as $month) {
                    if (Availability::where('professional_id', $professional->id)->where('month', $month)->exists()) {
                        $skippedMonths[] = $month;
                        continue;
                    }
                    $created = Availability::create([
                        'professional_id' => $professional->id,
                        'month' => $month,
                        'session_duration' => $duration,
                        'weekdays' => json_encode([]),
                    ]);
                    $this->createSlots($created, $weeklySlots);
                    $successfulMonths[] = $month;
                }
            });
        } catch (\Throwable $exception) {
            Log::error('Failed to update professional availability.', [
                'availability_id' => $availability->id,
                'professional_id' => $professional->id,
                'exception' => $exception,
            ]);
            throw new ProfessionalModuleException('Availability could not be saved. No changes were applied; please try again.', 500);
        }

        return [
            'successful_months' => $successfulMonths,
            'skipped_months' => $skippedMonths,
            'message' => $this->resultMessage('updated', $successfulMonths, $skippedMonths),
        ];
    }

    public function destroy(Professional $professional, int $id): void
    {
        $availability = $this->findOwned($professional, $id);
        try {
            $availability->availabilitySlots()->delete();
            $availability->delete();
        } catch (\Throwable $exception) {
            Log::error('Failed to delete availability: '.$exception->getMessage());
            throw new ProfessionalModuleException('Failed to delete availability', 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Availability $availability): array
    {
        $slots = $availability->slots->map(fn ($slot) => [
            'id' => $slot->id,
            'weekday' => $slot->weekday,
            'start_time' => Carbon::parse($slot->start_time)->format('H:i'),
            'end_time' => Carbon::parse($slot->end_time)->format('H:i'),
        ])->values()->all();

        return [
            'id' => $availability->id,
            'month' => $availability->month,
            'month_label' => preg_match('/^\d{4}-\d{2}$/', (string) $availability->month)
                ? Carbon::parse($availability->month.'-01')->format('F Y')
                : (string) $availability->month,
            'session_duration' => (int) $availability->session_duration,
            'slots' => $slots,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mutationMeta(Professional $professional): array
    {
        $fresh = $professional->fresh(['profile', 'professionalServices.service']);

        return [
            'setup' => $this->dashboard->for($fresh)['setup'],
            'eligibility' => $this->eligibilitySlice($fresh),
        ];
    }

    /**
     * @return array{0: list<string>, 1: int, 2: list<array{weekday: string, start_time: string, end_time: string}>}
     */
    public function validatedPayload(Request $request): array
    {
        if (is_string($request->input('weekly_slots'))) {
            if (strlen((string) $request->input('weekly_slots')) > 20000) {
                throw ValidationException::withMessages([
                    'weekly_slots' => 'Add at least one valid time slot.',
                ]);
            }
            $request->merge(['weekly_slots' => json_decode((string) $request->input('weekly_slots'), true)]);
        }

        $validated = $request->validate([
            'months' => 'required|array|min:1|max:12',
            'months.*' => 'required|string|date_format:Y-m|distinct',
            'session_duration' => 'required|integer|min:15|max:240',
            'weekly_slots' => 'required|array|min:1|max:100',
        ]);

        return [
            array_values($validated['months']),
            (int) $validated['session_duration'],
            $this->validatedWeeklySlots($validated['weekly_slots']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $slots
     * @return list<array{weekday: string, start_time: string, end_time: string}>
     */
    public function validatedWeeklySlots(array $slots): array
    {
        if (! array_is_list($slots) || $slots === []) {
            throw ValidationException::withMessages([
                'weekly_slots' => 'Add at least one valid time slot.',
            ]);
        }

        Validator::make($slots, [
            '*.weekday' => 'required|string|in:mon,tue,wed,thu,fri,sat,sun',
            '*.start_time' => 'required|date_format:H:i',
            '*.end_time' => 'required|date_format:H:i',
        ])->validate();

        $byDay = [];
        foreach ($slots as $index => $slot) {
            if ($slot['start_time'] >= $slot['end_time']) {
                throw ValidationException::withMessages([
                    'weekly_slots.'.$index.'.end_time' => 'The end time must be after the start time.',
                ]);
            }
            $byDay[$slot['weekday']][] = $slot;
        }

        foreach ($byDay as $daySlots) {
            usort($daySlots, fn (array $left, array $right) => strcmp($left['start_time'], $right['start_time']));
            $previousEnd = null;
            foreach ($daySlots as $slot) {
                if ($previousEnd !== null && $slot['start_time'] < $previousEnd) {
                    throw ValidationException::withMessages([
                        'weekly_slots' => 'Time slots on the same weekday cannot overlap.',
                    ]);
                }
                $previousEnd = $slot['end_time'];
            }
        }

        return array_map(fn (array $slot) => [
            'weekday' => $slot['weekday'],
            'start_time' => $slot['start_time'],
            'end_time' => $slot['end_time'],
        ], $slots);
    }

    /**
     * @param  list<array{weekday: string, start_time: string, end_time: string}>  $weeklySlots
     */
    private function createSlots(Availability $availability, array $weeklySlots): void
    {
        foreach ($weeklySlots as $slot) {
            $availability->availabilitySlots()->create([
                'weekday' => $slot['weekday'],
                'start_time' => $slot['start_time'].':00',
                'end_time' => $slot['end_time'].':00',
            ]);
        }
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function selectableMonths(): array
    {
        $months = [];
        $currentYear = (int) date('Y');
        $currentMonth = (int) date('n');
        $endDate = strtotime('+6 months');
        $endYear = (int) date('Y', $endDate);
        $endMonth = (int) date('n', $endDate);

        for ($year = $currentYear; $year <= $endYear; $year++) {
            for ($monthNum = 1; $monthNum <= 12; $monthNum++) {
                if ($year === $currentYear && $monthNum < $currentMonth) {
                    continue;
                }
                if ($year === $endYear && $monthNum > $endMonth) {
                    continue;
                }
                $value = sprintf('%04d-%02d', $year, $monthNum);
                $months[] = [
                    'value' => $value,
                    'label' => date('F Y', strtotime($value.'-01')),
                ];
            }
        }

        return $months;
    }

    /**
     * @param  list<string>  $successfulMonths
     * @param  list<string>  $skippedMonths
     */
    private function resultMessage(string $verb, array $successfulMonths, array $skippedMonths): string
    {
        $message = '';
        if ($successfulMonths) {
            $message .= 'Availability '.$verb.' for '.count($successfulMonths).' month(s). ';
        }
        if ($skippedMonths) {
            $message .= count($skippedMonths).' month(s) already had availability and were skipped. ';
        }

        return trim($message);
    }

    /**
     * @return array<string, mixed>
     */
    private function eligibilitySlice(Professional $professional): array
    {
        return [
            'publicly_visible' => $this->eligibility->isPubliclyVisible($professional),
            'booking_eligible' => $this->eligibility->isPubliclyVisible($professional)
                && $this->eligibility->bookingBlockReason($professional) === null,
            'booking_block_reason' => $this->eligibility->bookingBlockReason($professional),
            'mapping_review' => $this->registry->professionalHasOpenMappingReview((int) $professional->id),
            'preview_banner' => $this->eligibility->previewBanner($professional),
        ];
    }
}
