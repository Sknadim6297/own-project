<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\BmiBmrCalculation;
use App\Models\Tool;
use App\Services\BmiBmrCalculator;
use App\Services\BmiBmrDraft;
use App\Services\BmiBmrInputNormalizer;
use App\Services\BmiBmrRecorder;
use App\Support\BmiBmr\BmiBmrCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class BmiBmrController extends Controller
{
    private const HISTORY_PAGE_SIZE = 8;

    private const HISTORY_TIMEZONE = 'Asia/Kolkata';

    public function create(BmiBmrDraft $draft)
    {
        $old = old() ?: ($draft->normalized()['display_inputs'] ?? []);
        // Task 58: do not restore Prefer not to say; keep other draft inputs.
        if (is_array($old) && ($old['sex'] ?? null) === BmiBmrCatalog::SEX_UNSPECIFIED) {
            $old['sex'] = '';
        }

        return view('frontend.sections.bmi-bmr.form', [
            'open' => $this->isOpen(),
            'activities' => BmiBmrCatalog::ACTIVITIES,
            'old' => $old,
            'hasResult' => $draft->result() !== null,
            'editing' => false,
            'editCalculation' => null,
        ]);
    }

    public function calculate(
        Request $request,
        BmiBmrInputNormalizer $normalizer,
        BmiBmrCalculator $calculator,
        BmiBmrDraft $draft
    ) {
        if (! $this->isOpen()) {
            abort(403);
        }

        $request->validate([
            'age' => ['required'],
            'height_unit' => ['required', Rule::in(['cm', 'ft_in'])],
            'weight_unit' => ['required', Rule::in(['kg', 'lb'])],
            'sex' => ['required', Rule::in(BmiBmrCatalog::webSexKeys())],
            'activity' => ['required', Rule::in(BmiBmrCatalog::activityKeys())],
            'excluded_population' => ['sometimes', 'boolean'],
            'height_cm' => ['nullable'],
            'height_ft' => ['nullable'],
            'height_in' => ['nullable'],
            'weight_kg' => ['nullable'],
            'weight_lb' => ['nullable'],
            'edit_calculation_id' => ['nullable', 'integer'],
        ]);

        try {
            $normalized = $normalizer->normalize($request->all());
            $result = $calculator->calculate($normalized);
            $editId = null;
            if ($request->filled('edit_calculation_id')) {
                $calculation = BmiBmrCalculation::query()->findOrFail((int) $request->input('edit_calculation_id'));
                $this->authorizeRecord($calculation);
                $editId = (int) $calculation->id;
            }
        } catch (InvalidArgumentException $exception) {
            return redirect()->route('tools.bmi-bmr')
                ->withInput()
                ->withErrors(['calculate' => $exception->getMessage()]);
        }

        $draft->storeResult($result, $normalized, $editId ?? null);

        return redirect()->route('tools.bmi-bmr.results');
    }

    public function results(BmiBmrDraft $draft)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.bmi-bmr.closed');
        }
        $result = $draft->result();
        if ($result === null) {
            return redirect()->route('tools.bmi-bmr');
        }

        return view('frontend.sections.bmi-bmr.results', [
            'result' => $result,
            'normalized' => $draft->normalized(),
            'editCalculationId' => $draft->editCalculationId(),
            'authenticated' => Auth::guard('user')->check(),
        ]);
    }

    public function understand(BmiBmrDraft $draft)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.bmi-bmr.closed');
        }
        $result = $draft->result();
        if ($result === null) {
            return redirect()->route('tools.bmi-bmr');
        }

        return view('frontend.sections.bmi-bmr.understand', [
            'result' => $result,
            'categories' => BmiBmrCatalog::BMI_CATEGORIES,
        ]);
    }

    public function guidance(BmiBmrDraft $draft)
    {
        if (! $this->isOpen()) {
            return view('frontend.sections.bmi-bmr.closed');
        }
        $result = $draft->result();
        if ($result === null) {
            return redirect()->route('tools.bmi-bmr');
        }

        return view('frontend.sections.bmi-bmr.guidance', [
            'result' => $result,
            'authenticated' => Auth::guard('user')->check(),
        ]);
    }

    public function save(BmiBmrDraft $draft, BmiBmrRecorder $recorder)
    {
        if (! $this->isOpen()) {
            abort(403);
        }
        if ($draft->result() === null) {
            return redirect()->route('tools.bmi-bmr');
        }
        if (! Auth::guard('user')->check()) {
            $draft->markAwaitingLogin();
            session(['url.intended' => route('tools.bmi-bmr.finish')]);

            return redirect()->route('login');
        }

        try {
            $record = $recorder->store($draft);
        } catch (InvalidArgumentException|RuntimeException|QueryException) {
            return redirect()->route('tools.bmi-bmr.guidance')
                ->withErrors(['save' => 'Your result could not be saved. Please try again.']);
        }
        $wasEditing = $draft->editCalculationId() !== null;

        $draft->forget();

        return redirect()->route('tools.bmi-bmr.history.show', $record)
            ->with('status', $wasEditing ? 'Saved calculation updated.' : 'Calculation saved.');
    }

    public function finish(BmiBmrDraft $draft, BmiBmrRecorder $recorder)
    {
        if (! Auth::guard('user')->check()) {
            return redirect()->route('login');
        }
        if ($draft->result() === null) {
            return redirect()->route('tools.bmi-bmr.history');
        }

        try {
            $record = $recorder->store($draft);
        } catch (InvalidArgumentException|RuntimeException|QueryException) {
            return redirect()->route('tools.bmi-bmr.history')
                ->withErrors(['save' => 'Your result could not be saved.']);
        }
        $wasEditing = $draft->editCalculationId() !== null;

        $draft->forget();

        return redirect()->route('tools.bmi-bmr.history.show', $record)
            ->with('status', $wasEditing ? 'Saved calculation updated.' : 'Calculation saved.');
    }

    public function history()
    {
        if (! Auth::guard('user')->check()) {
            return redirect()->route('login');
        }

        $items = BmiBmrCalculation::query()
            ->where('user_id', Auth::guard('user')->id())
            ->orderByDesc('calculated_at')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PAGE_SIZE)
            ->withQueryString();

        return view('frontend.sections.bmi-bmr.history', [
            'items' => $items,
            'timezone' => self::HISTORY_TIMEZONE,
        ]);
    }

    public function show(BmiBmrCalculation $calculation)
    {
        $this->authorizeRecord($calculation);

        $payload = is_array($calculation->payload) ? $calculation->payload : [];

        return view('frontend.sections.bmi-bmr.show', [
            'calculation' => $calculation,
            'result' => $payload,
            'timezone' => self::HISTORY_TIMEZONE,
            'categories' => BmiBmrCatalog::BMI_CATEGORIES,
        ]);
    }

    public function edit(BmiBmrCalculation $calculation)
    {
        $this->authorizeRecord($calculation);
        $old = $this->displayInputsFromRecord($calculation);
        if (($old['sex'] ?? null) === BmiBmrCatalog::SEX_UNSPECIFIED) {
            $old['sex'] = '';
        }

        return view('frontend.sections.bmi-bmr.form', [
            'open' => $this->isOpen(),
            'activities' => BmiBmrCatalog::ACTIVITIES,
            'old' => $old,
            'hasResult' => false,
            'editing' => true,
            'editCalculation' => $calculation,
        ]);
    }

    public function destroy(BmiBmrCalculation $calculation)
    {
        $this->authorizeRecord($calculation);
        $calculation->delete();

        return redirect()->route('tools.bmi-bmr.history')
            ->with('status', 'Saved calculation deleted.');
    }

    public function recalculate(BmiBmrDraft $draft)
    {
        if (! $this->isOpen()) {
            abort(403);
        }
        $draft->forget();

        return redirect()->route('tools.bmi-bmr');
    }

    private function isOpen(): bool
    {
        try {
            $tool = Tool::query()->where('slug', 'bmi-bmr-calculator')->first();
        } catch (QueryException) {
            return false;
        }
        if (! $tool) {
            return false;
        }

        return $tool->canLaunch();
    }

    private function authorizeRecord(BmiBmrCalculation $calculation): void
    {
        if (! Auth::guard('user')->check() || (int) $calculation->user_id !== (int) Auth::guard('user')->id()) {
            abort(403);
        }
    }

    private function displayInputsFromRecord(BmiBmrCalculation $calculation): array
    {
        $payload = is_array($calculation->payload) ? $calculation->payload : [];
        $stored = is_array($payload['stored_inputs'] ?? null) ? $payload['stored_inputs'] : [];
        $display = is_array($stored['display_inputs'] ?? null) ? $stored['display_inputs'] : [];
        if ($display !== []) {
            return $display;
        }

        return [
            'age' => $calculation->age,
            'height_unit' => 'cm',
            'weight_unit' => 'kg',
            'height_cm' => rtrim(rtrim(number_format((float) $calculation->height_cm, 2, '.', ''), '0'), '.'),
            'weight_kg' => rtrim(rtrim(number_format((float) $calculation->weight_kg, 2, '.', ''), '0'), '.'),
            'sex' => $calculation->sex,
            'activity' => $calculation->activity,
            'excluded_population' => (bool) $calculation->excluded_population,
        ];
    }
}
