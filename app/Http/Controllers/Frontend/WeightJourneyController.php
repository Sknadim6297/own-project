<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Models\WeightMeasurement;
use App\Services\WeightJourneyService;
use App\Support\WeightJourney\WeightJourneyCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class WeightJourneyController extends Controller
{
    public function __construct(private WeightJourneyService $weights)
    {
    }

    public function welcome()
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.weight-journey.closed');
        }
        if (Auth::guard('user')->check()) {
            return redirect()->route('tools.weight-journey');
        }

        return view('frontend.sections.weight-journey.welcome', ['open' => true]);
    }

    public function journey(Request $request)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.weight-journey.closed');
        }
        if (! Auth::guard('user')->check()) {
            return view('frontend.sections.weight-journey.welcome', ['open' => true]);
        }

        $userId = (int) Auth::guard('user')->id();
        $summary = $this->weights->journeySummary($userId);
        $unit = $summary['unit'] ?? 'kg';
        $period = (string) $request->query('period', 'month');
        if (! isset(WeightJourneyCatalog::PERIODS[$period])) {
            $period = 'month';
        }

        $history = $this->weights->paginateMeasurements($userId, 12);
        $latestChange = null;
        $newest = $history->getCollection()->first();
        $previous = $history->getCollection()->get(1);
        if ($newest && $previous) {
            $delta = bcsub((string) $newest->weight_kg, (string) $previous->weight_kg, 3);
            $latestChange = [
                'kg' => $delta,
                'signed' => $this->weights->formatNetChange($delta, $unit),
            ];
        }

        $nowLocal = CarbonImmutable::now(WeightJourneyCatalog::TIMEZONE);

        return view('frontend.sections.weight-journey.journey', [
            'summary' => $summary,
            'history' => $history,
            'latestChange' => $latestChange,
            'chart' => $this->weights->chart($userId, $period, $unit),
            'period' => $period,
            'periods' => WeightJourneyCatalog::PERIODS,
            'unit' => $unit,
            'directions' => WeightJourneyCatalog::DIRECTIONS,
            'goalHistory' => $this->weights->goalHistory($userId),
            'nowLocal' => $nowLocal,
            'defaultRecordedAt' => $nowLocal->format('Y-m-d\TH:i'),
            'timezone' => WeightJourneyCatalog::TIMEZONE,
            'isFirstTimer' => $history->total() < 1,
            'status' => session('status'),
        ]);
    }

    public function goalForm()
    {
        $this->requireOpenAuth();

        return redirect()->to(route('tools.weight-journey').'#wj-goal');
    }

    public function saveGoal(Request $request)
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'direction' => ['required', Rule::in(array_keys(WeightJourneyCatalog::DIRECTIONS))],
            'starting_weight' => ['required'],
            'target_weight' => ['nullable'],
            'target_date' => ['nullable', 'date'],
            'display_unit' => ['required', Rule::in(WeightJourneyCatalog::DISPLAY_UNITS)],
        ]);

        try {
            $this->weights->createOrReplaceGoal((int) Auth::guard('user')->id(), $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['starting_weight' => $exception->getMessage()]);
        }

        return redirect()->to(route('tools.weight-journey').'#wj-goal')->with('status', 'Weight goal saved.');
    }

    public function archiveGoal()
    {
        $this->requireOpenAuth();
        $this->weights->archiveActiveGoal((int) Auth::guard('user')->id());

        return redirect()->to(route('tools.weight-journey').'#wj-goal')->with('status', 'Active goal archived. You can set a new one anytime.');
    }

    public function logForm()
    {
        $this->requireOpenAuth();

        return redirect()->to(route('tools.weight-journey').'#wj-log');
    }

    public function storeMeasurement(Request $request)
    {
        $this->requireOpenAuth();
        $data = $request->validate([
            'weight' => ['required'],
            'unit' => ['required', Rule::in(WeightJourneyCatalog::DISPLAY_UNITS)],
            'recorded_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:'.WeightJourneyCatalog::NOTE_MAX],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        try {
            $kg = $this->weights->normalizeWeightKg($data['weight'], $data['unit']);
            $at = null;
            if (! empty($data['recorded_at'])) {
                $at = CarbonImmutable::createFromFormat(
                    'Y-m-d\TH:i',
                    $data['recorded_at'],
                    WeightJourneyCatalog::TIMEZONE
                );
                if ($at === false) {
                    throw new InvalidArgumentException('Invalid date and time.');
                }
            }
            $this->weights->addMeasurement(
                (int) Auth::guard('user')->id(),
                $kg,
                $data['idempotency_key'],
                $at,
                $data['note'] ?? null,
                $data['unit']
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['weight' => $exception->getMessage()]);
        }

        return redirect()->to(route('tools.weight-journey').'#wj-history')->with('status', 'Weight saved.');
    }

    public function updateMeasurement(Request $request, WeightMeasurement $measurement)
    {
        $this->requireOpenAuth();
        $this->authorizeMeasurement($measurement);
        $data = $request->validate([
            'weight' => ['required'],
            'unit' => ['required', Rule::in(WeightJourneyCatalog::DISPLAY_UNITS)],
            'recorded_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:'.WeightJourneyCatalog::NOTE_MAX],
        ]);

        try {
            $kg = $this->weights->normalizeWeightKg($data['weight'], $data['unit']);
            // Only rewrite recorded_at when the user actually changes the local minute;
            // otherwise preserve the exact historical UTC instant (incl. seconds).
            $at = null;
            if (! empty($data['recorded_at'])) {
                $existingLocal = $measurement->recorded_at
                    ->timezone(WeightJourneyCatalog::TIMEZONE)
                    ->format('Y-m-d\TH:i');
                if ($data['recorded_at'] !== $existingLocal) {
                    $at = CarbonImmutable::createFromFormat(
                        'Y-m-d\TH:i',
                        $data['recorded_at'],
                        WeightJourneyCatalog::TIMEZONE
                    );
                    if ($at === false) {
                        throw new InvalidArgumentException('Invalid date and time.');
                    }
                }
            }
            // Web UI no longer edits notes; preserve historical notes unless explicitly submitted.
            $note = $request->exists('note') ? ($data['note'] ?? null) : $measurement->note;
            $this->weights->updateMeasurement($measurement, $kg, $at, $note, $data['unit']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['weight' => $exception->getMessage()]);
        }

        return redirect()->to(route('tools.weight-journey').'#wj-history')->with('status', 'Measurement updated.');
    }

    public function destroyMeasurement(WeightMeasurement $measurement)
    {
        $this->requireOpenAuth();
        $this->authorizeMeasurement($measurement);
        $this->weights->deleteMeasurement($measurement);

        return redirect()->to(route('tools.weight-journey').'#wj-history')->with('status', 'Measurement deleted.');
    }

    public function progress(Request $request)
    {
        $this->requireOpenAuth();
        $period = (string) $request->query('period', 'month');
        if (! isset(WeightJourneyCatalog::PERIODS[$period])) {
            $period = 'month';
        }

        $url = route('tools.weight-journey', array_filter([
            'period' => $period !== 'month' ? $period : null,
        ]));

        return redirect()->to($url.'#wj-chart');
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

    private function authorizeMeasurement(WeightMeasurement $measurement): void
    {
        if ((int) $measurement->user_id !== (int) Auth::guard('user')->id()) {
            abort(403);
        }
    }

    private function isOpen(): bool
    {
        try {
            $tool = Tool::query()->where('slug', 'weight-journey')->first();
        } catch (QueryException) {
            return false;
        }

        return $tool ? $tool->canLaunch() : false;
    }
}
