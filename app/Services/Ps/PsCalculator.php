<?php

namespace App\Services\Ps;

use App\Support\ParentingSpirituality\PsCatalog;
use App\Support\ParentingSpirituality\PsContent;
use InvalidArgumentException;

class PsCalculator
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{normalized: array<string, mixed>, result: array<string, mixed>}
     */
    public function calculate(string $toolKey, array $input): array
    {
        return match ($toolKey) {
            'parenting-stress-check' => $this->stressCheck($input),
            'child-routine-planner' => $this->routinePlanner($input),
            'parent-child-conversation-guide' => $this->conversationGuide($input),
            'daily-mindfulness-calm' => $this->mindfulness($input),
            'purpose-values-finder' => $this->valuesFinder($input),
            default => throw new InvalidArgumentException('Unknown Parenting & Spirituality tool.'),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{normalized: array<string, mixed>, result: array<string, mixed>}
     */
    private function stressCheck(array $input): array
    {
        $questions = PsContent::stressQuestions();
        $answers = [];
        $adjusted = [];
        $byArea = [];

        foreach ($questions as $q) {
            $key = 'q'.$q['id'];
            $raw = isset($input[$key]) ? (int) $input[$key] : 0;
            if ($raw < 1 || $raw > 5) {
                throw new InvalidArgumentException('Please answer all eight questions on a 1–5 scale.');
            }
            $score = $q['reverse'] ? (6 - $raw) : $raw;
            $answers[$key] = $raw;
            $adjusted[$key] = $score;
            $byArea[$q['area']] = $score;
        }

        $total = array_sum($adjusted);
        $minimum = 8;
        $maximum = 40;
        $normalizedScore = (int) round((($total - $minimum) / ($maximum - $minimum)) * 100);
        $normalizedScore = max(0, min(100, $normalizedScore));

        $level = $normalizedScore <= 33 ? 'Low' : ($normalizedScore <= 66 ? 'Moderate' : 'High');

        $groups = PsContent::stressAreaGroups();
        $groupScores = [];
        foreach ($groups as $groupKey => $areas) {
            $vals = [];
            foreach ($areas as $area) {
                if (isset($byArea[$area])) {
                    $vals[] = $byArea[$area];
                }
            }
            $groupScores[$groupKey] = $vals === [] ? 0.0 : array_sum($vals) / count($vals);
        }
        arsort($groupScores);

        $areaLabelMap = [
            'overload' => 'Overload',
            'exhaustion' => 'Exhaustion',
            'guilt_patience' => 'Guilt / Patience',
            'support_recovery' => 'Support / Recovery',
        ];

        $pressureAreas = [];
        $actions = PsContent::stressActions();
        $count = 0;
        foreach ($groupScores as $groupKey => $avg) {
            if ($count >= 3) {
                break;
            }
            $representative = $groups[$groupKey][0];
            // Prefer the highest individual area inside the group for action copy.
            $bestArea = $representative;
            $bestScore = -1;
            foreach ($groups[$groupKey] as $area) {
                if (($byArea[$area] ?? 0) > $bestScore) {
                    $bestScore = $byArea[$area];
                    $bestArea = $area;
                }
            }
            $action = $actions[$bestArea] ?? null;
            $pressureAreas[] = [
                'group' => $groupKey,
                'label' => $areaLabelMap[$groupKey] ?? $bestArea,
                'area' => $bestArea,
                'average' => round($avg, 2),
                'action_title' => $action['title'] ?? '',
                'action_content' => $action['content'] ?? '',
            ];
            $count++;
        }

        $showSupport = $normalizedScore >= 67 || (($answers['q5'] ?? 5) <= 2 && ($answers['q8'] ?? 1) >= 4);

        $allAreas = PsContent::stressPressureAreas();
        $areaScores = [];
        $answerDetails = [];
        foreach ($questions as $q) {
            $key = 'q'.$q['id'];
            $raw = $answers[$key];
            $labels = PsContent::stressLabelsForQuestion($q);
            $adjustedScore = $adjusted[$key];
            $areaScores[] = [
                'area' => $q['area'],
                'question_id' => $q['id'],
                'raw' => $raw,
                'adjusted' => $adjustedScore,
                'label' => $labels[$raw] ?? (string) $raw,
                'needs_attention' => $adjustedScore >= 4,
                'lower_pressure' => $adjustedScore <= 2,
            ];
            $answerDetails[$key] = [
                'raw' => $raw,
                'label' => $labels[$raw] ?? (string) $raw,
                'area' => $q['area'],
                'reverse' => (bool) $q['reverse'],
                'adjusted' => $adjustedScore,
            ];
        }

        usort($areaScores, fn ($a, $b) => $b['adjusted'] <=> $a['adjusted']);
        $attentionAreas = array_values(array_filter($areaScores, fn ($row) => $row['needs_attention']));
        $lowerPressureAreas = array_values(array_filter($areaScores, fn ($row) => $row['lower_pressure']));

        $normalized = $answers;
        $result = [
            'tool_key' => 'parenting-stress-check',
            'content_version' => PsCatalog::CONTENT_VERSION,
            'score' => $normalizedScore,
            'raw_total' => $total,
            'level' => $level,
            'pressure_area_count' => count($allAreas),
            'all_pressure_areas' => $allAreas,
            'area_scores' => $areaScores,
            'attention_areas' => $attentionAreas,
            'lower_pressure_areas' => $lowerPressureAreas,
            'answer_details' => $answerDetails,
            'pressure_areas' => $pressureAreas,
            'show_support_option' => $showSupport,
            'disclaimer' => PsCatalog::DISCLAIMER,
            'summary' => sprintf('Stress level: %s (%d/100)', $level, $normalizedScore),
        ];

        return compact('normalized', 'result');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{normalized: array<string, mixed>, result: array<string, mixed>}
     */
    private function routinePlanner(array $input): array
    {
        $age = (int) ($input['child_age'] ?? 0);
        if ($age < 3 || $age > 18) {
            throw new InvalidArgumentException('Please enter a child age between 3 and 18.');
        }

        $mode = strtolower(trim((string) ($input['planner_mode'] ?? 'auto')));
        if (! in_array($mode, ['auto', 'manual'], true)) {
            $mode = 'auto';
        }

        $dayType = strtolower(trim((string) ($input['day_type'] ?? 'school')));
        if (! in_array($dayType, ['school', 'holiday'], true)) {
            $dayType = 'school';
        }

        $ageGroup = trim((string) ($input['age_group'] ?? ''));
        $presets = PsContent::routineAgePresets();
        $matchedPreset = null;
        if ($ageGroup !== '' && isset($presets[$ageGroup])) {
            $matchedPreset = $presets[$ageGroup];
        } else {
            foreach ($presets as $key => $preset) {
                if ($age >= $preset['min'] && $age <= $preset['max']) {
                    $ageGroup = $key;
                    $matchedPreset = $preset;
                    break;
                }
            }
        }

        // Auto mode fills missing preference minutes from the age preset.
        if ($mode === 'auto' && $matchedPreset !== null) {
            foreach (['study' => 'study_minutes', 'play' => 'play_minutes', 'screen' => 'screen_minutes', 'family' => 'family_minutes'] as $presetKey => $inputKey) {
                if (! isset($input[$inputKey]) || $input[$inputKey] === '' || $input[$inputKey] === null) {
                    $input[$inputKey] = $matchedPreset[$presetKey];
                }
            }
            if (empty($input['wake_time'])) {
                $input['wake_time'] = $matchedPreset['wake'];
            }
            if (empty($input['bed_time'])) {
                $input['bed_time'] = $matchedPreset['bed'];
            }
            if ($dayType === 'school') {
                if (empty($input['school_start'])) {
                    $input['school_start'] = $matchedPreset['school_start'];
                }
                if (empty($input['school_end'])) {
                    $input['school_end'] = $matchedPreset['school_end'];
                }
            }
        }

        $wake = $this->parseTime($input['wake_time'] ?? null, 'Wake time');
        $bed = $this->parseTime($input['bed_time'] ?? null, 'Bedtime');

        if ($bed <= $wake) {
            throw new InvalidArgumentException('Bedtime must be after wake time.');
        }

        $schoolStart = null;
        $schoolEnd = null;
        if ($dayType === 'school') {
            $schoolStart = $this->parseTime($input['school_start'] ?? null, 'School start');
            $schoolEnd = $this->parseTime($input['school_end'] ?? null, 'School end');
            if ($schoolEnd <= $schoolStart) {
                throw new InvalidArgumentException('School end must be after school start.');
            }
            if ($schoolStart < $wake || $schoolEnd > $bed) {
                throw new InvalidArgumentException('School timing must sit between wake and bedtime.');
            }
        }

        $study = max(0, (int) ($input['study_minutes'] ?? 0));
        $play = max(0, (int) ($input['play_minutes'] ?? 0));
        $screen = max(0, (int) ($input['screen_minutes'] ?? 0));
        $family = max(0, (int) ($input['family_minutes'] ?? 0));
        $commute = $dayType === 'school' ? max(0, (int) ($input['commute_minutes'] ?? 0)) : 0;
        $tuitionStart = trim((string) ($input['tuition_start'] ?? ''));
        $tuitionMinutes = max(0, (int) ($input['tuition_minutes'] ?? 0));
        $mealLunch = $this->parseOptionalTime($input['lunch_time'] ?? null);
        $preferences = trim((string) ($input['preferences'] ?? ''));
        if (mb_strlen($preferences) > 500) {
            throw new InvalidArgumentException('Preferences must be 500 characters or fewer.');
        }

        $extraActivities = $this->parseExtraActivities($input['extra_activities'] ?? null);
        $tips = [];
        $edited = ! empty($input['blocks']) && is_array($input['blocks']);

        if ($edited) {
            $blocks = $this->normalizeEditedBlocks(
                $input['blocks'],
                $wake,
                $bed,
                $schoolStart,
                $schoolEnd,
                $dayType
            );
            $conflict = false;
        } else {
            $built = $this->buildGeneratedBlocks(
                $dayType,
                $wake,
                $bed,
                $schoolStart,
                $schoolEnd,
                $commute,
                $tuitionStart,
                $tuitionMinutes,
                $mealLunch,
                $study,
                $play,
                $screen,
                $family,
                $extraActivities,
                $tips
            );
            $blocks = $built['blocks'];
            $conflict = $built['conflict'];
            $tips = array_merge($tips, $built['tips']);
        }

        $overlapMessages = $this->detectBlockOverlaps($blocks);
        if ($overlapMessages !== []) {
            throw new InvalidArgumentException(implode(' ', $overlapMessages));
        }

        $schoolConflictMessages = $this->detectSchoolConflicts($blocks, $schoolStart, $schoolEnd, $dayType);
        if ($schoolConflictMessages !== []) {
            throw new InvalidArgumentException(implode(' ', $schoolConflictMessages));
        }

        usort($blocks, fn ($a, $b) => $a['start'] <=> $b['start']);

        $sleepMinutes = (24 * 60 - $bed) + $wake;
        $balance = [
            'sleep_hours' => round($sleepMinutes / 60, 1),
            'study_minutes' => $study,
            'play_minutes' => $play,
            'screen_minutes' => $screen,
            'family_minutes' => $family,
        ];

        if ($balance['sleep_hours'] < 8) {
            $tips[] = 'Sleep opportunity looks short for this age. Consider an earlier bedtime if practical.';
        }
        if ($screen > 120) {
            $tips[] = 'Screen time is high relative to a balanced day—consider swapping some minutes for play or family time.';
        }
        if ($play === 0 && $age <= 12 && ! $edited) {
            $tips[] = 'Add some outdoor or play time to balance study and fixed commitments.';
        }
        if ($mode === 'auto' && ! $edited) {
            $tips[] = 'This schedule is a starting suggestion. Adjust any activity below to suit your child.';
        }
        if ($edited) {
            $tips[] = 'Your customized schedule is saved as a suggestion—review times carefully.';
        }
        if ($tips === []) {
            $tips[] = 'Keep wake, meals and bedtime stable; edit flexible blocks as needed.';
            $tips[] = 'Protect at least one short buffer so the day is not fully packed.';
        }

        $formattedBlocks = $this->formatBlocksForResult($blocks);

        $normalized = [
            'planner_mode' => $mode,
            'day_type' => $dayType,
            'age_group' => $ageGroup,
            'child_age' => $age,
            'wake_time' => $this->formatTime($wake),
            'bed_time' => $this->formatTime($bed),
            'school_start' => $schoolStart !== null ? $this->formatTime($schoolStart) : '',
            'school_end' => $schoolEnd !== null ? $this->formatTime($schoolEnd) : '',
            'study_minutes' => $study,
            'play_minutes' => $play,
            'screen_minutes' => $screen,
            'family_minutes' => $family,
            'commute_minutes' => $commute,
            'tuition_start' => $tuitionStart,
            'tuition_minutes' => $tuitionMinutes,
            'lunch_time' => $mealLunch !== null ? $this->formatTime($mealLunch) : '',
            'preferences' => $preferences,
            'extra_activities' => $extraActivities,
            'blocks' => $formattedBlocks,
            'schedule_customized' => $edited,
        ];

        $result = [
            'tool_key' => 'child-routine-planner',
            'content_version' => PsCatalog::CONTENT_VERSION,
            'planner_mode' => $mode,
            'day_type' => $dayType,
            'age_group' => $ageGroup,
            'schedule_customized' => $edited,
            'activity_suggestions' => PsContent::routineActivitySuggestions(),
            'default_durations' => PsContent::routineDefaultDurations(),
            'blocks' => $formattedBlocks,
            'balance' => $balance,
            'conflict' => $conflict,
            'tips' => array_values(array_unique(array_slice($tips, 0, 6))),
            'disclaimer' => PsCatalog::DISCLAIMER,
            'summary' => $conflict
                ? 'Routine generated with conflicts—review suggested adjustments.'
                : sprintf(
                    '%s routine for age %d · %d activities%s',
                    ucfirst($dayType),
                    $age,
                    count($formattedBlocks),
                    $edited ? ' (customized)' : ''
                ),
        ];

        return compact('normalized', 'result');
    }

    /**
     * @param  list<array{label:string,start:int,end:int,type:string}>  $blocks
     * @return list<array{id:string,label:string,type:string,start:string,end:string,start_minutes:int,end_minutes:int,duration:int}>
     */
    private function formatBlocksForResult(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $index => $b) {
            $out[] = [
                'id' => (string) ($b['id'] ?? ('b'.($index + 1))),
                'label' => $b['label'],
                'type' => $b['type'],
                'start' => $this->formatTime($b['start']),
                'end' => $this->formatTime($b['end']),
                'start_minutes' => $b['start'],
                'end_minutes' => $b['end'],
                'duration' => max(0, $b['end'] - $b['start']),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{label:string,duration:int}>
     */
    private function parseExtraActivities(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $defaults = PsContent::routineDefaultDurations();
        $items = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? $row['name'] ?? ''));
            if ($label === '' || mb_strlen($label) > 80) {
                continue;
            }
            $duration = isset($row['duration']) ? (int) $row['duration'] : ($defaults[$label] ?? 30);
            $duration = max(5, min(300, $duration));
            $items[] = ['label' => $label, 'duration' => $duration];
            if (count($items) >= 12) {
                break;
            }
        }

        return $items;
    }

    /**
     * @param  list<array{label:string,duration:int}>  $extraActivities
     * @param  list<string>  $tips
     * @return array{blocks: list<array{label:string,start:int,end:int,type:string}>, conflict: bool, tips: list<string>}
     */
    private function buildGeneratedBlocks(
        string $dayType,
        int $wake,
        int $bed,
        ?int $schoolStart,
        ?int $schoolEnd,
        int $commute,
        string $tuitionStart,
        int $tuitionMinutes,
        ?int $mealLunch,
        int $study,
        int $play,
        int $screen,
        int $family,
        array $extraActivities,
        array &$tips
    ): array {
        $blocks = [];
        $blocks[] = $this->block('Wake Up', $wake, $wake, 'anchor');
        $blocks[] = $this->block('Morning Hygiene', $wake, $wake + 20, 'buffer');
        $blocks[] = $this->block('Breakfast', $wake + 20, $wake + 50, 'meal');

        $afterSchool = $wake + 50;
        if ($dayType === 'school' && $schoolStart !== null && $schoolEnd !== null) {
            if ($commute > 0) {
                $blocks[] = $this->block('School Preparation', $schoolStart - $commute - 15, $schoolStart - $commute, 'buffer');
                $blocks[] = $this->block('Commute to school', $schoolStart - $commute, $schoolStart, 'fixed');
            } else {
                $blocks[] = $this->block('School Preparation', max($wake + 50, $schoolStart - 20), $schoolStart, 'buffer');
            }
            $schoolLabel = 'School Time';
            if ($mealLunch !== null && $mealLunch >= $schoolStart && $mealLunch < $schoolEnd) {
                $schoolLabel = 'School Time (includes lunch)';
                $tips[] = 'Lunch during school hours stays inside School Time so it does not overlap as a separate block.';
            }
            $blocks[] = $this->block($schoolLabel, $schoolStart, $schoolEnd, 'fixed');
            $afterSchool = $schoolEnd;
            if ($commute > 0) {
                $blocks[] = $this->block('Commute home', $schoolEnd, $schoolEnd + $commute, 'fixed');
                $afterSchool = $schoolEnd + $commute;
            }
        } else {
            $blocks[] = $this->block('Creative Activities', $wake + 55, $wake + 100, 'flexible');
            $afterSchool = $wake + 100;
        }

        if ($tuitionStart !== '' && $tuitionMinutes > 0) {
            $tStart = $this->parseTime($tuitionStart, 'Tuition start');
            $tEnd = $tStart + $tuitionMinutes;
            if ($this->overlapsFixed($blocks, $tStart, $tEnd)) {
                throw new InvalidArgumentException('Tuition overlaps another fixed commitment. Adjust the time.');
            }
            $blocks[] = $this->block('Tuition / activity', $tStart, $tEnd, 'fixed');
        }

        // Independent lunch only when outside school hours (or holiday).
        if ($mealLunch !== null) {
            $insideSchool = $dayType === 'school'
                && $schoolStart !== null
                && $schoolEnd !== null
                && $mealLunch >= $schoolStart
                && $mealLunch < $schoolEnd;
            if (! $insideSchool) {
                if ($this->overlapsFixed($blocks, $mealLunch, $mealLunch + 30)) {
                    throw new InvalidArgumentException('Lunch overlaps another commitment. Choose a different lunch time.');
                }
                $blocks[] = $this->block('Lunch', $mealLunch, $mealLunch + 30, 'meal');
            }
        } elseif ($dayType === 'holiday') {
            $lunchAt = max($afterSchool, $wake + 240);
            if ($lunchAt + 30 < $bed - 60) {
                $blocks[] = $this->block('Lunch', $lunchAt, $lunchAt + 30, 'meal');
                $afterSchool = max($afterSchool, $lunchAt + 30);
            }
        }

        $cursor = $afterSchool;
        foreach ($blocks as $b) {
            if (in_array($b['type'], ['fixed', 'meal'], true) && $b['end'] > $cursor) {
                $cursor = max($cursor, $b['end']);
            }
        }

        $flexible = [
            ['label' => 'Homework', 'minutes' => $study, 'key' => 'study'],
            ['label' => 'Outdoor Play', 'minutes' => $play, 'key' => 'play'],
            ['label' => 'Family Time', 'minutes' => $family, 'key' => 'family'],
            ['label' => 'Screen time', 'minutes' => $screen, 'key' => 'screen'],
        ];
        foreach ($extraActivities as $extra) {
            $flexible[] = ['label' => $extra['label'], 'minutes' => $extra['duration'], 'key' => 'extra'];
        }
        if ($dayType === 'holiday') {
            usort($flexible, function (array $a, array $b) {
                $order = ['play' => 0, 'study' => 1, 'family' => 2, 'screen' => 3, 'extra' => 4];

                return ($order[$a['key']] ?? 9) <=> ($order[$b['key']] ?? 9);
            });
        }

        $available = max(0, ($bed - 45) - $cursor);
        $requested = array_sum(array_column($flexible, 'minutes'));
        $conflict = $requested > $available;

        if ($conflict) {
            $tips[] = 'Requested activities exceed available evening time. Shorten study, play or screen blocks.';
            $scale = $available > 0 ? ($available / $requested) : 0;
            foreach ($flexible as &$item) {
                $item['minutes'] = (int) floor($item['minutes'] * $scale);
            }
            unset($item);
        }

        if ($dayType === 'school') {
            $blocks[] = $this->block('Rest Time', $cursor, $cursor + 15, 'buffer');
            $cursor += 15;
        }

        foreach ($flexible as $item) {
            if ($item['minutes'] <= 0) {
                continue;
            }
            $end = $cursor + $item['minutes'];
            if ($end > $bed - 30) {
                $end = $bed - 30;
            }
            if ($end <= $cursor) {
                continue;
            }
            $blocks[] = $this->block($item['label'], $cursor, $end, 'flexible');
            $cursor = $end;
        }

        if ($cursor < $bed - 45) {
            $blocks[] = $this->block('Buffer / free time', $cursor, $bed - 45, 'buffer');
            $cursor = $bed - 45;
        }

        $blocks[] = $this->block('Dinner', max($cursor, $bed - 45), $bed - 20, 'meal');
        $blocks[] = $this->block('Bedtime Preparation', $bed - 20, $bed, 'buffer');
        $blocks[] = $this->block('Sleep', $bed, $bed, 'anchor');

        return ['blocks' => $blocks, 'conflict' => $conflict, 'tips' => $tips];
    }

    /**
     * @param  list<array<string, mixed>>  $rawBlocks
     * @return list<array{id:string,label:string,start:int,end:int,type:string}>
     */
    private function normalizeEditedBlocks(
        array $rawBlocks,
        int $wake,
        int $bed,
        ?int $schoolStart,
        ?int $schoolEnd,
        string $dayType
    ): array {
        if ($rawBlocks === []) {
            throw new InvalidArgumentException('Add at least one activity to the schedule.');
        }
        if (count($rawBlocks) > 40) {
            throw new InvalidArgumentException('Too many activities. Keep the day to 40 blocks or fewer.');
        }

        $blocks = [];
        foreach ($rawBlocks as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '' || mb_strlen($label) > 80) {
                throw new InvalidArgumentException('Each activity needs a name (max 80 characters).');
            }
            $type = trim((string) ($row['type'] ?? 'flexible'));
            if (! in_array($type, ['anchor', 'meal', 'fixed', 'flexible', 'buffer'], true)) {
                $type = 'flexible';
            }
            $start = isset($row['start_minutes'])
                ? (int) $row['start_minutes']
                : $this->parseTime($row['start'] ?? null, $label.' start');
            if (isset($row['end_minutes'])) {
                $end = (int) $row['end_minutes'];
            } elseif (isset($row['duration']) && $row['duration'] !== '') {
                $end = $start + max(0, (int) $row['duration']);
            } else {
                $end = $this->parseTime($row['end'] ?? null, $label.' end');
            }

            if ($end < $start) {
                throw new InvalidArgumentException($label.': end time must be at or after start time.');
            }
            if ($end === $start && $type !== 'anchor') {
                // Allow zero-duration only for anchors; convert others to 5 min minimum.
                $end = $start + 5;
            }
            if ($end > $start && ($end - $start) > 12 * 60) {
                throw new InvalidArgumentException($label.': duration cannot exceed 12 hours.');
            }
            // Soft day window: activities should sit between wake and bedtime.
            if ($start < $wake || $end > $bed) {
                if (! in_array($label, ['Wake Up', 'Sleep'], true)) {
                    throw new InvalidArgumentException(
                        $label.': keep activities between wake ('.$this->formatTime($wake).') and bedtime ('.$this->formatTime($bed).').'
                    );
                }
            }

            $blocks[] = [
                'id' => (string) ($row['id'] ?? ('b'.($index + 1))),
                'label' => $label,
                'start' => $start,
                'end' => $end,
                'type' => $type,
            ];
        }

        if ($blocks === []) {
            throw new InvalidArgumentException('Add at least one valid activity.');
        }

        return $blocks;
    }

    /**
     * @param  list<array{label:string,start:int,end:int,type:string}>  $blocks
     * @return list<string>
     */
    private function detectBlockOverlaps(array $blocks): array
    {
        $messages = [];
        $timed = array_values(array_filter($blocks, fn ($b) => $b['end'] > $b['start']));
        $count = count($timed);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $timed[$i];
                $b = $timed[$j];
                if ($a['start'] < $b['end'] && $a['end'] > $b['start']) {
                    $messages[] = sprintf(
                        '"%s" overlaps "%s". Adjust times so activities do not collide.',
                        $a['label'],
                        $b['label']
                    );
                }
            }
        }

        return array_slice(array_unique($messages), 0, 3);
    }

    /**
     * @param  list<array{label:string,start:int,end:int,type:string}>  $blocks
     * @return list<string>
     */
    private function detectSchoolConflicts(array $blocks, ?int $schoolStart, ?int $schoolEnd, string $dayType): array
    {
        if ($dayType !== 'school' || $schoolStart === null || $schoolEnd === null) {
            return [];
        }

        $messages = [];
        foreach ($blocks as $block) {
            if ($block['end'] <= $block['start']) {
                continue;
            }
            $isSchoolBlock = str_starts_with($block['label'], 'School Time')
                || in_array($block['label'], ['Commute to school', 'Commute home', 'School Preparation'], true);
            if ($isSchoolBlock) {
                continue;
            }
            if ($block['start'] < $schoolEnd && $block['end'] > $schoolStart) {
                $messages[] = sprintf(
                    '"%s" overlaps school hours (%s–%s). Move it outside school time, or remove it if lunch is already covered at school.',
                    $block['label'],
                    $this->formatTime($schoolStart),
                    $this->formatTime($schoolEnd)
                );
            }
        }

        return array_slice(array_unique($messages), 0, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{normalized: array<string, mixed>, result: array<string, mixed>}
     */
    private function conversationGuide(array $input): array
    {
        $situation = (string) ($input['situation'] ?? '');
        $ageBand = (string) ($input['age_band'] ?? '');
        $goal = (string) ($input['goal'] ?? '');
        $context = trim((string) ($input['context'] ?? ''));

        $allowedSituations = ['screen_time', 'studies', 'anger', 'friends', 'confidence', 'discipline'];
        $allowedAges = ['5-7', '8-12', '13-17'];
        $allowedGoals = ['understand', 'boundary', 'reassure', 'repair'];

        if (! in_array($situation, $allowedSituations, true)) {
            throw new InvalidArgumentException('Please choose a conversation situation.');
        }
        if (! in_array($ageBand, $allowedAges, true)) {
            throw new InvalidArgumentException('Please choose a child age group.');
        }
        if (! in_array($goal, $allowedGoals, true)) {
            throw new InvalidArgumentException('Please choose a conversation goal.');
        }
        if ($context === '' || mb_strlen($context) < 10) {
            throw new InvalidArgumentException('Please share a short context (at least 10 characters).');
        }
        if (mb_strlen($context) > 1000) {
            throw new InvalidArgumentException('Context must be 1000 characters or fewer.');
        }

        $urgent = $this->detectUrgentSupport($context);
        $guide = $this->matchConversationGuide($situation, $ageBand, $goal);

        $normalized = [
            'situation' => $situation,
            'age_band' => $ageBand,
            'goal' => $goal,
            'context' => $context,
        ];

        $result = [
            'tool_key' => 'parent-child-conversation-guide',
            'content_version' => PsCatalog::CONTENT_VERSION,
            'situation_label' => $guide['situation_label'],
            'goal_label' => $guide['goal_label'],
            'age_band' => $ageBand,
            'opening' => $guide['opening'],
            'say' => $guide['say'],
            'avoid' => $guide['avoid'],
            'shutdown' => $guide['shutdown'],
            'next' => $guide['next'],
            'urgent_support' => $urgent,
            'disclaimer' => PsCatalog::DISCLAIMER,
            'summary' => sprintf('%s · Age %s · %s', $guide['situation_label'], $ageBand, $guide['goal_label']),
        ];

        return compact('normalized', 'result');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{normalized: array<string, mixed>, result: array<string, mixed>}
     */
    private function mindfulness(array $input): array
    {
        $practiceId = trim((string) ($input['practice_id'] ?? ''));
        $duration = (int) ($input['duration'] ?? 0);
        $completedSeconds = array_key_exists('completed_seconds', $input) && $input['completed_seconds'] !== '' && $input['completed_seconds'] !== null
            ? (int) $input['completed_seconds']
            : null;
        $reflection = trim((string) ($input['reflection'] ?? ''));
        if (mb_strlen($reflection) > 500) {
            throw new InvalidArgumentException('Please keep your reflection under 500 characters.');
        }

        $statusRaw = strtolower(trim((string) ($input['completion_status'] ?? '')));
        $allowedStatuses = ['not_started', 'in_progress', 'completed', 'ended_early'];
        $completionStatus = in_array($statusRaw, $allowedStatuses, true) ? $statusRaw : null;

        $catalogueEntry = $practiceId !== '' ? PsContent::mindfulnessPracticeById($practiceId) : null;

        if ($catalogueEntry === null) {
            $state = (string) ($input['state'] ?? '');
            $practicePref = trim((string) ($input['practice'] ?? ''));
            $allowedStates = ['stressed', 'restless', 'angry', 'distracted', 'overwhelmed', 'general_calm'];
            $allowedDurations = [1, 3, 5, 10, 15];
            if (! in_array($state, $allowedStates, true)) {
                throw new InvalidArgumentException('Please choose a mindfulness practice.');
            }
            if (! in_array($duration, $allowedDurations, true)) {
                throw new InvalidArgumentException('Please choose a supported practice duration.');
            }

            $legacyRows = PsContent::mindfulnessPractices();
            $match = null;
            foreach ($legacyRows as $row) {
                if ($row['state'] === $state) {
                    $match = $row;
                    break;
                }
            }
            if ($match === null) {
                $match = $legacyRows[array_key_last($legacyRows)] ?? null;
            }
            if ($match === null) {
                throw new InvalidArgumentException('That mindfulness practice could not be found.');
            }

            $practiceName = $practicePref !== '' ? $practicePref : $match['practice'];
            $allowedPractices = ['Breathing', 'Body scan', 'Grounding', 'Quiet focus'];
            if (! in_array($practiceName, $allowedPractices, true)) {
                $practiceName = $match['practice'];
            }

            $script = $match['script'];
            $purpose = $match['purpose'];
            $steps = $match['steps'] ?? PsContent::mindfulnessStepsFromScript($script);
            $resolvedId = (string) ($match['practice_id'] ?? '');
            foreach (PsContent::mindfulnessCatalogue() as $row) {
                if ($row['legacy_practice'] === $practiceName && in_array($duration, $row['durations'], true)) {
                    if (($row['legacy_state'] ?? null) === $state || $state === 'general_calm') {
                        $script = implode(' ', $row['steps']);
                        $purpose = $row['purpose'];
                        $steps = $row['steps'];
                        $resolvedId = $row['id'];
                        if (! in_array($practiceName, $allowedPractices, true)) {
                            $practiceName = $row['name'];
                        }
                    }
                }
            }

            if ($resolvedId !== '') {
                $byId = PsContent::mindfulnessPracticeById($resolvedId);
                if ($byId && in_array($practiceName, $allowedPractices, true)) {
                    $practiceName = $byId['name'];
                }
            }

            $catalogueEntry = [
                'id' => $resolvedId !== '' ? $resolvedId : ('legacy-'.$state),
                'name' => $practiceName,
                'description' => $purpose,
                'category' => 'relax',
                'category_label' => 'Relax',
                'icon' => 'leaf',
                'purpose' => $purpose,
                'steps' => $steps,
                'legacy_state' => $state,
                'legacy_practice' => $match['practice'],
                'durations' => $allowedDurations,
            ];
        } elseif (! in_array($duration, $catalogueEntry['durations'], true)) {
            throw new InvalidArgumentException('Please choose a duration available for this practice.');
        }

        $steps = array_values(array_filter(
            array_map(static fn ($step) => trim((string) $step), $catalogueEntry['steps'] ?? []),
            static fn ($step) => $step !== ''
        ));
        if ($steps === []) {
            throw new InvalidArgumentException('This practice does not have a guided script yet.');
        }

        $script = implode(' ', $steps);
        $purpose = (string) ($catalogueEntry['purpose'] ?? '');
        $practiceName = (string) ($catalogueEntry['name'] ?? 'Mindfulness practice');
        $state = (string) ($catalogueEntry['legacy_state'] ?? ($input['state'] ?? 'general_calm'));
        if ($state === '') {
            $state = 'general_calm';
        }

        $targetSeconds = $duration * 60;
        if ($completedSeconds === null) {
            $completed = 0;
            $completionStatus = $completionStatus ?: 'not_started';
        } else {
            $completed = max(0, min($completedSeconds, $targetSeconds));
            if ($completionStatus === null) {
                $completionStatus = $completed >= (int) round($targetSeconds * 0.9) ? 'completed' : 'ended_early';
            }
        }

        if ($completionStatus === 'completed' && $completed < (int) round($targetSeconds * 0.9)) {
            $completed = $targetSeconds;
        }

        $completionRatio = $targetSeconds > 0 ? ($completed / $targetSeconds) : 0.0;
        $completedFlag = $completionStatus === 'completed' || $completionRatio >= 0.9;

        $normalized = [
            'practice_id' => (string) $catalogueEntry['id'],
            'state' => $state,
            'duration' => $duration,
            'practice' => $practiceName,
            'completed_seconds' => $completed,
            'completion_status' => $completionStatus,
            'reflection' => $reflection,
        ];

        $result = [
            'tool_key' => 'daily-mindfulness-calm',
            'content_version' => PsCatalog::CONTENT_VERSION,
            'practice_id' => (string) $catalogueEntry['id'],
            'practice_name' => $practiceName,
            'practice' => $practiceName,
            'description' => (string) ($catalogueEntry['description'] ?? ''),
            'category' => (string) ($catalogueEntry['category'] ?? ''),
            'category_label' => (string) ($catalogueEntry['category_label'] ?? ''),
            'icon' => (string) ($catalogueEntry['icon'] ?? 'leaf'),
            'state' => $state,
            'state_label' => str_replace('_', ' ', ucfirst($state)),
            'duration' => $duration,
            'duration_label' => PsContent::mindfulnessDurationLabels()[$duration] ?? ($duration.' minutes'),
            'purpose' => $purpose,
            'steps' => $steps,
            'step_count' => count($steps),
            'script' => $script,
            'media' => PsContent::resolveMindfulnessMedia($catalogueEntry),
            'target_seconds' => $targetSeconds,
            'completed_seconds' => $completed,
            'completion_status' => $completionStatus,
            'completed' => $completedFlag,
            'reflection' => $reflection,
            'disclaimer' => PsCatalog::DISCLAIMER,
            'summary' => sprintf('%d-minute %s', $duration, $practiceName),
        ];

        return compact('normalized', 'result');
    }
    private function valuesFinder(array $input): array
    {
        $pairs = PsContent::valuePairs();
        $scores = [];
        $choices = [];

        foreach ($pairs as $pair) {
            $key = 'q'.$pair['q'];
            $choice = (string) ($input[$key] ?? '');
            if ($choice !== $pair['a'] && $choice !== $pair['b']) {
                throw new InvalidArgumentException('Please complete all sixteen value comparisons.');
            }
            $choices[$key] = $choice;
            $scores[$choice] = ($scores[$choice] ?? 0) + 1;
        }

        $ranking = [];
        if (! empty($input['ranking']) && is_array($input['ranking'])) {
            foreach ($input['ranking'] as $value) {
                $value = (string) $value;
                if ($value !== '' && ! in_array($value, $ranking, true)) {
                    $ranking[] = $value;
                }
            }
        }

        uksort($scores, function (string $a, string $b) use ($scores, $ranking) {
            if ($scores[$a] !== $scores[$b]) {
                return $scores[$b] <=> $scores[$a];
            }
            $posA = array_search($a, $ranking, true);
            $posB = array_search($b, $ranking, true);
            if ($posA !== false || $posB !== false) {
                if ($posA === false) {
                    return 1;
                }
                if ($posB === false) {
                    return -1;
                }

                return $posA <=> $posB;
            }

            return strcmp($a, $b);
        });

        $top = array_slice(array_keys($scores), 0, 5);
        $mappings = PsContent::valueMappings();
        $themes = [];
        $actions = [];
        foreach ($top as $value) {
            $map = $mappings[$value] ?? null;
            if (! $map) {
                continue;
            }
            $theme = $map['theme'];
            $themes[$theme] = ($themes[$theme] ?? 0) + 1;
            if (count($actions) < 3) {
                $actions[] = [
                    'value' => $value,
                    'action' => $map['action'],
                ];
            }
        }
        arsort($themes);
        $themeList = array_slice(array_keys($themes), 0, 3);

        $reflection = 'Looking at your top values, what is one small change you could make this week that would feel more aligned?';
        $wantMore = trim((string) ($input['want_more'] ?? ''));
        if (mb_strlen($wantMore) > 500) {
            throw new InvalidArgumentException('Reflection text must be 500 characters or fewer.');
        }

        $normalized = array_merge($choices, [
            'ranking' => $ranking,
            'want_more' => $wantMore,
        ]);

        $result = [
            'tool_key' => 'purpose-values-finder',
            'content_version' => PsCatalog::CONTENT_VERSION,
            'scores' => $scores,
            'top_values' => $top,
            'themes' => $themeList,
            'actions' => $actions,
            'reflection' => $reflection,
            'disclaimer' => PsCatalog::DISCLAIMER,
            'summary' => 'Top values: '.implode(', ', $top),
        ];

        return compact('normalized', 'result');
    }

    /**
     * @return array{label:string,start:int,end:int,type:string}
     */
    private function block(string $label, int $start, int $end, string $type): array
    {
        return compact('label', 'start', 'end', 'type');
    }

    /**
     * @param  list<array{start:int,end:int,type:string}>  $blocks
     */
    private function overlapsFixed(array $blocks, int $start, int $end): bool
    {
        foreach ($blocks as $block) {
            if (! in_array($block['type'], ['fixed', 'meal', 'anchor'], true)) {
                continue;
            }
            if ($start < $block['end'] && $end > $block['start']) {
                return true;
            }
        }

        return false;
    }

    private function parseTime(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', $raw, $m)) {
            throw new InvalidArgumentException($label.' must use HH:MM format.');
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h > 23 || $min > 59) {
            throw new InvalidArgumentException($label.' is not a valid time.');
        }

        return ($h * 60) + $min;
    }

    private function parseOptionalTime(mixed $value): ?int
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        return $this->parseTime($raw, 'Meal time');
    }

    private function formatTime(int $minutes): string
    {
        $minutes = $minutes % (24 * 60);
        if ($minutes < 0) {
            $minutes += 24 * 60;
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return sprintf('%02d:%02d', $h, $m);
    }

    /**
     * @return array<string, string>
     */
    private function matchConversationGuide(string $situation, string $ageBand, string $goal): array
    {
        $rows = PsContent::conversationGuides();
        $candidates = array_values(array_filter($rows, fn ($r) => $r['situation'] === $situation));
        if ($candidates === []) {
            $candidates = $rows;
        }

        usort($candidates, function (array $a, array $b) use ($ageBand, $goal) {
            $scoreA = $this->guideFit($a, $ageBand, $goal);
            $scoreB = $this->guideFit($b, $ageBand, $goal);

            return $scoreB <=> $scoreA;
        });

        return $candidates[0];
    }

    /**
     * @param  array<string, string>  $row
     */
    private function guideFit(array $row, string $ageBand, string $goal): int
    {
        $score = 0;
        if ($row['goal'] === $goal) {
            $score += 3;
        }
        if ($row['age_band'] === $ageBand || $row['age_band'] === '8-17') {
            $score += 2;
        } elseif ($this->ageOverlaps($row['age_band'], $ageBand)) {
            $score += 1;
        }

        return $score;
    }

    private function ageOverlaps(string $rowBand, string $selected): bool
    {
        $parse = function (string $band): array {
            if (! preg_match('/^(\d+)-(\d+)$/', $band, $m)) {
                return [0, 0];
            }

            return [(int) $m[1], (int) $m[2]];
        };
        [$a1, $a2] = $parse($rowBand);
        [$b1, $b2] = $parse($selected);

        return $a1 <= $b2 && $b1 <= $a2;
    }

    private function detectUrgentSupport(string $context): bool
    {
        $lower = mb_strtolower($context);
        $needles = ['abuse', 'self-harm', 'suicide', 'kill myself', 'hurt myself', 'unsafe', 'violence', 'molest'];
        foreach ($needles as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }
}
