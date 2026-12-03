<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PsToolResult;
use App\Models\Tool;
use App\Models\User;
use App\Services\Ps\PsCalculator;
use App\Services\Ps\PsRecorder;
use App\Support\ParentingSpirituality\PsCatalog;
use App\Support\ParentingSpirituality\PsContent;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Mobile Parenting & Spirituality tools — same PsCalculator logic as the website.
 * Guests may calculate; save / history / delete require Sanctum auth.
 */
class PsToolApiController extends Controller
{
    /** @var array<string, string> */
    public const ROUTE_TO_TOOL = [
        'stress-check' => 'parenting-stress-check',
        'routine-planner' => 'child-routine-planner',
        'conversation-guide' => 'parent-child-conversation-guide',
        'mindfulness' => 'daily-mindfulness-calm',
        'values-finder' => 'purpose-values-finder',
    ];

    public function options(string $slug): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $meta = PsCatalog::tool($toolKey) ?? [];

        $payload = [
            'status' => 'success',
            'open' => $this->toolIsOpen($toolKey),
            'login_required_to_save' => true,
            'tool_key' => $toolKey,
            'route_slug' => $slug,
            'name' => $meta['name'] ?? $toolKey,
            'description' => $meta['description'] ?? '',
            'content_version' => PsCatalog::CONTENT_VERSION,
            'disclaimer' => PsCatalog::DISCLAIMER,
        ];

        if ($toolKey === 'parenting-stress-check') {
            $payload['stress_questions'] = PsContent::stressQuestions();
            $payload['scale'] = ['min' => 1, 'max' => 5];
        }

        if ($toolKey === 'child-routine-planner') {
            $payload['routine_age_presets'] = PsContent::routineAgePresets();
            $payload['activity_suggestions'] = PsContent::routineActivitySuggestions();
            $payload['planner_modes'] = ['auto', 'manual'];
            $payload['day_types'] = ['school', 'holiday'];
        }

        if ($toolKey === 'parent-child-conversation-guide') {
            $payload['situations'] = $this->conversationSituations();
            $payload['age_bands'] = [
                ['value' => '5-7', 'label' => 'Ages 5–7'],
                ['value' => '8-12', 'label' => 'Ages 8–12'],
                ['value' => '13-17', 'label' => 'Ages 13–17'],
            ];
            $payload['goals'] = [
                ['value' => 'understand', 'label' => 'Understand their perspective'],
                ['value' => 'boundary', 'label' => 'Set a boundary without escalating'],
                ['value' => 'reassure', 'label' => 'Reassure and stay connected'],
                ['value' => 'repair', 'label' => 'Repair after conflict'],
            ];
        }

        if ($toolKey === 'daily-mindfulness-calm') {
            $payload['mindfulness_catalogue'] = PsContent::mindfulnessCatalogueForApi();
            $payload['mindfulness_categories'] = PsContent::mindfulnessSelectionCategories();
            $payload['duration_labels'] = PsContent::mindfulnessDurationLabels();
        }

        if ($toolKey === 'purpose-values-finder') {
            $payload['value_pairs'] = PsContent::valuePairs();
        }

        return response()->json($payload);
    }

    public function calculate(Request $request, string $slug, PsCalculator $calculator): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $this->assertOpen($toolKey);

        $data = $request->validate($this->validationRules($toolKey, false));
        $input = $this->extractInput($toolKey, $data, $request);

        try {
            $payload = $calculator->calculate($toolKey, $input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['calculate' => $e->getMessage()]);
        }

        $completionKey = isset($data['completion_key']) && is_string($data['completion_key'])
            ? strtolower($data['completion_key'])
            : (string) Str::uuid();

        return response()->json([
            'status' => 'success',
            'completion_key' => $completionKey,
            'tool_key' => $toolKey,
            'inputs' => $payload['normalized'],
            'result' => $payload['result'],
        ]);
    }

    public function save(Request $request, string $slug, PsCalculator $calculator, PsRecorder $recorder): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);
        $this->assertOpen($toolKey);
        Auth::guard('user')->setUser($user);

        $data = $request->validate($this->validationRules($toolKey, true));
        $input = $this->extractInput($toolKey, $data, $request);

        try {
            $payload = $calculator->calculate($toolKey, $input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['calculate' => $e->getMessage()]);
        }

        if ($toolKey === 'purpose-values-finder') {
            $existing = PsToolResult::query()
                ->where('completion_key', strtolower($data['completion_key']))
                ->where('user_id', $user->id)
                ->where('tool_key', $toolKey)
                ->first();
            if ($existing !== null) {
                $prior = is_array($existing->outputs) ? $existing->outputs : [];
                if (! empty($prior['user_plans']) && is_array($prior['user_plans'])) {
                    $payload['result']['user_plans'] = $prior['user_plans'];
                }
            }
        }

        $record = $recorder->storePayload(
            (int) $user->id,
            $toolKey,
            strtolower($data['completion_key']),
            $payload['result'],
            $payload['normalized'],
            $request->boolean('as_draft')
        );

        return response()->json([
            'status' => 'success',
            'created' => $record->wasRecentlyCreated,
            'saved_result' => $this->presentRecord($record),
        ], $record->wasRecentlyCreated ? 201 : 200);
    }

    public function history(Request $request, string $slug): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);

        $paginator = PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(10);

        $items = collect($paginator->items())
            ->map(fn (PsToolResult $row) => $this->presentHistoryItem($row))
            ->values();

        return response()->json([
            'status' => 'success',
            'tool_key' => $toolKey,
            'results' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $slug, int $id): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);
        $record = PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->find($id);

        if ($record === null) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Saved result not found.',
            ], 404));
        }

        return response()->json([
            'status' => 'success',
            'saved_result' => $this->presentRecord($record),
        ]);
    }

    public function destroy(Request $request, string $slug, int $id): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);
        $record = PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->find($id);

        if ($record === null) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Saved result not found.',
            ], 404));
        }

        $record->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Saved result deleted.',
        ]);
    }

    /**
     * Re-run child-routine-planner with edited timeline blocks (website updateSchedule parity).
     * Guests may recalculate; persistence still goes through save().
     */
    public function updateSchedule(Request $request, PsCalculator $calculator): JsonResponse
    {
        $toolKey = 'child-routine-planner';
        $this->assertOpen($toolKey);

        $data = $request->validate([
            'completion_key' => ['sometimes', 'nullable', 'uuid'],
            'inputs' => ['sometimes', 'array'],
            'blocks' => ['required'],
        ]);

        $blocksRaw = $data['blocks'];
        if (is_string($blocksRaw)) {
            $decoded = json_decode($blocksRaw, true);
            $blocks = is_array($decoded) ? $decoded : null;
        } else {
            $blocks = is_array($blocksRaw) ? $blocksRaw : null;
        }

        if ($blocks === null) {
            throw ValidationException::withMessages([
                'blocks' => 'Could not read the edited schedule. Please try again.',
            ]);
        }

        $base = is_array($data['inputs'] ?? null) ? $data['inputs'] : [];

        if ($base === [] && ! empty($data['completion_key']) && $request->user() instanceof User) {
            $user = $this->customer($request);
            $saved = PsToolResult::query()
                ->where('user_id', $user->id)
                ->where('tool_key', $toolKey)
                ->where('completion_key', strtolower($data['completion_key']))
                ->first();
            if ($saved !== null && is_array($saved->inputs)) {
                $base = $saved->inputs;
            }
        }

        if ($base === []) {
            throw ValidationException::withMessages([
                'inputs' => 'Provide the original planner inputs (or a saved completion_key) with the edited blocks.',
            ]);
        }

        $input = array_merge($base, [
            'blocks' => $blocks,
            'schedule_customized' => true,
        ]);

        try {
            $payload = $calculator->calculate($toolKey, $input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['calculate' => $e->getMessage()]);
        }

        $completionKey = isset($data['completion_key']) && is_string($data['completion_key'])
            ? strtolower($data['completion_key'])
            : (string) Str::uuid();

        return response()->json([
            'status' => 'success',
            'completion_key' => $completionKey,
            'tool_key' => $toolKey,
            'inputs' => $payload['normalized'],
            'result' => $payload['result'],
        ]);
    }

    public function sessionProgress(Request $request, PsCalculator $calculator): JsonResponse
    {
        $toolKey = 'daily-mindfulness-calm';
        $this->assertOpen($toolKey);

        $data = $request->validate([
            'completion_key' => ['sometimes', 'nullable', 'uuid'],
            'practice_id' => ['sometimes', 'nullable', 'string'],
            'duration' => ['sometimes', 'nullable', 'integer'],
            'state' => ['sometimes', 'nullable', 'string'],
            'practice' => ['sometimes', 'nullable', 'string'],
            'completed_seconds' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'completion_status' => ['sometimes', 'nullable', 'string'],
            'reflection' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $base = [];
        if (! empty($data['completion_key']) && $request->user() instanceof User) {
            $user = $this->customer($request);
            $saved = PsToolResult::query()
                ->where('user_id', $user->id)
                ->where('tool_key', $toolKey)
                ->where('completion_key', strtolower($data['completion_key']))
                ->first();
            if ($saved !== null && is_array($saved->inputs)) {
                $base = $saved->inputs;
            }
        }

        $merged = array_merge($base, array_filter([
            'practice_id' => $data['practice_id'] ?? null,
            'duration' => $data['duration'] ?? null,
            'state' => $data['state'] ?? null,
            'practice' => $data['practice'] ?? null,
        ], static fn ($v) => $v !== null && $v !== ''));

        if ($request->has('inputs') && is_array($request->input('inputs'))) {
            $merged = array_merge($merged, $request->input('inputs'));
        }

        $merged['completed_seconds'] = $request->input('completed_seconds', $merged['completed_seconds'] ?? 0);
        $merged['completion_status'] = $request->input('completion_status', $merged['completion_status'] ?? 'ended_early');
        $merged['reflection'] = $request->input('reflection', $merged['reflection'] ?? '');

        if ($merged === [] || (! isset($merged['practice_id']) && ! isset($merged['state']))) {
            throw ValidationException::withMessages([
                'session' => 'Provide practice inputs from calculate, or a saved completion_key.',
            ]);
        }

        try {
            $payload = $calculator->calculate($toolKey, $merged);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['calculate' => $e->getMessage()]);
        }

        $completionKey = isset($data['completion_key']) && is_string($data['completion_key'])
            ? strtolower($data['completion_key'])
            : (string) Str::uuid();

        return response()->json([
            'status' => 'success',
            'completion_key' => $completionKey,
            'tool_key' => $toolKey,
            'inputs' => $payload['normalized'],
            'result' => $payload['result'],
        ]);
    }

    public function updatePlans(Request $request): JsonResponse
    {
        $toolKey = 'purpose-values-finder';
        $user = $this->customer($request);
        $this->assertOpen($toolKey);

        $data = $request->validate([
            'result_id' => ['required', 'integer', 'min:1'],
            'plan_action' => ['sometimes', 'string'],
            'plan_id' => ['sometimes', 'nullable', 'string'],
            'plan_text' => ['sometimes', 'nullable', 'string', 'max:500'],
            'related_value' => ['sometimes', 'nullable', 'string'],
            'target_date' => ['sometimes', 'nullable', 'string'],
        ]);

        $record = PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->find($data['result_id']);

        if ($record === null) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Saved result not found.',
            ], 404));
        }

        $outputs = is_array($record->outputs) ? $record->outputs : [];

        try {
            $outputs['user_plans'] = $this->applyPlanChange((array) ($outputs['user_plans'] ?? []), $request);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['plans' => $e->getMessage()]);
        }

        $record->outputs = $outputs;
        $record->save();

        return response()->json([
            'status' => 'success',
            'saved_result' => $this->presentRecord($record->fresh()),
        ]);
    }

    private function toolKey(string $slug): string
    {
        if (! isset(self::ROUTE_TO_TOOL[$slug])) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Unknown Parenting & Spirituality tool.',
            ], 404));
        }

        return self::ROUTE_TO_TOOL[$slug];
    }

    /**
     * @return array<string, mixed>
     */
    private function validationRules(string $toolKey, bool $forSave): array
    {
        $rules = match ($toolKey) {
            'parenting-stress-check' => array_merge(
                [],
                collect(PsContent::stressQuestions())
                    ->mapWithKeys(fn (array $q) => ['q'.$q['id'] => ['required', 'integer']])
                    ->all()
            ),
            'child-routine-planner' => [
                'child_age' => ['required', 'integer'],
                'planner_mode' => ['sometimes', 'nullable', 'string'],
                'day_type' => ['sometimes', 'nullable', 'string'],
                'age_group' => ['sometimes', 'nullable', 'string'],
                'wake_time' => ['sometimes', 'nullable', 'string'],
                'bed_time' => ['sometimes', 'nullable', 'string'],
                'school_start' => ['sometimes', 'nullable', 'string'],
                'school_end' => ['sometimes', 'nullable', 'string'],
                'study_minutes' => ['sometimes', 'nullable', 'integer'],
                'play_minutes' => ['sometimes', 'nullable', 'integer'],
                'screen_minutes' => ['sometimes', 'nullable', 'integer'],
                'family_minutes' => ['sometimes', 'nullable', 'integer'],
                'commute_minutes' => ['sometimes', 'nullable', 'integer'],
                'tuition_start' => ['sometimes', 'nullable', 'string'],
                'tuition_minutes' => ['sometimes', 'nullable', 'integer'],
                'lunch_time' => ['sometimes', 'nullable', 'string'],
                'preferences' => ['sometimes', 'nullable', 'string'],
                'extra_activities' => ['sometimes', 'nullable'],
                'blocks' => ['sometimes', 'nullable', 'array'],
                'schedule_customized' => ['sometimes', 'boolean'],
            ],
            'parent-child-conversation-guide' => [
                'situation' => ['required', 'string'],
                'age_band' => ['required', 'string'],
                'goal' => ['required', 'string'],
                'context' => ['required', 'string', 'min:10', 'max:1000'],
            ],
            'daily-mindfulness-calm' => [
                'practice_id' => ['sometimes', 'nullable', 'string'],
                'duration' => ['required', 'integer'],
                'state' => ['sometimes', 'nullable', 'string'],
                'practice' => ['sometimes', 'nullable', 'string'],
                'completed_seconds' => ['sometimes', 'nullable', 'integer'],
                'completion_status' => ['sometimes', 'nullable', 'string'],
                'reflection' => ['sometimes', 'nullable', 'string', 'max:500'],
            ],
            'purpose-values-finder' => array_merge(
                collect(PsContent::valuePairs())
                    ->mapWithKeys(fn (array $pair) => ['q'.$pair['q'] => ['required', 'string']])
                    ->all(),
                [
                    'want_more' => ['sometimes', 'nullable', 'string', 'max:500'],
                ]
            ),
            default => [],
        };

        $rules['completion_key'] = $forSave
            ? ['required', 'uuid']
            : ['sometimes', 'nullable', 'uuid'];

        if ($forSave) {
            $rules['as_draft'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractInput(string $toolKey, array $data, Request $request): array
    {
        unset($data['completion_key'], $data['as_draft']);

        if ($toolKey === 'child-routine-planner' && $request->has('blocks')) {
            $data['blocks'] = $request->input('blocks');
        }

        return $data;
    }

    /**
     * @return list<array{value:string,label:string}>
     */
    private function conversationSituations(): array
    {
        $labels = [];
        foreach (PsContent::conversationGuides() as $row) {
            $key = $row['situation'] ?? '';
            if ($key !== '' && ! isset($labels[$key])) {
                $labels[$key] = $row['situation_label'] ?? $key;
            }
        }

        $allowed = ['screen_time', 'studies', 'anger', 'friends', 'confidence', 'discipline'];
        $out = [];
        foreach ($allowed as $value) {
            $out[] = [
                'value' => $value,
                'label' => $labels[$value] ?? str_replace('_', ' ', ucfirst($value)),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRecord(PsToolResult $record): array
    {
        $inputs = is_array($record->inputs) ? $record->inputs : [];
        $outputs = is_array($record->outputs) ? $record->outputs : [];

        return [
            'id' => (int) $record->id,
            'tool_key' => $record->tool_key,
            'completion_key' => $record->completion_key,
            'title' => $record->title,
            'is_draft' => (bool) $record->is_draft,
            'summary' => (string) ($record->summary ?? ''),
            'inputs' => $inputs,
            'result' => $outputs,
            'created_at' => optional($record->created_at)?->toIso8601String(),
            'updated_at' => optional($record->updated_at)?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentHistoryItem(PsToolResult $record): array
    {
        $outputs = is_array($record->outputs) ? $record->outputs : [];
        $inputs = is_array($record->inputs) ? $record->inputs : [];

        $item = [
            'id' => (int) $record->id,
            'tool_key' => $record->tool_key,
            'title' => $record->title,
            'is_draft' => (bool) $record->is_draft,
            'summary' => (string) ($record->summary ?? ($outputs['summary'] ?? '')),
            'updated_at' => optional($record->updated_at)?->toIso8601String(),
        ];

        // Mindfulness history sync fields — same saved row the website history page shows.
        if ($record->tool_key === 'daily-mindfulness-calm') {
            $item['practice_id'] = (string) ($outputs['practice_id'] ?? $inputs['practice_id'] ?? '');
            $item['practice_name'] = (string) ($outputs['practice_name'] ?? $outputs['practice'] ?? $inputs['practice'] ?? '');
            $item['duration'] = (int) ($outputs['duration'] ?? $inputs['duration'] ?? 0);
            $item['completion_status'] = (string) ($outputs['completion_status'] ?? $inputs['completion_status'] ?? '');
            $item['completed_seconds'] = (int) ($outputs['completed_seconds'] ?? $inputs['completed_seconds'] ?? 0);
            $item['target_seconds'] = (int) ($outputs['target_seconds'] ?? (($item['duration'] > 0) ? $item['duration'] * 60 : 0));
        }

        // Parenting Stress Check history sync — level, score, areas needing more care.
        if ($record->tool_key === 'parenting-stress-check') {
            $item['level'] = (string) ($outputs['level'] ?? '');
            $item['score'] = isset($outputs['score']) ? (int) $outputs['score'] : null;
            $careAreas = [];
            foreach (($outputs['pressure_areas'] ?? []) as $area) {
                if (! is_array($area)) {
                    continue;
                }
                $label = trim((string) ($area['label'] ?? $area['area'] ?? ''));
                if ($label !== '') {
                    $careAreas[] = $label;
                }
            }
            if ($careAreas === []) {
                foreach (($outputs['attention_areas'] ?? []) as $area) {
                    if (! is_array($area)) {
                        continue;
                    }
                    $label = trim((string) ($area['area'] ?? ''));
                    if ($label !== '') {
                        $careAreas[] = $label;
                    }
                }
            }
            $item['care_areas'] = array_values(array_unique($careAreas));
            $item['pressure_areas'] = array_values(array_filter(
                is_array($outputs['pressure_areas'] ?? null) ? $outputs['pressure_areas'] : [],
                'is_array'
            ));
            $item['attention_areas'] = array_values(array_filter(
                is_array($outputs['attention_areas'] ?? null) ? $outputs['attention_areas'] : [],
                'is_array'
            ));
        }

        return $item;
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    private function toolIsOpen(string $toolKey): bool
    {
        try {
            $tool = Tool::query()->where('slug', $toolKey)->first();
        } catch (\Throwable) {
            return true;
        }

        if (! $tool) {
            return true;
        }

        return $tool->canLaunch();
    }

    private function assertOpen(string $toolKey): void
    {
        if (! $this->toolIsOpen($toolKey)) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'This tool is not available right now.',
            ], 403));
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
}