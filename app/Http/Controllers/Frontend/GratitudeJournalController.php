<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\PsychologyGratitudeEntry;
use App\Services\GratitudeDraft;
use App\Services\GratitudeJournal;
use App\Services\GratitudeRecorder;
use App\Services\PsychologyHome;
use App\Support\Psychology\PsychologyCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class GratitudeJournalController extends Controller
{
    public function create(GratitudeJournal $journal, GratitudeDraft $draft)
    {
        return $this->composeView($journal, $draft->answers(), [
            'editing' => false,
            'entry' => null,
            'feelings' => $draft->feelings(),
            'formAction' => route('tools.psychology.gratitude.store'),
            'backUrl' => route('tools.psychology'),
            'heading' => 'Gratitude Journal',
            'lead' => \App\Support\Tools\ToolPageLeads::for('gratitude-journal') ?? 'Reflect on meaningful moments and build a regular gratitude practice.',
            'submitLabel' => 'Finish & Save',
            'showDate' => true,
        ]);
    }

    public function store(Request $request, GratitudeJournal $journal, GratitudeDraft $draft)
    {
        if (!$journal->isOpen()) {
            abort(403);
        }

        $answers = $this->validatedAnswers($request, $journal);
        if ($answers instanceof \Illuminate\Http\RedirectResponse) {
            return $answers;
        }

        $feelings = $this->validatedFeelings($request);
        if ($feelings instanceof \Illuminate\Http\RedirectResponse) {
            return $feelings;
        }

        $draft->remember($answers, $feelings);

        if (!Auth::guard('user')->check()) {
            $draft->markAwaitingLogin();
            session(['url.intended' => route('tools.psychology.gratitude.finish')]);

            return redirect()->route('login');
        }

        return $this->completeDraft($draft);
    }

    public function finish(GratitudeJournal $journal, GratitudeDraft $draft)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.finish')]);

            return redirect()->route('login');
        }

        $draft->claimForCurrentUser();
        if (!$journal->isOpen()) {
            abort(403);
        }
        if (!$draft->awaitingLogin()) {
            return redirect()->route('tools.psychology.gratitude');
        }

        return $this->completeDraft($draft);
    }

    public function saved(string $entry, GratitudeJournal $journal, PsychologyHome $home)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.complete', $entry)]);

            return redirect()->route('login');
        }

        if (!preg_match('/^[0-9a-fA-F-]{36}$/', $entry)) {
            return redirect()->route('tools.psychology.gratitude');
        }

        $record = PsychologyGratitudeEntry::query()
            ->where('completion_key', $entry)
            ->where('user_id', Auth::guard('user')->id())
            ->first();

        if (!$record) {
            return redirect()->route('tools.psychology.gratitude');
        }

        $summary = $journal->presentSaved($record);
        $dashboard = $journal->dashboard((int) $record->user_id);
        $answeredCount = count(array_filter($summary['cards'], fn (array $card) => !$card['skipped']));
        $milestone = null;
        if ((int) session()->pull('gratitude_new_entry_id') === (int) $record->id) {
            $previousNotes = max(0, $dashboard['notes'] - $answeredCount);
            foreach (GratitudeJournal::milestones() as $candidate) {
                if ($previousNotes < $candidate['count'] && $dashboard['notes'] >= $candidate['count']) {
                    $milestone = $candidate;
                    break;
                }
            }
        }

        return view('frontend.sections.gratitude-complete', [
            'entry' => $record,
            'when' => $summary['when'],
            'datetime' => $summary['datetime'],
            'cards' => $summary['cards'],
            'feelings' => $summary['feelings'],
            'dashboard' => $dashboard,
            'milestones' => GratitudeJournal::milestones(),
            'milestone' => $milestone,
            'jarNumber' => max(1, (int) ceil($dashboard['notes'] / 30)),
            'notesInJar' => $dashboard['notes'] > 0 ? (($dashboard['notes'] - 1) % 30) + 1 : 0,
            'memory' => $journal->randomMemory((int) $record->user_id, (int) $record->id),
            'needsCare' => collect($summary['feelings'])->contains('difficult', true),
            'psychologistsUrl' => $home->psychologistsUrl(),
        ]);
    }

    public function download()
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.download')]);

            return redirect()->route('login');
        }

        $userId = (int) Auth::guard('user')->id();
        $journal = app(GratitudeJournal::class);
        $cards = $journal->cards();

        return response()->streamDownload(function () use ($journal, $userId, $cards) {
            echo "MY GRATITUDE JOURNAL · YuktiOne\n\n";

            foreach (PsychologyGratitudeEntry::query()
                ->where('user_id', $userId)
                ->orderByDesc('written_at')
                ->orderByDesc('id')
                ->cursor() as $entry) {
                $saved = $journal->presentSaved($entry, $cards);
                $labels = array_column($saved['feelings'], 'label');
                echo $saved['when'].($labels === [] ? '' : '  (Feeling: '.implode(', ', $labels).')')."\n";

                foreach ($saved['cards'] as $card) {
                    if (!$card['skipped']) {
                        echo '  • '.$card['label'].': '.$card['answer']."\n";
                    }
                }
                echo "\n";
            }
        }, 'gratitude-journal.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function history(Request $request, GratitudeJournal $journal)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.history')]);

            return redirect()->route('login');
        }

        $page = $this->historyPage($request);
        if ($page === null) {
            return redirect()->route('tools.psychology.gratitude.history', $this->historyQueryParams($request, false));
        }

        $month = $this->historyMonth($request);
        if ($request->filled('month') && $month === null) {
            return redirect()->route('tools.psychology.gratitude.history', $this->historyQueryParams($request, false, [
                'month' => now(GratitudeJournal::TIMEZONE)->format('Y-m'),
            ]));
        }
        $month ??= now(GratitudeJournal::TIMEZONE)->format('Y-m');

        $userId = (int) Auth::guard('user')->id();
        $selectedEntryId = null;
        $requestedEntryId = $request->query('entry');

        if ($requestedEntryId !== null) {
            $selectedEntryId = is_int($requestedEntryId) || is_string($requestedEntryId)
                ? filter_var($requestedEntryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;

            if ($selectedEntryId === false) {
                return redirect()->route(
                    'tools.psychology.gratitude.history',
                    $this->historyQueryParams($request, false, ['month' => $month])
                );
            }

            $selectedEntryId = (int) $selectedEntryId;
            $selectedEntryPage = $journal->historyPageForEntry(
                $userId,
                $selectedEntryId,
                GratitudeJournal::HISTORY_PREVIEW_SIZE
            );
            if ($selectedEntryPage === null) {
                return redirect()->route(
                    'tools.psychology.gratitude.history',
                    $this->historyQueryParams($request, false, ['month' => $month])
                );
            }

            if ($selectedEntryPage !== $page) {
                return redirect()->route('tools.psychology.gratitude.history', [
                    'month' => $month,
                    'page' => $selectedEntryPage,
                    'entry' => $selectedEntryId,
                ]);
            }
        }

        $entries = $journal->paginateHistory($userId, $page, GratitudeJournal::HISTORY_PREVIEW_SIZE)
            ->appends($this->historyQueryParams($request, true, ['month' => $month]));

        if ($entries->currentPage() > $entries->lastPage()) {
            return redirect()->route(
                'tools.psychology.gratitude.history',
                $this->historyQueryParams($request, true, [
                    'month' => $month,
                    'page' => max(1, $entries->lastPage()),
                ])
            );
        }

        $items = $entries->getCollection()
            ->map(fn (PsychologyGratitudeEntry $entry) => $journal->presentHistoryCard($entry))
            ->all();

        return view('frontend.sections.gratitude-history', [
            'totalEntries' => $journal->totalEntries($userId),
            'daysThisMonth' => $journal->daysInMonth($userId, $month),
            'dashboard' => $journal->dashboard($userId),
            'milestones' => GratitudeJournal::milestones(),
            'calendar' => $journal->calendar($userId, $month),
            'items' => $items,
            'entries' => $entries,
            'selectedEntryId' => $selectedEntryId,
            'hasAny' => $journal->totalEntries($userId) > 0,
            'month' => $month,
        ]);
    }

    public function historyAll(Request $request, GratitudeJournal $journal)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.history.all')]);

            return redirect()->route('login');
        }

        $page = $this->historyPage($request);
        if ($page === null) {
            return redirect()->route('tools.psychology.gratitude.history.all');
        }

        $userId = (int) Auth::guard('user')->id();
        $entries = $journal->paginateHistory($userId, $page);

        if ($entries->currentPage() > $entries->lastPage()) {
            return redirect()->route('tools.psychology.gratitude.history.all', [
                'page' => max(1, $entries->lastPage()),
            ]);
        }

        $items = $entries->getCollection()
            ->map(fn (PsychologyGratitudeEntry $entry) => $journal->presentHistoryCard($entry))
            ->all();

        return view('frontend.sections.gratitude-history-all', [
            'items' => $items,
            'entries' => $entries,
            'hasAny' => $journal->totalEntries($userId) > 0,
        ]);
    }

    public function show(int $entry, GratitudeJournal $journal)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.show', $entry)]);

            return redirect()->route('login');
        }

        $record = $this->ownedEntry($entry);
        if (!$record) {
            return redirect()->route('tools.psychology.gratitude.history');
        }

        $summary = $journal->presentSaved($record);

        return view('frontend.sections.gratitude-entry', [
            'entry' => $record,
            'when' => $summary['when'],
            'datetime' => $summary['datetime'],
            'cards' => $summary['cards'],
            'feelings' => $summary['feelings'],
        ]);
    }

    public function edit(int $entry, GratitudeJournal $journal)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.edit', $entry)]);

            return redirect()->route('login');
        }

        $record = $this->ownedEntry($entry);
        if (!$record) {
            return redirect()->route('tools.psychology.gratitude.history');
        }

        $defaults = [
            'something-good-today' => $record->something_good_today ?? '',
            'someone-i-appreciate' => $record->someone_i_appreciate ?? '',
            'something-about-myself' => $record->something_about_myself ?? '',
        ];
        $answers = old('answers', $defaults);
        if (!is_array($answers)) {
            $answers = $defaults;
        }
        $feelings = old('feelings', is_array($record->feelings) ? $record->feelings : []);
        if (!is_array($feelings)) {
            $feelings = [];
        }

        return $this->composeView($journal, $answers, [
            'editing' => true,
            'entry' => $record,
            'feelings' => $feelings,
            'formAction' => route('tools.psychology.gratitude.update', $record->id),
            'backUrl' => route('tools.psychology.gratitude.show', $record->id),
            'heading' => 'Edit gratitude entry',
            'lead' => 'Update your private gratitude notes. Your original entry date stays the same.',
            'submitLabel' => 'Save changes',
            'showDate' => false,
        ]);
    }

    public function update(Request $request, int $entry, GratitudeJournal $journal)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.edit', $entry)]);

            return redirect()->route('login');
        }

        if (!$journal->isOpen()) {
            abort(403);
        }

        $record = $this->ownedEntry($entry);
        if (!$record) {
            return redirect()->route('tools.psychology.gratitude.history');
        }

        $answers = $this->validatedAnswers($request, $journal);
        if ($answers instanceof \Illuminate\Http\RedirectResponse) {
            return $answers;
        }

        $feelings = $this->validatedFeelings($request);
        if ($feelings instanceof \Illuminate\Http\RedirectResponse) {
            return $feelings;
        }

        try {
            app(GratitudeRecorder::class)->update($record, $answers, $feelings);
        } catch (InvalidArgumentException) {
            return back()->withInput()->withErrors([
                'answers' => 'Please fill in at least one card before saving.',
            ]);
        } catch (QueryException|RuntimeException) {
            return back()->withInput()->withErrors([
                'answers' => 'We couldn\'t save this entry. Your answers are still here.',
            ]);
        }

        return redirect()
            ->route('tools.psychology.gratitude.show', $record->id)
            ->with('status', 'Your gratitude entry was updated.');
    }

    public function destroy(int $entry)
    {
        if (!Auth::guard('user')->check()) {
            session(['url.intended' => route('tools.psychology.gratitude.show', $entry)]);

            return redirect()->route('login');
        }

        $record = $this->ownedEntry($entry);
        if (!$record) {
            return redirect()->route('tools.psychology.gratitude.history');
        }

        try {
            app(GratitudeRecorder::class)->delete($record);
        } catch (InvalidArgumentException) {
            return redirect()->route('tools.psychology.gratitude.history');
        }

        return redirect()
            ->route('tools.psychology.gratitude.history')
            ->with('status', 'Your gratitude entry was deleted.');
    }

    /**
     * @param  array<string, string>  $answers
     * @param  array<string, mixed>  $meta
     */
    private function composeView(GratitudeJournal $journal, array $answers, array $meta)
    {
        $open = $journal->isOpen();
        $cards = $open ? $journal->cards() : [];
        $userId = (int) Auth::guard('user')->id();
        $selectedFeelings = old('feelings', $meta['feelings'] ?? []);
        if (!is_array($selectedFeelings)) {
            $selectedFeelings = [];
        }
        $selectedFeelings = array_values(array_filter(
            $selectedFeelings,
            fn ($key) => is_string($key) && in_array($key, GratitudeJournal::feelingKeys(), true)
        ));

        return view('frontend.sections.gratitude-write', [
            'open' => $open,
            'cards' => $cards,
            'answers' => $answers,
            'feelingOptions' => GratitudeJournal::feelings(),
            'selectedFeelings' => $selectedFeelings,
            'dashboard' => $journal->dashboard($userId),
            'today' => $journal->todayLabel(),
            'answerMax' => PsychologyCatalog::GRATITUDE_ANSWER_MAX,
            'minAnswered' => PsychologyCatalog::GRATITUDE_MIN_ANSWERED,
            'editing' => $meta['editing'],
            'entry' => $meta['entry'],
            'formAction' => $meta['formAction'],
            'backUrl' => $meta['backUrl'],
            'heading' => $meta['heading'],
            'lead' => $meta['lead'],
            'submitLabel' => $meta['submitLabel'],
            'showDate' => $meta['showDate'],
        ]);
    }

    /**
     * @return array<string, string>|\Illuminate\Http\RedirectResponse
     */
    private function validatedAnswers(Request $request, GratitudeJournal $journal)
    {
        $allowed = $journal->cardKeys();
        if ($allowed === []) {
            $allowed = PsychologyCatalog::cardKeys();
        }

        $data = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:'.PsychologyCatalog::GRATITUDE_ANSWER_MAX],
        ]);

        $answers = [];
        foreach ($allowed as $key) {
            $raw = $data['answers'][$key] ?? '';
            if (!is_string($raw)) {
                continue;
            }
            $text = trim(str_replace("\0", '', $raw));
            if ($text !== '') {
                $answers[$key] = $text;
            }
        }

        if (count($answers) < PsychologyCatalog::GRATITUDE_MIN_ANSWERED) {
            return back()->withInput()->withErrors([
                'answers' => 'Please fill in at least one card before saving.',
            ]);
        }

        return $answers;
    }

    /**
     * @return array<int, string>|\Illuminate\Http\RedirectResponse
     */
    private function validatedFeelings(Request $request)
    {
        $data = $request->validate([
            'feelings' => ['nullable', 'array', 'max:3'],
            'feelings.*' => ['required', 'string', 'distinct', Rule::in(GratitudeJournal::feelingKeys())],
        ]);

        return array_values($data['feelings'] ?? []);
    }

    private function completeDraft(GratitudeDraft $draft)
    {
        try {
            $record = app(GratitudeRecorder::class)->store($draft);
        } catch (InvalidArgumentException) {
            return redirect()->route('tools.psychology.gratitude')
                ->withErrors(['answers' => 'Please fill in at least one card before saving.']);
        } catch (QueryException|RuntimeException) {
            return redirect()->route('tools.psychology.gratitude')
                ->withInput()
                ->withErrors(['answers' => 'We couldn\'t save this entry. Your answers are still here.']);
        }

        $draft->forget();
        if ($record->wasRecentlyCreated) {
            session()->flash('gratitude_new_entry_id', (int) $record->id);
        }

        return redirect()->route('tools.psychology.gratitude.complete', [
            'entry' => $record->completion_key,
        ]);
    }

    private function ownedEntry(int $entry): ?PsychologyGratitudeEntry
    {
        return PsychologyGratitudeEntry::query()
            ->where('id', $entry)
            ->where('user_id', Auth::guard('user')->id())
            ->first();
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

    private function historyMonth(Request $request): ?string
    {
        $month = $request->query('month');
        if (!is_string($month) || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return null;
        }

        return $month;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function historyQueryParams(Request $request, bool $includePage, array $overrides = []): array
    {
        $params = [];
        $month = array_key_exists('month', $overrides)
            ? $overrides['month']
            : ($this->historyMonth($request) ?? now(GratitudeJournal::TIMEZONE)->format('Y-m'));

        if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $params['month'] = $month;
        }

        if ($includePage) {
            $page = $overrides['page'] ?? $request->query('page');
            if (is_int($page) || (is_string($page) && preg_match('/^[1-9][0-9]{0,4}$/', $page))) {
                $params['page'] = (int) $page;
            }
        } elseif (array_key_exists('page', $overrides)) {
            $params['page'] = (int) $overrides['page'];
        }

        return $params;
    }
}
