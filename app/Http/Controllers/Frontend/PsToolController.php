<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\PsToolResult;
use App\Models\Tool;
use App\Services\Ps\PsCalculator;
use App\Services\Ps\PsDraft;
use App\Services\Ps\PsRecorder;
use App\Support\ParentingSpirituality\PsCatalog;
use App\Support\ParentingSpirituality\PsContent;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use RuntimeException;

class PsToolController extends Controller
{
    private const HISTORY_PAGE_SIZE = 10;

    private const HISTORY_TIMEZONE = 'Asia/Kolkata';

    public function hub()
    {
        return view('frontend.sections.ps.hub', [
            'parenting' => collect(PsCatalog::toolsForCategory('parenting'))->values(),
            'spirituality' => collect(PsCatalog::toolsForCategory('spirituality'))->values(),
            'openTools' => $this->openSlugs(),
        ]);
    }

    public function create(PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);

        return view('frontend.sections.ps.form', [
            'tool' => $meta,
            'toolKey' => $toolKey,
            'open' => $this->isOpen($toolKey),
            'old' => old() ?: ($draft->normalized($toolKey) ?? []),
            'hasResult' => $draft->result($toolKey) !== null,
            'stressQuestions' => PsContent::stressQuestions(),
            'valuePairs' => PsContent::valuePairs(),
            'conversationGuides' => PsContent::conversationGuides(),
            'mindfulnessPractices' => PsContent::mindfulnessPractices(),
            'mindfulnessPracticesCatalogue' => PsContent::mindfulnessCatalogue(),
            'disclaimer' => PsCatalog::DISCLAIMER,
        ]);
    }

    public function calculate(Request $request, PsCalculator $calculator, PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $this->requireTool($toolKey);
        if (! $this->isOpen($toolKey)) {
            abort(403);
        }

        try {
            $payload = $calculator->calculate($toolKey, $request->all());
        } catch (InvalidArgumentException $exception) {
            return redirect()->route(PsCatalog::TOOLS[$toolKey]['route'])
                ->withInput()
                ->withErrors(['calculate' => $exception->getMessage()]);
        }

        if ($toolKey === 'purpose-values-finder') {
            $existing = $draft->result($toolKey);
            if (is_array($existing) && ! empty($existing['user_plans']) && is_array($existing['user_plans'])) {
                $payload['result']['user_plans'] = $existing['user_plans'];
            }
        }

        $draft->store($toolKey, $payload['result'], $payload['normalized']);

        return redirect()->route(PsCatalog::TOOLS[$toolKey]['route'].'.results');
    }

    public function results(PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if (! $this->isOpen($toolKey)) {
            return view('frontend.sections.ps.closed', ['tool' => $meta]);
        }

        $result = $draft->result($toolKey);
        if ($result === null) {
            return redirect()->route($meta['route']);
        }

        return view('frontend.sections.ps.results', [
            'tool' => $meta,
            'toolKey' => $toolKey,
            'result' => $result,
            'inputs' => $draft->normalized($toolKey) ?? [],
            'authenticated' => Auth::guard('user')->check(),
            'editable' => true,
            'disclaimer' => PsCatalog::DISCLAIMER,
        ]);
    }

    public function updatePlans(Request $request, PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if ($toolKey !== 'purpose-values-finder') {
            abort(404);
        }
        if (! $this->isOpen($toolKey)) {
            abort(403);
        }

        $result = $request->route('result');
        if (is_string($result) || is_int($result)) {
            $result = PsToolResult::query()->findOrFail($result);
        }
        $savedRecord = $result instanceof PsToolResult;
        if ($savedRecord) {
            $this->authorizeRecord($result, $toolKey);
            $outputs = (array) $result->outputs;
        } else {
            $outputs = $draft->result($toolKey);
            if (! is_array($outputs)) {
                return redirect()->route($meta['route']);
            }
        }

        try {
            $outputs['user_plans'] = $this->applyPlanChange((array) ($outputs['user_plans'] ?? []), $request);
        } catch (InvalidArgumentException $exception) {
            $back = $savedRecord
                ? route($meta['route'].'.history.show', $result)
                : route($meta['route'].'.results');

            return redirect($back)->withErrors(['plans' => $exception->getMessage()]);
        }

        if ($savedRecord) {
            $result->outputs = $outputs;
            $result->save();

            return redirect()->route($meta['route'].'.history.show', $result)
                ->with('status', 'Action plans updated.');
        }

        $draft->store($toolKey, $outputs, $draft->normalized($toolKey) ?? [], $draft->completionKey($toolKey));

        return redirect()->route($meta['route'].'.results')
            ->with('status', 'Action plans updated.');
    }

    public function updateSchedule(Request $request, PsCalculator $calculator, PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if ($toolKey !== 'child-routine-planner') {
            abort(404);
        }
        if (! $this->isOpen($toolKey)) {
            abort(403);
        }

        $current = $draft->normalized($toolKey);
        $existingResult = $draft->result($toolKey);
        if ($current === null || $existingResult === null) {
            return redirect()->route($meta['route']);
        }

        $blocksRaw = $request->input('blocks_json', $request->input('blocks'));
        if (is_string($blocksRaw)) {
            $decoded = json_decode($blocksRaw, true);
            $blocks = is_array($decoded) ? $decoded : null;
        } else {
            $blocks = is_array($blocksRaw) ? $blocksRaw : null;
        }

        if ($blocks === null) {
            return redirect()->route($meta['route'].'.results')
                ->withErrors(['calculate' => 'Could not read the edited schedule. Please try again.']);
        }

        $input = array_merge($current, [
            'blocks' => $blocks,
            'schedule_customized' => true,
        ]);

        try {
            $payload = $calculator->calculate($toolKey, $input);
        } catch (InvalidArgumentException $exception) {
            return redirect()->route($meta['route'].'.results')
                ->withInput()
                ->withErrors(['calculate' => $exception->getMessage()]);
        }

        $draft->store($toolKey, $payload['result'], $payload['normalized']);

        return redirect()->route($meta['route'].'.results')
            ->with('status', 'Schedule updated. Review the timeline, then save when you are ready.');
    }

    public function save(Request $request, PsDraft $draft, PsRecorder $recorder)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if (! $this->isOpen($toolKey)) {
            abort(403);
        }
        if ($draft->result($toolKey) === null) {
            return redirect()->route($meta['route']);
        }

        $asDraft = $request->boolean('as_draft');

        if ($toolKey === 'daily-mindfulness-calm') {
            try {
                $this->mergeMindfulnessProgress($request, $draft, $toolKey);
            } catch (InvalidArgumentException $exception) {
                return redirect()->route($meta['route'].'.results')
                    ->withErrors(['save' => $exception->getMessage()]);
            }
        }

        if (! Auth::guard('user')->check()) {
            $draft->markAwaitingLogin($toolKey);
            session([
                'url.intended' => route($meta['route'].'.finish', ['as_draft' => $asDraft ? 1 : 0]),
                'ps.pending_tool' => $toolKey,
            ]);

            return redirect()->route('login');
        }

        try {
            $record = $recorder->store($toolKey, $draft, $asDraft);
        } catch (InvalidArgumentException|RuntimeException|QueryException) {
            return redirect()->route($meta['route'].'.results')
                ->withErrors(['save' => 'Your result could not be saved. Please try again.']);
        }

        $draft->forget($toolKey);

        return redirect()->route($meta['route'].'.history.show', $record)
            ->with('status', $asDraft ? 'Draft saved.' : 'Result saved privately.');
    }

    public function sessionProgress(Request $request, PsCalculator $calculator, PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if ($toolKey !== 'daily-mindfulness-calm') {
            abort(404);
        }
        if (! $this->isOpen($toolKey)) {
            abort(403);
        }
        if ($draft->result($toolKey) === null || $draft->normalized($toolKey) === null) {
            return redirect()->route($meta['route']);
        }

        try {
            $this->mergeMindfulnessProgress($request, $draft, $toolKey, $calculator);
        } catch (InvalidArgumentException $exception) {
            return redirect()->route($meta['route'].'.results')
                ->withErrors(['calculate' => $exception->getMessage()]);
        }

        return redirect()->route($meta['route'].'.results')
            ->with('status', 'Session updated. You can save it privately when you are ready.');
    }

    public function finish(Request $request, PsDraft $draft, PsRecorder $recorder)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if (! Auth::guard('user')->check()) {
            return redirect()->route('login');
        }
        if ($draft->result($toolKey) === null) {
            return redirect()->route($meta['route'].'.history');
        }

        $asDraft = $request->boolean('as_draft');

        try {
            $record = $recorder->store($toolKey, $draft, $asDraft);
        } catch (InvalidArgumentException|RuntimeException|QueryException) {
            return redirect()->route($meta['route'].'.history')
                ->withErrors(['save' => 'Your result could not be saved.']);
        }

        $draft->forget($toolKey);

        return redirect()->route($meta['route'].'.history.show', $record);
    }

    public function history()
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if (! Auth::guard('user')->check()) {
            return redirect()->route('login');
        }

        $items = PsToolResult::query()
            ->where('user_id', Auth::guard('user')->id())
            ->where('tool_key', $toolKey)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PAGE_SIZE)
            ->withQueryString();

        return view('frontend.sections.ps.history', [
            'tool' => $meta,
            'toolKey' => $toolKey,
            'items' => $items,
            'timezone' => self::HISTORY_TIMEZONE,
        ]);
    }

    public function show(PsToolResult $result)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        $this->authorizeRecord($result, $toolKey);

        return view('frontend.sections.ps.show', [
            'tool' => $meta,
            'toolKey' => $toolKey,
            'record' => $result,
            'result' => $result->outputs,
            'inputs' => $result->inputs,
            'editable' => false,
            'timezone' => self::HISTORY_TIMEZONE,
            'disclaimer' => PsCatalog::DISCLAIMER,
        ]);
    }

    public function destroy(PsToolResult $result)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        $this->authorizeRecord($result, $toolKey);
        $result->delete();

        return redirect()->route($meta['route'].'.history')
            ->with('status', 'Saved result deleted.');
    }

    public function recalculate(PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        if (! $this->isOpen($toolKey)) {
            abort(403);
        }
        $draft->forget($toolKey);

        return redirect()->route($meta['route']);
    }

    public function continueSaved(PsToolResult $result, PsDraft $draft)
    {
        $toolKey = $this->routeToolKey();
        $meta = $this->requireTool($toolKey);
        $this->authorizeRecord($result, $toolKey);

        $outputs = (array) $result->outputs;
        $inputs = (array) $result->inputs;

        // Replay a saved mindfulness session as a fresh attempt (new completion key).
        if ($toolKey === 'daily-mindfulness-calm') {
            unset($inputs['completed_seconds'], $inputs['completion_status'], $inputs['reflection']);
            try {
                $payload = app(PsCalculator::class)->calculate($toolKey, array_merge($inputs, [
                    'practice_id' => $inputs['practice_id'] ?? ($outputs['practice_id'] ?? ''),
                    'duration' => $inputs['duration'] ?? ($outputs['duration'] ?? 0),
                ]));
                $draft->store($toolKey, $payload['result'], $payload['normalized']);
            } catch (InvalidArgumentException) {
                $draft->store($toolKey, $outputs, $inputs);
            }

            return redirect()->route($meta['route'].'.results');
        }

        // Reuse the saved completion key so re-save updates the same record.
        $draft->store($toolKey, $outputs, $inputs, (string) $result->completion_key);

        // Saved routines with activity blocks open in the editable results view.
        if ($toolKey === 'child-routine-planner' && ! empty($outputs['blocks'])) {
            return redirect()->route($meta['route'].'.results');
        }

        return redirect()->route($meta['route']);
    }

    private function routeToolKey(): string
    {
        $route = request()->route();
        $toolKey = $route?->parameter('toolKey');
        if ((! is_string($toolKey) || $toolKey === '') && is_array($route?->defaults ?? null)) {
            $toolKey = $route->defaults['toolKey'] ?? null;
        }
        if (! is_string($toolKey) || $toolKey === '') {
            abort(404);
        }

        return $toolKey;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireTool(string $toolKey): array
    {
        $meta = PsCatalog::tool($toolKey);
        if (! $meta) {
            abort(404);
        }

        return $meta;
    }

    private function isOpen(string $toolKey): bool
    {
        try {
            $tool = Tool::query()->where('slug', $toolKey)->first();
        } catch (QueryException) {
            return false;
        }

        return $tool ? $tool->canLaunch() : false;
    }

    /**
     * @return array<int, string>
     */
    private function openSlugs(): array
    {
        try {
            return Tool::query()
                ->whereIn('slug', PsCatalog::toolKeys())
                ->get()
                ->filter(fn (Tool $tool) => $tool->canLaunch())
                ->pluck('slug')
                ->all();
        } catch (QueryException) {
            return [];
        }
    }

    private function authorizeRecord(PsToolResult $record, string $toolKey): void
    {
        if (! Auth::guard('user')->check()
            || (int) $record->user_id !== (int) Auth::guard('user')->id()
            || $record->tool_key !== $toolKey) {
            abort(403);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     * @return list<array<string, mixed>>
     */
    private function applyPlanChange(array $plans, Request $request): array
    {
        $action = (string) $request->input('plan_action', 'add');
        $allowed = ['add', 'update', 'delete', 'complete', 'reopen'];
        if (! in_array($action, $allowed, true)) {
            throw new InvalidArgumentException('That action plan change is not supported.');
        }

        $id = trim((string) $request->input('plan_id', ''));
        if ($action !== 'add' && $id === '') {
            throw new InvalidArgumentException('Choose an action plan first.');
        }

        if ($action === 'delete') {
            return array_values(array_filter($plans, fn ($plan) => ($plan['id'] ?? '') !== $id));
        }

        if ($action === 'complete' || $action === 'reopen') {
            $found = false;
            foreach ($plans as &$plan) {
                if (($plan['id'] ?? '') !== $id) {
                    continue;
                }
                $found = true;
                $plan['completed'] = $action === 'complete';
                $plan['completed_at'] = $action === 'complete' ? now()->toIso8601String() : null;
            }
            unset($plan);
            if (! $found) {
                throw new InvalidArgumentException('That action plan could not be found.');
            }

            return array_values($plans);
        }

        $text = trim((string) $request->input('plan_text', ''));
        if ($text === '' || mb_strlen($text) > 500) {
            throw new InvalidArgumentException('Write an action plan of 500 characters or fewer.');
        }
        $related = trim((string) $request->input('related_value', ''));
        if ($related !== '' && ! array_key_exists($related, PsContent::valueMappings())) {
            throw new InvalidArgumentException('Choose a value from your result, or leave it blank.');
        }
        $target = trim((string) $request->input('target_date', ''));
        if ($target !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $target)) {
            throw new InvalidArgumentException('Use a valid target date.');
        }

        if ($action === 'add') {
            $plans[] = [
                'id' => bin2hex(random_bytes(8)),
                'text' => $text,
                'related_value' => $related,
                'target_date' => $target !== '' ? $target : null,
                'completed' => false,
                'completed_at' => null,
            ];

            return array_values($plans);
        }

        $found = false;
        foreach ($plans as &$plan) {
            if (($plan['id'] ?? '') !== $id) {
                continue;
            }
            $found = true;
            $plan['text'] = $text;
            $plan['related_value'] = $related;
            $plan['target_date'] = $target !== '' ? $target : null;
        }
        unset($plan);
        if (! $found) {
            throw new InvalidArgumentException('That action plan could not be found.');
        }

        return array_values($plans);
    }

    private function mergeMindfulnessProgress(
        Request $request,
        PsDraft $draft,
        string $toolKey,
        ?PsCalculator $calculator = null
    ): void {
        $normalized = $draft->normalized($toolKey);
        $existing = $draft->result($toolKey);
        if (! is_array($normalized) || ! is_array($existing)) {
            throw new InvalidArgumentException('Start a practice before updating the session.');
        }

        $calculator ??= app(PsCalculator::class);
        $input = array_merge($normalized, [
            'practice_id' => $normalized['practice_id'] ?? ($existing['practice_id'] ?? ''),
            'duration' => $normalized['duration'] ?? ($existing['duration'] ?? 0),
            'state' => $normalized['state'] ?? ($existing['state'] ?? 'general_calm'),
            'practice' => $normalized['practice'] ?? ($existing['practice'] ?? ''),
            'completed_seconds' => $request->input('completed_seconds', $normalized['completed_seconds'] ?? 0),
            'completion_status' => $request->input('completion_status', $normalized['completion_status'] ?? 'ended_early'),
            'reflection' => $request->input('reflection', $normalized['reflection'] ?? ''),
        ]);

        $payload = $calculator->calculate($toolKey, $input);
        $draft->store(
            $toolKey,
            $payload['result'],
            $payload['normalized'],
            $draft->completionKey($toolKey)
        );
    }
}
