<?php

namespace App\Support\Tarot;

final class TarotCatalog
{
    /** Journey HTML maxlength on the question textarea. */
    public const QUESTION_MAX = 300;

    /** Questions are optional (skip / empty continue). Keep 0 for API clients. */
    public const QUESTION_MIN = 0;

    /** Journey HTML shows all 78 backs; each maps to one opaque server slot. */
    public const FAN_SIZE = 78;

    public const DRAFT_TTL_MINUTES = 45;

    public const SPREAD_ONE = 'one';

    public const SPREAD_THREE = 'three';

    /**
     * @return array<string, array{label: string, lens: string, examples: list<string>, tone: string}>
     */
    public static function categories(): array
    {
        return [
            'love-relationships' => [
                'label' => 'Love & Relationships',
                'lens' => 'relationship, emotional needs, boundaries, communication and connection',
                'examples' => [
                    'What does this relationship need from me?',
                    'How can I communicate more openly?',
                ],
                'tone' => 'blush',
            ],
            'career-work' => [
                'label' => 'Career & Work',
                'lens' => 'work direction, skills, confidence, collaboration and practical choices',
                'examples' => [
                    'What would help me grow at work?',
                    'How can I handle this decision with confidence?',
                ],
                'tone' => 'lilac',
            ],
            'money-finances' => [
                'label' => 'Money & Finances',
                'lens' => 'resources, security, financial habits, opportunities and practical planning',
                'examples' => [
                    'What money habit should I focus on?',
                    'How can I feel more secure?',
                ],
                'tone' => 'cream',
            ],
            'personal-growth' => [
                'label' => 'Personal Growth',
                'lens' => 'self-awareness, habits, confidence, boundaries and growth',
                'examples' => [
                    'What is holding me back right now?',
                    'What habit would serve me better?',
                ],
                'tone' => 'mint',
            ],
            'life-direction' => [
                'label' => 'Life Direction',
                'lens' => 'values, priorities, transitions and longer-term direction',
                'examples' => [
                    'What priority deserves more of my attention?',
                    'How can I navigate this change with more steadiness?',
                ],
                'tone' => 'gold',
            ],
            'general-guidance' => [
                'label' => 'General Guidance',
                'lens' => 'the broader situation and what may be useful to notice',
                'examples' => [
                    'What do I most need to notice today?',
                    'Where should I put my energy this week?',
                ],
                'tone' => 'sage',
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, subtitle: string, count: int, positions: list<array{key: string, label: string, prompt: string}>}>
     */
    public static function spreads(): array
    {
        return [
            self::SPREAD_ONE => [
                'label' => 'One Card',
                'subtitle' => 'Quick Clarity',
                /** Journey HTML s3 option title / body. */
                'journey_title' => '1 card · Quick answer',
                'journey_sub' => 'One clear message for today',
                'count' => 1,
                'positions' => [
                    [
                        'key' => 'quick_clarity',
                        'label' => 'Your card',
                        'prompt' => 'What do I need to understand right now?',
                    ],
                ],
            ],
            self::SPREAD_THREE => [
                'label' => 'Three Cards',
                'subtitle' => 'Deeper Insight',
                'journey_title' => '3 cards · Deeper look',
                'journey_sub' => 'Situation · Challenge · Guidance',
                'count' => 3,
                'positions' => [
                    [
                        'key' => 'situation',
                        'label' => 'Situation',
                        'prompt' => 'What is happening around this question?',
                    ],
                    [
                        'key' => 'challenge',
                        'label' => 'Challenge',
                        'prompt' => 'What may be making this difficult or unclear?',
                    ],
                    [
                        'key' => 'guidance',
                        'label' => 'Guidance',
                        'prompt' => 'What perspective may help me move forward?',
                    ],
                ],
            ],
        ];
    }

    public static function categoryKeys(): array
    {
        return array_keys(self::categories());
    }

    public static function spreadKeys(): array
    {
        return array_keys(self::spreads());
    }

    public static function disclaimer(): string
    {
        return 'Tarot Reflection is for personal reflection and entertainment. Cards do not prove another person’s thoughts, guarantee future events, diagnose conditions, or give certain financial, medical, or legal outcomes.';
    }

    /**
     * Optional closing reflection prompt (not a separate CTA).
     */
    public static function reflectionPrompt(string $spreadType): string
    {
        if ($spreadType === self::SPREAD_ONE) {
            return TarotCatalog::spreads()[self::SPREAD_ONE]['positions'][0]['prompt'];
        }

        return 'Which Guidance insight feels most useful to carry into your next small step?';
    }

    public static function categoryLabel(string $key): string
    {
        return self::categories()[$key]['label'] ?? $key;
    }

    public static function spreadLabel(string $key): string
    {
        $spread = self::spreads()[$key] ?? null;
        if ($spread === null) {
            return $key;
        }

        return $spread['label'].' · '.$spread['subtitle'];
    }
}
