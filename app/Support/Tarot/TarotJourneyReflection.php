<?php

namespace App\Support\Tarot;

/**
 * Builds the journey "What your cards say together" payload.
 *
 * Visual structure: html/YuktiOne Tarot Reflection - new journey.html (s5 .sum).
 * Composition rules: Developer Logic §5 where it differs from HTML JS.
 *
 * Documented conflicts (HTML JS vs Developer Logic) — Step 10 resolution:
 * - Pattern titles/bodies: HTML uses emoji titles (🌟/🎯/🤍) and shorter bodies;
 *   Developer Logic uses "✦ …" lines. Pattern *function* (thresholds/messages) follows
 *   Developer Logic ✦ bodies; short titles stay human-readable (no emoji titles).
 * - Story (3-card): Journey HTML JS says "What needs your attention:"; Developer Logic
 *   says "What may hold you back:". Client-facing wording follows journey HTML.
 * - Visible UI: HTML hides #one and #pcs (display:none); Developer Logic confirms
 *   those blocks are retired — only the .sum composition is rendered.
 */
final class TarotJourneyReflection
{
    private const SUIT_FOCUS = [
        'Cups' => 'feelings and relationships',
        'Pentacles' => 'money, work and practical life',
        'Swords' => 'thoughts and decisions',
        'Wands' => 'energy, drive and action',
    ];

    private const STEP_LABELS = [
        'Where you are now',
        'What is in your way',
        'What will help',
    ];

    /**
     * @param  list<array<string, mixed>>  $revealedCards  Server reveal cards (ordered)
     * @return array<string, mixed>
     */
    public static function build(string $categoryKey, string $spreadType, array $revealedCards): array
    {
        $focus = TarotJourneyReadingContent::focusPhrases()[$categoryKey]
            ?? TarotJourneyReadingContent::focusPhrases()['general-guidance'];

        $entries = [];
        foreach ($revealedCards as $index => $card) {
            $journey = TarotJourneyReadingContent::forCard((string) ($card['card_id'] ?? ''));
            if ($journey === null) {
                throw new \InvalidArgumentException(
                    'Journey reading content missing for card '.($card['card_id'] ?? '?')
                );
            }
            $entries[] = [
                'card_id' => $card['card_id'],
                'name' => $journey['name'],
                'suit' => $journey['suit'],
                'number' => $journey['number'],
                'keywords' => $journey['keywords'],
                'line' => $journey['line'],
                'action' => $journey['action'],
                'is_reversed' => (bool) ($card['is_reversed'] ?? false),
                'image_path' => $card['image_path'] ?? null,
                'position' => $card['position'] ?? null,
                'position_label' => $card['position_label'] ?? null,
                'index' => $index,
            ];
        }

        $one = $spreadType === TarotCatalog::SPREAD_ONE;
        $for = $focus['for'];
        $lens = $focus['lens'];

        return [
            'subtitle' => $one
                ? 'Your message '.$for
                : 'How your three cards connect '.$for,
            'steps' => self::steps($entries, $one, $lens),
            'next_step' => self::nextStep($entries, $one, $for),
            'patterns' => self::patterns($entries),
            'actions' => self::actions($entries, $one),
            'story' => self::story($entries, $one, $for),
            'one_line' => self::oneLine($entries, $one),
            'in_short' => self::inShort($entries, $one),
            'focus_label' => $focus['label'],
            'focus_lens' => $lens,
            'focus_for' => $for,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    private static function steps(array $entries, bool $one, string $lens): array
    {
        $out = [];
        foreach ($entries as $i => $e) {
            $out[] = [
                'label' => $one ? 'Your card' : self::STEP_LABELS[$i],
                'name' => $e['name'],
                'is_reversed' => $e['is_reversed'],
                'reversed_note' => $e['is_reversed']
                    ? '↓ Reversed: may feel blocked or inward'
                    : null,
                'line' => $e['line'],
                'reflect' => self::reflectQuestion($e, $i, $one, $lens),
                'image_path' => $e['image_path'],
                'suit' => $e['suit'],
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $e
     */
    private static function reflectQuestion(array $e, int $i, bool $one, string $lens): string
    {
        $kw0 = mb_strtolower((string) ($e['keywords'][0] ?? 'this'));
        if ($one || $i === 2) {
            return 'What is one small step you could take on this message this week?';
        }
        if ($i === 0) {
            return 'Where do you notice “'.$kw0.'” '.$lens.' right now?';
        }

        return 'What is one part of this you could handle more gently?';
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array{title: string, body: string, hint: string}
     */
    private static function nextStep(array $entries, bool $one, string $for): array
    {
        $g = $one ? $entries[0] : $entries[2];
        $act = self::cap((string) $g['action']);

        return [
            'title' => 'Your next step',
            'body' => $act.'.',
            'hint' => 'Try one small way to do this '.$for.' this week.',
        ];
    }

    /**
     * Developer Logic ✦ pattern messages (functional authority).
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array{title: string, body: string}>
     */
    private static function patterns(array $entries): array
    {
        $out = [];
        $maj = count(array_filter($entries, static fn (array $e) => $e['suit'] === 'Major'));
        if ($maj >= 2) {
            $out[] = [
                'title' => 'A big life chapter',
                'body' => '✦ '.$maj.' Major Arcana cards: this feels like an important chapter, not a small phase.',
            ];
        }

        $cnt = [];
        foreach ($entries as $e) {
            if ($e['suit'] === 'Major') {
                continue;
            }
            $cnt[$e['suit']] = ($cnt[$e['suit']] ?? 0) + 1;
        }
        foreach ($cnt as $suit => $v) {
            if ($v >= 2) {
                $focus = self::SUIT_FOCUS[$suit] ?? 'this area of life';
                $out[] = [
                    'title' => 'Where the focus is',
                    'body' => '✦ '.$v.' '.$suit.' cards: the focus is on '.$focus.'.',
                ];
            }
        }

        $rv = count(array_filter($entries, static fn (array $e) => $e['is_reversed']));
        if ($rv >= 2) {
            $out[] = [
                'title' => 'Go gently',
                'body' => '✦ '.$rv.' cards reversed: some of this is happening inside you, so go gently.',
            ];
        }

        if (count($entries) === 1 && $entries[0]['suit'] === 'Major') {
            $out[] = [
                'title' => 'A big life theme',
                'body' => '✦ A Major Arcana card: this is a bigger life theme, not a small passing moment.',
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array{heading: string, items: list<array{n: int, text: string}>}
     */
    private static function actions(array $entries, bool $one): array
    {
        $items = [];
        foreach ($entries as $i => $e) {
            $items[] = [
                'n' => $i + 1,
                'text' => self::cap((string) $e['action']),
            ];
        }

        return [
            'heading' => $one ? 'Your small step' : 'Your 3 small steps · tap when done',
            'items' => $items,
        ];
    }

    /**
     * Developer Logic summary / story text.
     *
     * @param  list<array<string, mixed>>  $entries
     */
    private static function story(array $entries, bool $one, string $for): string
    {
        $rv = static fn (int $i): string => ! empty($entries[$i]['is_reversed']) ? ', reversed' : '';

        if ($one) {
            $line = self::stripStop((string) $entries[0]['line']);

            return $line.' ('.$entries[0]['name'].$rv(0).'). The message for you '.$for.': '.$entries[0]['action'].'.';
        }

        return 'Right now, '.self::lc(self::stripStop((string) $entries[0]['line'])).' ('.$entries[0]['name'].$rv(0).'). '
            .'What needs your attention: '.self::lc(self::stripStop((string) $entries[1]['line'])).' ('.$entries[1]['name'].$rv(1).'). '
            .'The guidance is to '.$entries[2]['action'].' ('.$entries[2]['name'].$rv(2).'), especially '.$for.'.';
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private static function oneLine(array $entries, bool $one): string
    {
        if ($one) {
            return (string) $entries[0]['line'];
        }

        $k0 = $entries[0]['keywords'][0] ?? 'This';
        $k1 = mb_strtolower((string) ($entries[1]['keywords'][0] ?? 'this'));

        return $k0.' is the theme, '.$k1.' is the test. '.$entries[2]['line'];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private static function inShort(array $entries, bool $one): string
    {
        if ($one) {
            return self::cap((string) $entries[0]['action']).'.';
        }

        return implode('; ', array_map(
            static fn (array $e) => self::cap((string) $e['action']),
            $entries
        )).'.';
    }

    private static function cap(string $t): string
    {
        if ($t === '') {
            return $t;
        }

        return mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1);
    }

    private static function lc(string $t): string
    {
        if ($t === '') {
            return $t;
        }

        return mb_strtolower(mb_substr($t, 0, 1)).mb_substr($t, 1);
    }

    private static function stripStop(string $t): string
    {
        return rtrim($t, ". \t\n\r\0\x0B");
    }
}
