<?php

namespace App\Support\Tarot;

/**
 * Public All-78 card library (journey HTML s6).
 * Uses journey reading content + original card artwork paths.
 * Does not expose shuffled draft deck order.
 */
final class TarotLibrary
{
    public const FILTERS = ['All', 'Major', 'Wands', 'Cups', 'Swords', 'Pentacles'];

    /**
     * Ordered catalogue for the library UI (Major → Wands → Cups → Swords → Pentacles).
     *
     * @return list<array{
     *     card_id: string,
     *     name: string,
     *     suit: string,
     *     number: string,
     *     keywords: list<string>,
     *     line: string,
     *     action: string,
     *     image_path: string,
     *     suit_label: string
     * }>
     */
    public static function cards(): array
    {
        $out = [];
        foreach (TarotJourneyReadingContent::cards() as $cardId => $card) {
            $suit = (string) $card['suit'];
            $out[] = [
                'card_id' => $cardId,
                'name' => $card['name'],
                'suit' => $suit,
                'number' => $card['number'],
                'keywords' => $card['keywords'],
                'line' => $card['line'],
                'action' => $card['action'],
                'image_path' => 'frontend/assets/img/tarot/cards/'.$cardId.'.webp',
                'suit_label' => $suit === 'Major' ? 'Major Arcana' : 'Suit of '.$suit,
            ];
        }

        return $out;
    }

    /**
     * Share payload from journey HTML / Developer Logic §7.
     * Does not include the optional question or internal IDs.
     *
     * @param  list<string>  $cardNames
     */
    public static function shareText(string $focusLabel, array $cardNames, string $oneLine): string
    {
        $names = implode(', ', array_values(array_filter(array_map('strval', $cardNames))));
        $line = trim($oneLine);

        return 'My YuktiOne tarot reflection ('.$focusLabel.'): '.$names.'. '.$line;
    }
}
