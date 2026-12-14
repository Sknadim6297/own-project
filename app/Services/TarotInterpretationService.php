<?php

namespace App\Services;

use App\Models\TarotCard;
use App\Support\Tarot\TarotCatalog;
use App\Support\Tarot\TarotJourneyReadingContent;
use App\Support\Tarot\TarotJourneyReflection;
use InvalidArgumentException;

class TarotInterpretationService
{
    public function __construct(private readonly TarotDraft $draft)
    {
    }

    /**
     * Build reveal payload from secured picks. Never trusts client card IDs.
     *
     * @return array{cards: list<array<string, mixed>>, overall_reflection: ?string, category: string, question: string, spread_type: string, reversed_enabled: bool}
     */
    public function revealFromDraft(): array
    {
        $draft = $this->draft->requireOwned();
        $spreadType = $draft['spread_type'] ?? null;
        $category = $draft['category'] ?? null;
        $question = $draft['question'] ?? null;
        $picks = is_array($draft['picks'] ?? null) ? array_values($draft['picks']) : [];

        if (! is_string($spreadType) || ! isset(TarotCatalog::spreads()[$spreadType])) {
            throw new InvalidArgumentException('Spread is missing.');
        }
        if (! is_string($category) || ! isset(TarotCatalog::categories()[$category])) {
            throw new InvalidArgumentException('Category is missing.');
        }
        // Empty string is valid (skipped / optional question → "General guidance" in UI).
        if (! is_string($question)) {
            throw new InvalidArgumentException('Question is missing.');
        }
        $question = trim($question);

        $needed = TarotCatalog::spreads()[$spreadType]['count'];
        if (count($picks) !== $needed) {
            throw new InvalidArgumentException('Draw is incomplete.');
        }

        $cardIds = array_map(static fn (array $p) => $p['card_id'] ?? null, $picks);
        if (count($cardIds) !== count(array_unique($cardIds))) {
            throw new InvalidArgumentException('Duplicate cards are not allowed.');
        }

        $cardsById = TarotCard::query()
            ->whereIn('card_id', $cardIds)
            ->get()
            ->keyBy('card_id');

        if ($cardsById->count() !== count($cardIds)) {
            throw new InvalidArgumentException('One or more cards could not be found.');
        }

        $categoryMeta = TarotCatalog::categories()[$category];
        $spreadMeta = TarotCatalog::spreads()[$spreadType];
        $reversedEnabled = ($draft['reversed_enabled'] ?? false) === true;

        $revealedCards = [];
        foreach ($picks as $index => $pick) {
            /** @var TarotCard $card */
            $card = $cardsById[$pick['card_id']];
            $isReversed = $reversedEnabled ? (bool) ($pick['is_reversed'] ?? false) : false;
            $position = $spreadMeta['positions'][$index];
            $meaning = $isReversed ? (string) $card->reversed_meaning : (string) $card->upright_meaning;
            $keywords = $isReversed ? (string) ($card->reversed_keywords ?? '') : (string) ($card->upright_keywords ?? '');

            if (trim($meaning) === '') {
                throw new InvalidArgumentException('Card meaning content is missing for '.$card->card_id.'.');
            }

            $journeyCard = TarotJourneyReadingContent::forCard((string) $card->card_id);
            if ($journeyCard === null) {
                throw new InvalidArgumentException('Journey reading content missing for '.$card->card_id.'.');
            }

            // Journey HTML line / keywords / action are the primary results copy.
            $journeyKeywords = implode(', ', $journeyCard['keywords']);
            $journeyLine = $journeyCard['line'];
            $journeyAction = $journeyCard['action'];

            $readingContext = $this->composeReadingContext(
                categoryKey: $category,
                categoryLabel: $categoryMeta['label'],
                categoryLens: $categoryMeta['lens'],
                question: $question,
                cardName: $journeyCard['name'],
                orientation: $isReversed ? 'reversed' : 'upright',
                positionKey: $position['key'],
                positionLabel: $position['label'],
                positionPrompt: $position['prompt'],
                meaning: $journeyLine,
                keywords: $journeyKeywords,
            );

            $revealedCards[] = [
                'card_id' => $card->card_id,
                'card_name' => $journeyCard['name'],
                'arcana' => $card->arcana,
                'suit' => $card->suit,
                'journey_suit' => $journeyCard['suit'],
                'number' => $journeyCard['number'],
                'position' => $position['key'],
                'position_label' => $position['label'],
                'position_order' => (int) ($pick['position_order'] ?? ($index + 1)),
                'is_reversed' => $isReversed,
                'orientation_label' => $isReversed ? 'Reversed' : 'Upright',
                'keywords' => $journeyKeywords,
                'core_meaning' => $journeyLine,
                'journey_line' => $journeyLine,
                'journey_action' => $journeyAction,
                'insight' => $readingContext['insight'],
                'reflection_question' => $readingContext['reflection_question'],
                'suggested_action' => $journeyAction,
                'image_path' => $card->image_path,
            ];
        }

        $journey = TarotJourneyReflection::build($category, $spreadType, $revealedCards);
        $overall = $journey['story'];

        $payload = [
            'cards' => $revealedCards,
            'overall_reflection' => $overall,
            'journey' => $journey,
            'category' => $category,
            'category_label' => $categoryMeta['label'],
            'question' => $question,
            'spread_type' => $spreadType,
            'reversed_enabled' => $reversedEnabled,
        ];

        $this->draft->rememberReveal($payload);

        return $payload;
    }

    /**
     * Deterministic reading-context fields for live or historical display.
     *
     * @return array{insight: string, reflection_question: string, suggested_action: string}
     */
    public function composeReadingContext(
        string $categoryKey,
        string $categoryLabel,
        string $categoryLens,
        string $question,
        string $cardName,
        string $orientation,
        string $positionKey,
        string $positionLabel,
        string $positionPrompt,
        string $meaning,
        string $keywords = '',
    ): array {
        $safeQuestion = $this->clip($question, 160);
        $theme = $this->primaryTheme($keywords, $meaning);
        $orientationPhrase = $orientation === 'reversed' ? 'in a reversed orientation' : 'upright';

        $categoryLine = $this->categoryLine($categoryKey, $categoryLabel, $cardName, $theme, $categoryLens);
        $positionLine = $this->positionLine($positionKey, $positionLabel, $positionPrompt, $cardName, $theme);

        $insight = implode(' ', [
            sprintf(
                'As %s in your %s reading, %s %s may offer a reflective lens on “%s”.',
                $positionLabel,
                $categoryLabel,
                $cardName,
                $orientationPhrase,
                $safeQuestion
            ),
            $categoryLine,
            $positionLine,
            'This is an invitation to reflect, not a prediction of what will happen or what another person thinks.',
        ]);

        return [
            'insight' => $insight,
            'reflection_question' => $this->reflectionQuestion($positionKey, $categoryKey, $cardName, $theme),
            'suggested_action' => $this->suggestedAction($positionKey, $categoryKey, $theme),
        ];
    }

    private function categoryLine(
        string $categoryKey,
        string $categoryLabel,
        string $cardName,
        string $theme,
        string $categoryLens,
    ): string {
        return match ($categoryKey) {
            'love-relationships' => "In {$categoryLabel}, {$cardName} may invite reflection on trust, communication, and emotional honesty through the theme of {$theme}.",
            'career-work' => "In {$categoryLabel}, {$cardName} may invite reflection on direction, confidence, and practical choices through the theme of {$theme}.",
            'money-finances' => "In {$categoryLabel}, {$cardName} may invite reflection on priorities, habits, and realistic planning through the theme of {$theme}.",
            'personal-growth' => "In {$categoryLabel}, {$cardName} may invite reflection on resilience, boundaries, and personal values through the theme of {$theme}.",
            'life-direction' => "In {$categoryLabel}, {$cardName} may invite reflection on meaningful priorities and longer-term goals through the theme of {$theme}.",
            default => "In {$categoryLabel}, {$cardName} may invite reflection on {$categoryLens} through the theme of {$theme}.",
        };
    }

    private function positionLine(
        string $positionKey,
        string $positionLabel,
        string $positionPrompt,
        string $cardName,
        string $theme,
    ): string {
        return match ($positionKey) {
            'quick_clarity' => "For Quick Clarity, {$cardName} may highlight a central theme of {$theme} — {$positionPrompt}",
            'situation' => "As Situation, {$cardName} may help you reflect on what feels present around {$theme} — {$positionPrompt}",
            'challenge' => "As Challenge, {$cardName} may point to tensions or considerations around {$theme} — {$positionPrompt}",
            'guidance' => "As Guidance, {$cardName} may suggest a supportive perspective around {$theme} — {$positionPrompt}",
            default => "In the {$positionLabel} position, {$cardName} may relate to {$theme} — {$positionPrompt}",
        };
    }

    private function reflectionQuestion(string $positionKey, string $categoryKey, string $cardName, string $theme): string
    {
        $focus = match ($categoryKey) {
            'love-relationships' => 'your relationships and emotional needs',
            'career-work' => 'your work and professional direction',
            'money-finances' => 'your money habits and financial priorities',
            'personal-growth' => 'your personal growth and boundaries',
            'life-direction' => 'your longer-term direction and values',
            default => 'what feels most important right now',
        };

        return match ($positionKey) {
            'quick_clarity' => "Where might {$cardName}’s theme of {$theme} be asking for honest attention in {$focus}?",
            'situation' => "What in your current circumstances around {$focus} most resonates with {$theme}?",
            'challenge' => "What tension around {$theme} might be useful to name without judging yourself?",
            'guidance' => "Which small, kind next step around {$theme} feels most supportive for {$focus}?",
            default => "How might the theme of {$theme} invite reflection on {$focus}?",
        };
    }

    private function suggestedAction(string $positionKey, string $categoryKey, string $theme): string
    {
        $domain = match ($categoryKey) {
            'love-relationships' => 'a conversation or boundary that supports clearer connection',
            'career-work' => 'one practical work step that builds clarity or confidence',
            'money-finances' => 'one concrete review of spending, saving, or planning',
            'personal-growth' => 'one habit or boundary that supports steadier self-care',
            'life-direction' => 'one priority you can honour in a small way this week',
            default => 'one gentle next step that feels realistic today',
        };

        return match ($positionKey) {
            'quick_clarity' => "You might find it helpful to journal for five minutes on {$theme}, then choose {$domain}.",
            'situation' => "You might find it helpful to list what is already true in this situation before deciding {$domain}.",
            'challenge' => "You might find it helpful to name the hardest part of {$theme} privately, then choose {$domain}.",
            'guidance' => "You might find it helpful to carry one insight about {$theme} into {$domain}.",
            default => "You might find it helpful to pause with {$theme}, then choose {$domain}.",
        };
    }

    private function primaryTheme(string $keywords, string $meaning): string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $keywords))));
        if ($parts !== []) {
            return mb_strtolower($parts[0]);
        }

        $clip = $this->clip($meaning, 48);

        return mb_strtolower(rtrim($clip, '.…'));
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     */
    private function composeSynthesis(string $categoryLabel, string $question, array $cards): string
    {
        $byPosition = [];
        foreach ($cards as $card) {
            $byPosition[$card['position']] = $card;
        }

        $situation = $byPosition['situation']['card_name'] ?? 'the first card';
        $challenge = $byPosition['challenge']['card_name'] ?? 'the second card';
        $guidance = $byPosition['guidance']['card_name'] ?? 'the third card';

        return sprintf(
            'Overall, this %s reading around “%s” may weave three reflective threads: %s can point to what is present in the situation, %s may highlight what feels difficult or unclear, and %s can suggest a perspective that may help you move forward. Taken together, the spread invites curiosity and self-honesty rather than certainty.',
            $categoryLabel,
            $this->clip($question, 160),
            $situation,
            $challenge,
            $guidance
        );
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function composeOneCardReflection(array $card, string $categoryLabel, string $question): string
    {
        $theme = $this->primaryTheme((string) ($card['keywords'] ?? ''), (string) ($card['core_meaning'] ?? ''));

        return sprintf(
            'A concise reflection for this %s reading: %s may be asking you to notice “%s” through the theme of %s — gently, and without needing a fixed answer today.',
            $categoryLabel,
            $card['card_name'],
            $this->clip($question, 140),
            $theme
        );
    }

    private function clip(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
