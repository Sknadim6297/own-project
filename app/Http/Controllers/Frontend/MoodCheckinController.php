<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\PsychologyMoodCheckin;
use App\Services\MoodCheckin;
use App\Services\MoodCheckinDraft;
use App\Services\MoodCheckinRecorder;
use App\Services\PsychologyHome;
use App\Support\Psychology\PsychologyCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class MoodCheckinController extends Controller
{
    /** @deprecated Use MoodFollowUpCatalog mood-specific prompts instead. Kept for reference only. */
    public const PROMPTS = [
        'Something good happened today',
        'Something is bothering me',
        'I am thinking about my future',
    ];

    private const HISTORY_PAGE_SIZE = 8;

    private const HISTORY_TIMEZONE = 'Asia/Kolkata';

    private const HISTORY_MIN_YEAR = 2000;

    public function create(MoodCheckin $checkin, MoodCheckinDraft $draft)
    {
        $open = $checkin->isOpen();

        return view('frontend.sections.mood-checkin', [
            'open' => $open,
            'moods' => $open ? $checkin->options() : [],
            'selected' => $open ? $draft->mood() : null,
            'hasFollowUpAnswers' => $open && $draft->hasFollowUpAnswers(),
        ]);
    }

    public function store(Request $request, MoodCheckin $checkin, MoodCheckinDraft $draft)
    {
        if (!$checkin->isOpen()) {
            abort(403);
        }

        $data = $request->validate([
            'mood' => ['required', 'string', Rule::in($checkin->keys())],
        ]);

        $draft->remember($data['mood']);

        return redirect()->route('tools.psychology.mood.emotions');
    }

    public function emotions(MoodCheckin $checkin, MoodCheckinDraft $draft)
    {
        $open = $checkin->isOpen();
        if ($open && $draft->mood() === null) {
            return redirect()->route('tools.psychology.mood');
        }

        $moodKey = $open ? $draft->mood() : null;
        $followUp = ($open && is_string($moodKey)) ? $checkin->followUpForMood($moodKey) : null;
        $selected = [];
        if ($open && is_string($moodKey)) {
            $selected = $checkin->filterEmotionsForMood($moodKey, $draft->emotions());
        }

        return view('frontend.sections.mood-emotions', [
            'open' => $open,
            'moodKey' => $moodKey,
            'groups' => ($open && is_string($moodKey)) ? $checkin->emotionGroups($moodKey) : [],
            'selected' => $selected,
            'minimum' => PsychologyCatalog::MIN_EMOTIONS,
            'limit' => PsychologyCatalog::MAX_EMOTIONS,
            'emotionHeading' => $followUp['emotion_heading'] ?? 'What emotions are you feeling?',
            'emotionLead' => $followUp['emotion_lead'] ?? 'Choose up to 6 emotions that describe how you feel right now.',
        ]);
    }

    public function storeEmotions(Request $request, MoodCheckin $checkin, MoodCheckinDraft $draft)
    {
        if (!$checkin->isOpen()) {
            abort(403);
        }

        $moodKey = $draft->mood();
        if ($moodKey === null) {
            return redirect()->route('tools.psychology.mood');
        }

        if ($request->has('emotion_mood') && $request->input('emotion_mood') !== $moodKey) {
            return redirect()->route('tools.psychology.mood.emotions')
                ->withErrors(['emotions' => 'Your mood changed. Choose emotions for your current mood.']);
        }

        $allowed = $checkin->emotionKeysForMood($moodKey);
        $data = $request->validate([
            'emotions' => ['required', 'array', 'min:'.PsychologyCatalog::MIN_EMOTIONS, 'max:'.PsychologyCatalog::MAX_EMOTIONS],
            'emotions.*' => ['string', 'distinct', Rule::in($allowed)],
        ], [
            'emotions.required' => 'Choose at least one emotion for your current mood.',
        ]);

        $draft->rememberEmotions(array_values($data['emotions']));

        return redirect()->route('tools.psychology.mood.reflection');
    }

    public function reflection(MoodCheckin $checkin, MoodCheckinDraft $draft)
    {
        $open = $checkin->isOpen();
        if ($open && $draft->mood() === null) {
            return redirect()->route('tools.psychology.mood');
        }
        if ($open && !$draft->hasEmotions()) {
            return redirect()->route('tools.psychology.mood.emotions');
        }

        $moodKey = $open ? $draft->mood() : null;
        $summary = ($open && is_string($moodKey))
            ? $checkin->summary($moodKey, $draft->emotions())
            : ['mood' => null, 'emotions' => []];
        $followUp = ($open && is_string($moodKey)) ? $checkin->followUpForMood($moodKey) : null;

        return view('frontend.sections.mood-reflection', [
            'open' => $open,
            'moodKey' => $moodKey,
            'moodLabel' => $summary['mood'],
            'emotionChips' => $summary['emotions'],
            'reflection' => $open ? ($draft->reflection() ?? '') : '',
            'held' => $open && $draft->reflectionHeld(),
            'selectionToken' => $draft->reflectionSelectionToken(),
            'limit' => PsychologyCatalog::REFLECTION_MAX,
            'prompts' => $followUp['reflection_prompts'] ?? self::PROMPTS,
            'reflectionQuestion' => $followUp['reflection_question'] ?? 'What made you feel this way today?',
        ]);
    }

    public function storeReflection(Request $request, MoodCheckin $checkin, MoodCheckinDraft $draft)
    {
        if (!$checkin->isOpen()) {
            abort(403);
        }

        if ($draft->mood() === null) {
            return redirect()->route('tools.psychology.mood');
        }

        if (!$draft->hasEmotions()) {
            return redirect()->route('tools.psychology.mood.emotions');
        }

        if ($request->has('reflection_selection') && $request->input('reflection_selection') !== $draft->reflectionSelectionToken()) {
            return redirect()->route('tools.psychology.mood.emotions')
                ->withErrors(['emotions' => 'Your selections changed. Review them before saving.']);
        }

        $action = $request->validate([
            'action' => ['required', 'string', Rule::in(['save', 'skip'])],
        ]);

        if ($action['action'] === 'skip') {
            $draft->skipReflection();
            $reflection = null;
        } else {
            $data = $request->validate([
                'reflection' => ['nullable', 'string', 'max:'.PsychologyCatalog::REFLECTION_MAX],
            ]);
            $text = str_replace("\0", '', (string) ($data['reflection'] ?? ''));
            $reflection = trim($text) === '' ? null : $text;
            $draft->rememberReflection($reflection ?? '');
        }

        if (!Auth::guard('user')->check()) {
            $draft->markAwaitingLogin();
            session(['url.intended' => route('tools.psychology.mood.finish')]);

            return redirect()->route('login');
        }

        return $this->completeDraft($checkin, $draft, $reflection);
    }

    public function finish(MoodCheckin $checkin, MoodCheckinDraft $draft, MoodCheckinRecorder $recorder)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.mood.finish')]);

            return redirect()->route('login');
        }

        $draft->claimForCurrentUser();
        if (!$checkin->isOpen()) {
            abort(403);
        }
        if (!$draft->awaitingLogin()) {
            return redirect()->route('tools.psychology');
        }

        return $this->completeDraft($checkin, $draft, $draft->reflection());
    }

    public function history(Request $request, MoodCheckin $moods)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.mood.history')]);

            return redirect()->route('login');
        }

        $page = $this->historyPage($request);
        if ($page === null) {
            return redirect()->route('tools.psychology.mood.history');
        }

        $stats = $this->historyStats($moods);
        $selectedDate = $this->historyDate($request);
        $month = $selectedDate?->startOfMonth() ?? $this->historyMonth($request);

        $entries = null;
        $items = [];
        if ($selectedDate === null && $stats['total'] > 0) {
            $entries = PsychologyMoodCheckin::query()
                ->where('user_id', Auth::guard('user')->id())
                ->orderByDesc('checked_in_at')
                ->orderByDesc('id')
                ->paginate(self::HISTORY_PAGE_SIZE, ['*'], 'page', $page);

            if ($entries->currentPage() > $entries->lastPage()) {
                return redirect()->route('tools.psychology.mood.history', $entries->lastPage() > 1
                    ? ['page' => $entries->lastPage()]
                    : []);
            }

            $items = $entries->getCollection()->map(fn (PsychologyMoodCheckin $record) => $this->historyItem($record, $moods))->all();
        }

        $calendar = null;
        $dayItems = [];
        if ($stats['total'] > 0) {
            $monthItems = PsychologyMoodCheckin::query()
                ->where('user_id', Auth::guard('user')->id())
                ->whereBetween('checked_in_at', [
                    $month->setTimezone(config('app.timezone')),
                    $month->endOfMonth()->setTimezone(config('app.timezone')),
                ])
                ->orderByDesc('checked_in_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (PsychologyMoodCheckin $record) => $this->historyItem($record, $moods))
                ->groupBy('date');

            if ($selectedDate !== null) {
                $dayItems = $monthItems->get($selectedDate->toDateString(), collect())->all();
            }

            $calendar = $this->historyCalendar($month, $monthItems, $selectedDate, $stats['first'], $moods);
        }

        return view('frontend.sections.mood-history', [
            'items' => $items,
            'entries' => $entries,
            'total' => $stats['total'],
            'stats' => $stats['total'] > 0 ? $stats : null,
            'calendar' => $calendar,
            'selectedDate' => $selectedDate ? [
                'value' => $selectedDate->toDateString(),
                'label' => $selectedDate->format('j M Y'),
            ] : null,
            'dayItems' => $dayItems,
        ]);
    }

    private function historyItem(PsychologyMoodCheckin $record, MoodCheckin $moods): array
    {
        $summary = $moods->summary($record->mood_key, $record->emotion_keys ?? []);
        $at = $record->checked_in_at->timezone(self::HISTORY_TIMEZONE);

        return [
            'moodKey' => $record->mood_key,
            'mood' => $summary['mood'] ?? 'Saved check-in',
            'emotions' => $summary['emotions'],
            'reflection' => $record->reflection,
            'when' => $at->format('j M Y, g:i A'),
            'datetime' => $at->toIso8601String(),
            'date' => $at->toDateString(),
        ];
    }

    private function historyCalendar(CarbonImmutable $month, Collection $monthItems, ?CarbonImmutable $selected, ?string $first, MoodCheckin $moods): array
    {
        $today = CarbonImmutable::now(self::HISTORY_TIMEZONE)->startOfDay();
        $labels = collect($moods->options())->pluck('label', 'key');

        $weeks = [];
        $index = 0;
        $day = $month->startOfWeek(CarbonImmutable::SUNDAY);
        $last = $month->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY);
        while ($day <= $last) {
            $date = $day->toDateString();
            $cell = ['day' => $day->day, 'date' => $date, 'inMonth' => $day->month === $month->month];
            if ($cell['inMonth']) {
                $logged = $monthItems->get($date);
                $cell += [
                    'label' => $day->format('j F Y'),
                    'mood' => $logged?->first()['moodKey'],
                    'moodLabel' => $logged ? ($labels[$logged->first()['moodKey']] ?? $logged->first()['mood']) : null,
                    'count' => $logged?->count() ?? 0,
                    'today' => $day->equalTo($today),
                    'selected' => $selected?->equalTo($day) ?? false,
                ];
            }
            $weeks[intdiv($index++, 7)][] = $cell;
            $day = $day->addDay();
        }

        $min = CarbonImmutable::create(self::HISTORY_MIN_YEAR, 1, 1, 0, 0, 0, self::HISTORY_TIMEZONE);
        $max = $today->addYear()->endOfYear()->startOfMonth();
        $oldest = $first
            ? CarbonImmutable::parse($first, config('app.timezone'))->timezone(self::HISTORY_TIMEZONE)->startOfMonth()
            : $month;
        $from = $oldest->min($month)->max($min);
        $to = $today->startOfMonth()->max($month);
        $options = [];
        for ($option = $to; $option >= $from; $option = $option->subMonth()) {
            $options[] = ['value' => $option->format('Y-m'), 'label' => $option->format('M Y')];
        }

        $prev = $month->subMonth();
        $next = $month->addMonth();

        return [
            'value' => $month->format('Y-m'),
            'label' => $month->format('M Y'),
            'prev' => $prev >= $min ? ['value' => $prev->format('Y-m'), 'label' => $prev->format('F Y')] : null,
            'next' => $next <= $max ? ['value' => $next->format('Y-m'), 'label' => $next->format('F Y')] : null,
            'options' => $options,
            'weekdays' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
            'weeks' => $weeks,
            'legend' => $labels->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
        ];
    }

    private function historyStats(MoodCheckin $moods): array
    {
        $owned = fn () => PsychologyMoodCheckin::query()->where('user_id', Auth::guard('user')->id());
        $counts = $owned()
            ->selectRaw('mood_key, COUNT(*) as total, MAX(checked_in_at) as latest, MIN(checked_in_at) as earliest')
            ->groupBy('mood_key')
            ->get();
        $labels = collect($moods->options())->pluck('label', 'key');
        $order = $labels->keys()->flip();

        $mix = $counts
            ->filter(fn ($row) => $labels->has($row->mood_key))
            ->sortBy(fn ($row) => $order[$row->mood_key])
            ->map(fn ($row) => [
                'key' => $row->mood_key,
                'label' => $labels[$row->mood_key],
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
        $top = $counts
            ->filter(fn ($row) => $labels->has($row->mood_key))
            ->sort(fn ($a, $b) => [(int) $b->total, (string) $b->latest] <=> [(int) $a->total, (string) $a->latest])
            ->first();

        return [
            'total' => (int) $counts->sum('total'),
            'week' => $owned()->where('checked_in_at', '>=', now()->subDays(7))->count(),
            'top' => $top ? ['key' => $top->mood_key, 'label' => $labels[$top->mood_key], 'count' => (int) $top->total] : null,
            'mix' => $mix,
            'first' => $counts->min('earliest'),
        ];
    }

    public function saved(string $checkin, MoodCheckin $moods, PsychologyHome $home)
    {
        $userId = Auth::guard('user')->id();
        $record = $userId
            ? PsychologyMoodCheckin::query()->where('completion_key', $checkin)->where('user_id', $userId)->first()
            : null;

        if (!$record) {
            return redirect()->route('tools.psychology');
        }

        $summary = $moods->summary($record->mood_key, $record->emotion_keys ?? []);

        return view('frontend.sections.mood-complete', [
            'moodKey' => $record->mood_key,
            'checkedAt' => $record->checked_in_at?->copy()->timezone(self::HISTORY_TIMEZONE),
            'mood' => $summary['mood'],
            'emotions' => $summary['emotions'],
            'reflection' => $record->reflection,
            'tip' => $summary['tip'] ?? null,
            'psychologistsUrl' => $home->psychologistsUrl(),
        ]);
    }

    private function completeDraft(MoodCheckin $checkin, MoodCheckinDraft $draft, ?string $reflection)
    {
        if (!$checkin->isOpen()) {
            abort(403);
        }

        if ($reflection !== null && trim($reflection) === '') {
            $reflection = null;
        }

        $mood = $draft->mood();
        if (is_string($mood) && $draft->hasEmotions()) {
            $emotions = $draft->emotions();
            $valid = $checkin->filterEmotionsForMood($mood, $emotions);
            if ($valid !== $emotions || $valid === []) {
                $draft->rememberEmotions($valid);

                return redirect()->route('tools.psychology.mood.emotions')
                    ->withErrors(['emotions' => $valid === []
                        ? 'Choose at least one emotion for your current mood.'
                        : 'Some emotions no longer match your mood. Review your selections before saving.']);
            }
        }

        try {
            $record = app(MoodCheckinRecorder::class)->store($draft, $reflection);
        } catch (InvalidArgumentException) {
            return redirect()->route('tools.psychology.mood');
        } catch (QueryException|RuntimeException) {
            return redirect()->route('tools.psychology.mood.reflection')
                ->withErrors(['reflection' => 'We couldn\'t save this check-in. Your note is still here.']);
        }

        $draft->forget();

        return redirect()->route('tools.psychology.mood.complete', ['checkin' => $record->completion_key]);
    }

    private function historyPage(Request $request): ?int
    {
        $page = $request->query('page', '1');
        if (is_int($page)) {
            $page = (string) $page;
        }
        if (!is_string($page) || !preg_match('/^[1-9][0-9]{0,4}$/', $page)) {
            return null;
        }

        return (int) $page;
    }

    private function historyMonth(Request $request): CarbonImmutable
    {
        $current = CarbonImmutable::now(self::HISTORY_TIMEZONE)->startOfMonth();
        $value = $request->query('month');
        if (!is_string($value) || !preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $match)) {
            return $current;
        }

        $year = (int) $match[1];
        if ($year < self::HISTORY_MIN_YEAR || $year > $current->year + 1) {
            return $current;
        }

        return CarbonImmutable::create($year, (int) $match[2], 1, 0, 0, 0, self::HISTORY_TIMEZONE);
    }

    private function historyDate(Request $request): ?CarbonImmutable
    {
        $value = $request->query('date');
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)
            || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }

        $year = (int) $match[1];
        if ($year < self::HISTORY_MIN_YEAR || $year > CarbonImmutable::now(self::HISTORY_TIMEZONE)->year + 1) {
            return null;
        }

        return CarbonImmutable::create($year, (int) $match[2], (int) $match[3], 0, 0, 0, self::HISTORY_TIMEZONE);
    }
}
