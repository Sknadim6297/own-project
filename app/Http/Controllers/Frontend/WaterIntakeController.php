<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Models\WaterIntakeEntry;
use App\Services\WaterIntakeService;
use App\Support\WaterIntake\WaterIntakeCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class WaterIntakeController extends Controller
{
    public function __construct(private WaterIntakeService $water)
    {
    }

    public function dashboard(Request $request)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.water-intake.closed');
        }
        if (! Auth::guard('user')->check()) {
            return view('frontend.sections.water-intake.welcome', ['open' => true]);
        }

        $userId = (int) Auth::guard('user')->id();
        $date = $this->resolveDate($request->query('date'));
        $dash = $this->water->dashboard($userId, $date, false);
        $today = $this->water->today()->toDateString();
        $isToday = $date === $today;
        $weekEnd = $isToday ? $today : $date;
        $week = $dash['has_goal']
            ? $this->water->weekSummary($userId, $weekEnd)
            : [];
        $goalValues = array_map(fn (array $day) => (int) ($day['goal_ml'] ?? 0), $week);
        $weekMax = $week === []
            ? 1
            : max(1, ...array_column($week, 'total_ml'), ...$goalValues);

        return view('frontend.sections.water-intake.dashboard', [
            'dash' => $dash,
            'entries' => $this->water->dayEntries($userId, $date),
            'week' => $week,
            'weekMax' => $weekMax,
            'timezone' => WaterIntakeCatalog::TIMEZONE,
            'isToday' => $isToday,
            'isFirstTimer' => ! $dash['has_goal'],
            'prevDate' => CarbonImmutable::createFromFormat('Y-m-d', $date, WaterIntakeCatalog::TIMEZONE)->subDay()->toDateString(),
            'nextDate' => CarbonImmutable::createFromFormat('Y-m-d', $date, WaterIntakeCatalog::TIMEZONE)->addDay()->toDateString(),
            'goalMin' => WaterIntakeCatalog::GOAL_MIN_ML,
            'goalMax' => WaterIntakeCatalog::GOAL_MAX_ML,
            'goalPresets' => WaterIntakeCatalog::GOAL_PRESETS_ML,
            'status' => session('status'),
        ]);
    }

    public function store(Request $request)
    {
        $this->requireOpenAuth();
        $userId = (int) Auth::guard('user')->id();

        if (! $this->water->findSettings($userId)) {
            return redirect()->to(route('tools.water-intake').'#wi-goal')
                ->withErrors(['daily_goal_ml' => 'Set a daily water goal before logging intake.']);
        }

        $data = $request->validate([
            'amount_ml' => ['required'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'consumed_at' => ['nullable', 'date'],
        ]);

        try {
            $amount = $this->water->normalizeAmountMl($data['amount_ml']);
            $consumedAt = ! empty($data['consumed_at'])
                ? CarbonImmutable::parse($data['consumed_at'], WaterIntakeCatalog::TIMEZONE)
                : null;
            $this->water->addEntry($userId, $amount, $data['idempotency_key'], $consumedAt);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['amount_ml' => $exception->getMessage()]);
        }

        $date = $this->water->today()->toDateString();

        return redirect()->to(route('tools.water-intake', ['date' => $date]).'#wi-history')
            ->with('status', 'Water entry added.');
    }

    public function today(Request $request)
    {
        $this->requireOpenAuth();
        $date = $this->resolveDate($request->query('date'));

        return redirect()->to(route('tools.water-intake', ['date' => $date]).'#wi-history');
    }

    public function update(Request $request, WaterIntakeEntry $entry)
    {
        $this->requireOpenAuth();
        $this->authorizeEntry($entry);

        $data = $request->validate([
            'amount_ml' => ['required'],
            'consumed_at' => ['nullable', 'date'],
        ]);

        try {
            $amount = $this->water->normalizeAmountMl($data['amount_ml']);
            $at = null;
            if (! empty($data['consumed_at'])) {
                $existingLocal = CarbonImmutable::parse($entry->consumed_at)
                    ->timezone(WaterIntakeCatalog::TIMEZONE)
                    ->format('Y-m-d\TH:i');
                if ($data['consumed_at'] !== $existingLocal) {
                    $at = CarbonImmutable::createFromFormat(
                        'Y-m-d\TH:i',
                        $data['consumed_at'],
                        WaterIntakeCatalog::TIMEZONE
                    );
                    if ($at === false) {
                        throw new InvalidArgumentException('Invalid date and time.');
                    }
                }
            }
            $this->water->updateEntry($entry, $amount, $at);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['amount_ml' => $exception->getMessage()]);
        }

        $localDate = CarbonImmutable::parse($entry->fresh()->consumed_at)
            ->timezone(WaterIntakeCatalog::TIMEZONE)
            ->toDateString();

        return redirect()->to(route('tools.water-intake', ['date' => $localDate]).'#wi-history')
            ->with('status', 'Entry updated.');
    }

    public function destroy(WaterIntakeEntry $entry)
    {
        $this->requireOpenAuth();
        $this->authorizeEntry($entry);
        $localDate = CarbonImmutable::parse($entry->consumed_at)
            ->timezone(WaterIntakeCatalog::TIMEZONE)
            ->toDateString();
        $this->water->deleteEntry($entry);

        return redirect()->to(route('tools.water-intake', ['date' => $localDate]).'#wi-history')
            ->with('status', 'Entry deleted.');
    }

    public function week(Request $request)
    {
        $this->requireOpenAuth();
        $end = $this->resolveDate($request->query('end'));

        return redirect()->to(route('tools.water-intake', ['date' => $end]).'#wi-week');
    }

    public function editGoal()
    {
        $this->requireOpenAuth();

        return redirect()->to(route('tools.water-intake').'#wi-goal');
    }

    public function updateGoal(Request $request)
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'daily_goal_ml' => ['required', 'integer', 'min:'.WaterIntakeCatalog::GOAL_MIN_ML, 'max:'.WaterIntakeCatalog::GOAL_MAX_ML],
            'display_unit' => ['required', Rule::in(WaterIntakeCatalog::DISPLAY_UNITS)],
        ]);

        try {
            $this->water->updateGoal(
                (int) Auth::guard('user')->id(),
                (int) $data['daily_goal_ml'],
                $data['display_unit']
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['daily_goal_ml' => $exception->getMessage()]);
        }

        return redirect()->to(route('tools.water-intake').'#wi-log')
            ->with('status', 'Daily goal saved.');
    }

    private function resolveDate(?string $date): string
    {
        if (! is_string($date) || $date === '') {
            return $this->water->today()->toDateString();
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $date, WaterIntakeCatalog::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return $this->water->today()->toDateString();
        }
    }

    private function requireOpenAuth(): void
    {
        if (! $this->isOpen()) {
            abort(403);
        }
        if (! Auth::guard('user')->check()) {
            abort(403);
        }
    }

    private function authorizeEntry(WaterIntakeEntry $entry): void
    {
        if ((int) $entry->user_id !== (int) Auth::guard('user')->id()) {
            abort(403);
        }
    }

    private function isOpen(): bool
    {
        try {
            $tool = Tool::query()->where('slug', 'water-intake-tracker')->first();
        } catch (QueryException) {
            return false;
        }

        return $tool ? $tool->canLaunch() : false;
    }
}
