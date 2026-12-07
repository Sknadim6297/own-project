<?php

namespace App\Services;

use App\Models\PsychologyGratitudeEntry;
use App\Models\Tool;
use App\Models\ToolConfigItem;
use App\Support\Psychology\PsychologyCatalog;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

class GratitudeJournal
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const HISTORY_PREVIEW_SIZE = 1;

    public const HISTORY_PAGE_SIZE = 5;

    public function isOpen(): bool
    {
        $tool = $this->tool();

        if (!$tool) {
            return true;
        }

        return !in_array($tool->status, ['inactive', 'unavailable'], true);
    }

    /**
     * @return array<int, array{key: string, label: string, hint: ?string, question: ?string, order: int}>
     */
    public function cards(): array
    {
        $configured = $this->configuredCards();
        $items = [];

        foreach (PsychologyCatalog::cards() as $card) {
            $key = $card['item_key'];
            $row = $configured->get($key);
            if ($row && !$row->is_active) {
                continue;
            }

            $items[] = [
                'key' => $key,
                'label' => filled($row?->label) ? $row->label : $card['label'],
                'hint' => filled($row?->hint) ? $row->hint : ($card['hint'] ?? null),
                'question' => filled($row?->detail) ? $row->detail : ($card['detail'] ?? null),
                'order' => $row?->display_order ?? $card['display_order'],
            ];
        }

        usort($items, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return array_slice($items, 0, PsychologyCatalog::GRATITUDE_CARDS);
    }

    /**
     * @return array<int, string>
     */
    public function cardKeys(): array
    {
        return array_column($this->cards(), 'key');
    }

    public function todayLabel(): string
    {
        return now(self::TIMEZONE)->format('l, j F Y');
    }

    /**
     * @return array<int, array{key: string, label: string, emoji: string, difficult: bool}>
     */
    public static function feelings(): array
    {
        return [
            ['key' => 'happy', 'label' => 'Happy', 'emoji' => '😊', 'difficult' => false],
            ['key' => 'calm', 'label' => 'Calm', 'emoji' => '😌', 'difficult' => false],
            ['key' => 'grateful', 'label' => 'Grateful', 'emoji' => '🙏', 'difficult' => false],
            ['key' => 'excited', 'label' => 'Excited', 'emoji' => '🤩', 'difficult' => false],
            ['key' => 'proud', 'label' => 'Proud', 'emoji' => '💪', 'difficult' => false],
            ['key' => 'loved', 'label' => 'Loved', 'emoji' => '🥰', 'difficult' => false],
            ['key' => 'hopeful', 'label' => 'Hopeful', 'emoji' => '✨', 'difficult' => false],
            ['key' => 'tired', 'label' => 'Tired', 'emoji' => '😴', 'difficult' => true],
            ['key' => 'worried', 'label' => 'Worried', 'emoji' => '😟', 'difficult' => true],
            ['key' => 'stressed', 'label' => 'Stressed', 'emoji' => '😣', 'difficult' => true],
            ['key' => 'sad', 'label' => 'Sad', 'emoji' => '😔', 'difficult' => true],
            ['key' => 'angry', 'label' => 'Angry', 'emoji' => '😠', 'difficult' => true],
            ['key' => 'lonely', 'label' => 'Lonely', 'emoji' => '🥺', 'difficult' => true],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function feelingKeys(): array
    {
        return array_column(self::feelings(), 'key');
    }

    /**
     * @return array<int, array{count: int, title: string, description: string}>
     */
    public static function milestones(): array
    {
        return [
            ['count' => 5, 'title' => 'First handful', 'description' => 'Your first 5 notes of gratitude. A lovely start!'],
            ['count' => 15, 'title' => 'Half a jar', 'description' => '15 notes! Your jar is half full of good moments.'],
            ['count' => 30, 'title' => 'First jar full', 'description' => 'You filled a whole jar with 30 good moments.'],
            ['count' => 60, 'title' => 'Two jars full', 'description' => '60 notes of gratitude. This is becoming a habit.'],
            ['count' => 100, 'title' => '100 good moments', 'description' => '100 notes! Look back at all the good in your life.'],
            ['count' => 200, 'title' => 'Gratitude champion', 'description' => '200 notes. You notice the good every day.'],
            ['count' => 365, 'title' => 'A year of gratitude', 'description' => '365 notes. A full year of good moments. Truly inspiring.'],
        ];
    }

    /**
     * @return array{streak: int, days_written: int, total_entries: int, notes: int, week: array<int, array{date: string, day: string, has_entry: bool, is_today: bool}>}
     */
    public function dashboard(int $userId): array
    {
        $dates = [];
        $notes = 0;
        $totalEntries = 0;

        if ($userId > 0) {
            foreach (PsychologyGratitudeEntry::query()
                ->where('user_id', $userId)
                ->cursor() as $entry) {
                $totalEntries++;
                $dates[$entry->written_at->timezone(self::TIMEZONE)->toDateString()] = true;
                foreach ([$entry->something_good_today, $entry->someone_i_appreciate, $entry->something_about_myself] as $answer) {
                    if (is_string($answer) && trim($answer) !== '') {
                        $notes++;
                    }
                }
            }
        }

        $today = Carbon::now(self::TIMEZONE)->toDateString();
        $streakDate = Carbon::now(self::TIMEZONE)->startOfDay();
        if (!isset($dates[$today])) {
            $streakDate->subDay();
        }
        $streak = 0;
        while (isset($dates[$streakDate->toDateString()])) {
            $streak++;
            $streakDate->subDay();
        }

        $weekStart = Carbon::now(self::TIMEZONE)->startOfDay()->subDays(6);
        $week = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $date = $weekStart->copy()->addDays($offset);
            $key = $date->toDateString();
            $week[] = [
                'date' => $key,
                'day' => $date->format('D'),
                'has_entry' => isset($dates[$key]),
                'is_today' => $key === $today,
            ];
        }

        return [
            'streak' => $streak,
            'days_written' => count($dates),
            'total_entries' => $totalEntries,
            'notes' => $notes,
            'week' => $week,
        ];
    }

    /**
     * @param  array<int, array{key: string, label: string, hint: ?string, question: ?string, order: int}>|null  $cards
     * @return array{when: string, datetime: string, cards: array<int, array{key: string, label: string, prompt: string, answer: ?string, skipped: bool}>, feelings: array<int, array{key: string, label: string, emoji: string, difficult: bool}>}
     */
    public function presentSaved(PsychologyGratitudeEntry $entry, ?array $cards = null): array
    {
        $at = $entry->written_at->timezone(self::TIMEZONE);
        $definitions = $cards ?? $this->cards();
        $answers = [
            'something-good-today' => $entry->something_good_today,
            'someone-i-appreciate' => $entry->someone_i_appreciate,
            'something-about-myself' => $entry->something_about_myself,
        ];

        $presentedCards = [];
        foreach ($definitions as $card) {
            $raw = $answers[$card['key']] ?? null;
            $answer = is_string($raw) && trim($raw) !== '' ? $raw : null;
            $presentedCards[] = [
                'key' => $card['key'],
                'label' => $card['label'],
                'prompt' => self::historyPrompt($card['key'], $card['label']),
                'answer' => $answer,
                'skipped' => $answer === null,
            ];
        }

        if ($presentedCards === []) {
            foreach (PsychologyCatalog::cards() as $card) {
                $raw = $answers[$card['item_key']] ?? null;
                $answer = is_string($raw) && trim($raw) !== '' ? $raw : null;
                $presentedCards[] = [
                    'key' => $card['item_key'],
                    'label' => $card['label'],
                    'prompt' => self::historyPrompt($card['item_key'], $card['label']),
                    'answer' => $answer,
                    'skipped' => $answer === null,
                ];
            }
        }

        return [
            'when' => $at->format('l, j F Y'),
            'datetime' => $at->toIso8601String(),
            'cards' => $presentedCards,
            'feelings' => $this->presentFeelings($entry),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, emoji: string, difficult: bool}>
     */
    private function presentFeelings(PsychologyGratitudeEntry $entry): array
    {
        $selected = is_array($entry->feelings) ? $entry->feelings : [];

        return array_values(array_filter(
            self::feelings(),
            fn (array $feeling) => in_array($feeling['key'], $selected, true)
        ));
    }

    /**
     * @return array{label: string, datetime: string, answer: string}|null
     */
    public function randomMemory(int $userId, int $excludeEntryId): ?array
    {
        $entry = PsychologyGratitudeEntry::query()
            ->where('user_id', $userId)
            ->where('id', '<>', $excludeEntryId)
            ->where(function ($query) {
                $query->where(fn ($answer) => $answer->whereNotNull('something_good_today')->where('something_good_today', '<>', ''))
                    ->orWhere(fn ($answer) => $answer->whereNotNull('someone_i_appreciate')->where('someone_i_appreciate', '<>', ''))
                    ->orWhere(fn ($answer) => $answer->whereNotNull('something_about_myself')->where('something_about_myself', '<>', ''));
            })
            ->inRandomOrder()
            ->first();

        if (!$entry) {
            return null;
        }

        $saved = $this->presentSaved($entry);
        foreach ($saved['cards'] as $card) {
            if (!$card['skipped']) {
                return [
                    'label' => $card['label'],
                    'datetime' => $entry->written_at->timezone(self::TIMEZONE)->toIso8601String(),
                    'answer' => (string) $card['answer'],
                ];
            }
        }

        return null;
    }

    public function totalEntries(int $userId): int
    {
        return PsychologyGratitudeEntry::query()->where('user_id', $userId)->count();
    }

    public function daysInMonth(int $userId, string $month): int
    {
        return count($this->entryDatesInMonth($userId, $month));
    }

    /**
     * @return array<int, string> Y-m-d dates in TIMEZONE
     */
    public function entryDatesInMonth(int $userId, string $month): array
    {
        [$start, $end] = $this->monthBounds($month);

        return PsychologyGratitudeEntry::query()
            ->where('user_id', $userId)
            ->where('written_at', '>=', $start)
            ->where('written_at', '<', $end)
            ->orderBy('written_at')
            ->get(['written_at'])
            ->map(fn (PsychologyGratitudeEntry $entry) => $entry->written_at->timezone(self::TIMEZONE)->format('Y-m-d'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{
     *     month: string,
     *     label: string,
     *     previous: string,
     *     next: string,
     *     weeks: array<int, array<int, array{day: ?int, date: ?string, has_entry: bool, is_today: bool, entry_id: ?int}>>
     * }
     */
    public function calendar(int $userId, string $month): array
    {
        $cursor = Carbon::createFromFormat('Y-m', $month, self::TIMEZONE)->startOfMonth();
        [$start, $end] = $this->monthBounds($month);
        $marked = [];
        foreach (PsychologyGratitudeEntry::query()
            ->where('user_id', $userId)
            ->where('written_at', '>=', $start)
            ->where('written_at', '<', $end)
            ->orderByDesc('written_at')
            ->orderByDesc('id')
            ->get(['id', 'written_at']) as $entry) {
            $date = $entry->written_at->timezone(self::TIMEZONE)->toDateString();
            $marked[$date] ??= (int) $entry->id;
        }
        $today = now(self::TIMEZONE)->toDateString();
        // Monday-first: dayOfWeekIso 1=Mon … 7=Sun
        $startPad = ((int) $cursor->dayOfWeekIso) - 1;
        $daysInMonth = $cursor->daysInMonth;
        $cells = [];

        for ($i = 0; $i < $startPad; $i++) {
            $cells[] = ['day' => null, 'date' => null, 'has_entry' => false, 'is_today' => false, 'entry_id' => null];
        }

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = $cursor->copy()->day($day)->toDateString();
            $cells[] = [
                'day' => $day,
                'date' => $date,
                'has_entry' => isset($marked[$date]),
                'is_today' => $date === $today,
                'entry_id' => $marked[$date] ?? null,
            ];
        }

        while (count($cells) % 7 !== 0) {
            $cells[] = ['day' => null, 'date' => null, 'has_entry' => false, 'is_today' => false, 'entry_id' => null];
        }

        return [
            'month' => $month,
            'label' => $cursor->format('F Y'),
            'previous' => $cursor->copy()->subMonth()->format('Y-m'),
            'next' => $cursor->copy()->addMonth()->format('Y-m'),
            'weeks' => array_chunk($cells, 7),
        ];
    }

    public function paginateHistory(int $userId, int $page, int $perPage = self::HISTORY_PAGE_SIZE): LengthAwarePaginator
    {
        return PsychologyGratitudeEntry::query()
            ->where('user_id', $userId)
            ->orderByDesc('written_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function historyPageForEntry(
        int $userId,
        int $entryId,
        int $perPage = self::HISTORY_PREVIEW_SIZE
    ): ?int
    {
        $entry = PsychologyGratitudeEntry::query()
            ->where('user_id', $userId)
            ->whereKey($entryId)
            ->first(['id', 'written_at']);

        if (!$entry) {
            return null;
        }

        $entriesBefore = PsychologyGratitudeEntry::query()
            ->where('user_id', $userId)
            ->where(function ($query) use ($entry) {
                $query->where('written_at', '>', $entry->written_at)
                    ->orWhere(function ($query) use ($entry) {
                        $query->where('written_at', $entry->written_at)
                            ->where('id', '>', $entry->id);
                    });
            })
            ->count();

        return intdiv($entriesBefore, $perPage) + 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentHistoryCard(PsychologyGratitudeEntry $entry): array
    {
        $at = $entry->written_at->timezone(self::TIMEZONE);
        $summary = $this->presentSaved($entry);
        $answered = array_values(array_filter(
            $summary['cards'],
            fn (array $card) => !$card['skipped']
        ));

        return [
            'id' => $entry->id,
            'when' => $at->format('D, j M'),
            'datetime' => $at->toIso8601String(),
            'categories' => array_column($answered, 'label'),
            'cards' => $answered,
            'feelings' => $summary['feelings'],
            'answered_count' => count($answered),
        ];
    }

    private static function historyPrompt(string $key, string $fallback): string
    {
        $prompts = [
            'something-good-today' => 'What made you smile today?',
            'someone-i-appreciate' => 'Who made your day better?',
            'something-about-myself' => 'What strength helped you today?',
        ];

        return $prompts[$key] ?? $fallback;
    }

    private function monthBounds(string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month, self::TIMEZONE)->startOfMonth();
        $end = $start->copy()->addMonth();

        return [$start->clone()->timezone(config('app.timezone')), $end->clone()->timezone(config('app.timezone'))];
    }

    private function configuredCards()
    {
        try {
            $tool = $this->tool();
            if (!$tool || !Schema::hasTable('tool_config_items')) {
                return collect();
            }

            return ToolConfigItem::query()
                ->where('tool_id', $tool->id)
                ->where('group_key', 'gratitude_card')
                ->get()
                ->keyBy('item_key');
        } catch (QueryException) {
            return collect();
        }
    }

    private function tool(): ?Tool
    {
        try {
            if (!Schema::hasTable('tools')) {
                return null;
            }

            return Tool::query()->where('slug', 'gratitude-journal')->first();
        } catch (QueryException) {
            return null;
        }
    }
}
