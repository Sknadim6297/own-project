<?php

namespace App\Support\Tarot;

/**
 * Journey reading copy for the YuktiOne Tarot Reflection flow.
 *
 * Content source: html/YuktiOne Tarot Reflection - new journey.html
 * (deck MAJ/SUITS/MACT/SACT and FOCUS arrays in page script).
 */
final class TarotJourneyReadingContent
{
    /**
     * @return array<string, array{
     *     name: string,
     *     suit: string,
     *     number: string,
     *     keywords: list<string>,
     *     line: string,
     *     action: string
     * }>
     */
    public static function cards(): array
    {
        return self::CARD_DATA;
    }

    /**
     * @return array<string, array{label: string, lens: string, for: string}>
     */
    public static function focusPhrases(): array
    {
        return self::FOCUS_DATA;
    }

    /**
     * @return array{name: string, suit: string, number: string, keywords: list<string>, line: string, action: string}|null
     */
    public static function forCard(string $cardId): ?array
    {
        return self::CARD_DATA[$cardId] ?? null;
    }

    /** @var array<string, array{name: string, suit: string, number: string, keywords: list<string>, line: string, action: string}> */
    private const CARD_DATA = [
        'major_00' => [
            'name' => 'The Fool',
            'suit' => 'Major',
            'number' => '0',
            'keywords' => [
                'New beginnings',
                'Spontaneity',
                'Trust',
            ],
            'line' => 'A fresh start asks for trust more than certainty.',
            'action' => 'take the first step with an open mind',
        ],
        'major_01' => [
            'name' => 'The Magician',
            'suit' => 'Major',
            'number' => 'I',
            'keywords' => [
                'Skill',
                'Manifestation',
                'Resourcefulness',
            ],
            'line' => 'You already hold the tools you need.',
            'action' => 'use the skills you already have',
        ],
        'major_02' => [
            'name' => 'The High Priestess',
            'suit' => 'Major',
            'number' => 'II',
            'keywords' => [
                'Intuition',
                'Inner knowledge',
                'Mystery',
            ],
            'line' => 'The quiet answer inside you deserves a hearing.',
            'action' => 'trust your quiet inner voice',
        ],
        'major_03' => [
            'name' => 'The Empress',
            'suit' => 'Major',
            'number' => 'III',
            'keywords' => [
                'Nurture',
                'Abundance',
                'Fertility',
            ],
            'line' => 'What you nurture now will grow.',
            'action' => 'nurture what you want to grow',
        ],
        'major_04' => [
            'name' => 'The Emperor',
            'suit' => 'Major',
            'number' => 'IV',
            'keywords' => [
                'Authority',
                'Structure',
                'Stability',
            ],
            'line' => 'Clear structure brings calm.',
            'action' => 'put a simple structure in place',
        ],
        'major_05' => [
            'name' => 'The Hierophant',
            'suit' => 'Major',
            'number' => 'V',
            'keywords' => [
                'Tradition',
                'Guidance',
                'Wisdom',
            ],
            'line' => 'Wisdom from a trusted source can help.',
            'action' => 'learn from someone you trust',
        ],
        'major_06' => [
            'name' => 'The Lovers',
            'suit' => 'Major',
            'number' => 'VI',
            'keywords' => [
                'Love',
                'Choice',
                'Union',
            ],
            'line' => 'Choose what matches your values.',
            'action' => 'choose what fits your values',
        ],
        'major_07' => [
            'name' => 'The Chariot',
            'suit' => 'Major',
            'number' => 'VII',
            'keywords' => [
                'Focus',
                'Willpower',
                'Progress',
            ],
            'line' => 'Steady control moves you forward.',
            'action' => 'stay focused and keep moving',
        ],
        'major_08' => [
            'name' => 'Strength',
            'suit' => 'Major',
            'number' => 'VIII',
            'keywords' => [
                'Courage',
                'Compassion',
                'Self-mastery',
            ],
            'line' => 'Gentle strength works better than force.',
            'action' => 'be patient and gentle with yourself',
        ],
        'major_09' => [
            'name' => 'The Hermit',
            'suit' => 'Major',
            'number' => 'IX',
            'keywords' => [
                'Introspection',
                'Insight',
                'Solitude',
            ],
            'line' => 'A little time alone brings clarity.',
            'action' => 'take quiet time to think',
        ],
        'major_10' => [
            'name' => 'Wheel of Fortune',
            'suit' => 'Major',
            'number' => 'X',
            'keywords' => [
                'Change',
                'Cycles',
                'Destiny',
            ],
            'line' => 'Things are moving; flow with the turn.',
            'action' => 'flow with the change',
        ],
        'major_11' => [
            'name' => 'Justice',
            'suit' => 'Major',
            'number' => 'XI',
            'keywords' => [
                'Fairness',
                'Integrity',
                'Balance',
            ],
            'line' => 'Honest choices bring fair outcomes.',
            'action' => 'be honest and fair',
        ],
        'major_12' => [
            'name' => 'The Hanged Man',
            'suit' => 'Major',
            'number' => 'XII',
            'keywords' => [
                'New perspective',
                'Surrender',
                'Patience',
            ],
            'line' => 'Pausing can show you a new angle.',
            'action' => 'pause and look from a new angle',
        ],
        'major_13' => [
            'name' => 'Death',
            'suit' => 'Major',
            'number' => 'XIII',
            'keywords' => [
                'Transformation',
                'Rebirth',
                'Release',
            ],
            'line' => 'Letting something end makes room for something new.',
            'action' => 'let go so something new can begin',
        ],
        'major_14' => [
            'name' => 'Temperance',
            'suit' => 'Major',
            'number' => 'XIV',
            'keywords' => [
                'Balance',
                'Harmony',
                'Healing',
            ],
            'line' => 'Small, balanced steps bring healing.',
            'action' => 'take small, balanced steps',
        ],
        'major_15' => [
            'name' => 'The Devil',
            'suit' => 'Major',
            'number' => 'XV',
            'keywords' => [
                'Attachment',
                'Materialism',
                'Limitation',
            ],
            'line' => 'Notice what has too strong a hold on you.',
            'action' => 'loosen what holds you too tightly',
        ],
        'major_16' => [
            'name' => 'The Tower',
            'suit' => 'Major',
            'number' => 'XVI',
            'keywords' => [
                'Disruption',
                'Awakening',
                'Transformation',
            ],
            'line' => 'A shake-up can clear the way for truth.',
            'action' => 'let the truth clear the way',
        ],
        'major_17' => [
            'name' => 'The Star',
            'suit' => 'Major',
            'number' => 'XVII',
            'keywords' => [
                'Hope',
                'Healing',
                'Renewal',
            ],
            'line' => 'Hope returns; trust the healing.',
            'action' => 'hold on to hope',
        ],
        'major_18' => [
            'name' => 'The Moon',
            'suit' => 'Major',
            'number' => 'XVIII',
            'keywords' => [
                'Intuition',
                'Subconscious',
                'Illusion',
            ],
            'line' => 'Not everything is clear yet; move gently.',
            'action' => 'move gently while things are unclear',
        ],
        'major_19' => [
            'name' => 'The Sun',
            'suit' => 'Major',
            'number' => 'XIX',
            'keywords' => [
                'Joy',
                'Vitality',
                'Success',
            ],
            'line' => 'Warmth and clarity are with you.',
            'action' => 'enjoy and share what is going well',
        ],
        'major_20' => [
            'name' => 'Judgement',
            'suit' => 'Major',
            'number' => 'XX',
            'keywords' => [
                'Rebirth',
                'Awakening',
                'Renewal',
            ],
            'line' => 'Look back honestly, then rise.',
            'action' => 'review honestly and rise',
        ],
        'major_21' => [
            'name' => 'The World',
            'suit' => 'Major',
            'number' => 'XXI',
            'keywords' => [
                'Completion',
                'Integration',
                'Fulfilment',
            ],
            'line' => 'A cycle is complete; celebrate it.',
            'action' => 'celebrate and close the chapter',
        ],
        'wands_ace' => [
            'name' => 'Ace of Wands',
            'suit' => 'Wands',
            'number' => 'A',
            'keywords' => [
                'New initiative',
                'Creative energy',
                'Momentum',
            ],
            'line' => 'A new spark wants to be acted on.',
            'action' => 'act on the new spark',
        ],
        'wands_02' => [
            'name' => 'Two of Wands',
            'suit' => 'Wands',
            'number' => '2',
            'keywords' => [
                'Vision',
                'Planning',
                'Opportunity',
            ],
            'line' => 'Plan your next step with a wider view.',
            'action' => 'plan with a wider view',
        ],
        'wands_03' => [
            'name' => 'Three of Wands',
            'suit' => 'Wands',
            'number' => '3',
            'keywords' => [
                'Expansion',
                'Foresight',
                'Opportunity',
            ],
            'line' => 'Your efforts are starting to travel.',
            'action' => 'keep building outward',
        ],
        'wands_04' => [
            'name' => 'Four of Wands',
            'suit' => 'Wands',
            'number' => '4',
            'keywords' => [
                'Celebration',
                'Home',
                'Stability',
            ],
            'line' => 'Pause to enjoy what you have built.',
            'action' => 'enjoy what you have built',
        ],
        'wands_05' => [
            'name' => 'Five of Wands',
            'suit' => 'Wands',
            'number' => '5',
            'keywords' => [
                'Competition',
                'Conflict',
                'Rivalry',
            ],
            'line' => 'Some friction is helping you sharpen.',
            'action' => 'use friction to sharpen yourself',
        ],
        'wands_06' => [
            'name' => 'Six of Wands',
            'suit' => 'Wands',
            'number' => '6',
            'keywords' => [
                'Victory',
                'Progress',
                'Support',
            ],
            'line' => 'Your progress deserves to be seen.',
            'action' => 'let your progress be seen',
        ],
        'wands_07' => [
            'name' => 'Seven of Wands',
            'suit' => 'Wands',
            'number' => '7',
            'keywords' => [
                'Defence',
                'Courage',
                'Perseverance',
            ],
            'line' => 'Hold your ground with calm confidence.',
            'action' => 'hold your ground calmly',
        ],
        'wands_08' => [
            'name' => 'Eight of Wands',
            'suit' => 'Wands',
            'number' => '8',
            'keywords' => [
                'Momentum',
                'Movement',
                'Quick results',
            ],
            'line' => 'Things can move quickly now.',
            'action' => 'move while things are moving',
        ],
        'wands_09' => [
            'name' => 'Nine of Wands',
            'suit' => 'Wands',
            'number' => '9',
            'keywords' => [
                'Resilience',
                'Endurance',
                'Recovery',
            ],
            'line' => 'You may be tired, but you\'re nearly there.',
            'action' => 'keep going, you are nearly there',
        ],
        'wands_10' => [
            'name' => 'Ten of Wands',
            'suit' => 'Wands',
            'number' => '10',
            'keywords' => [
                'Responsibility',
                'Effort',
                'Completion',
            ],
            'line' => 'You may be carrying too much alone.',
            'action' => 'share the load',
        ],
        'wands_page' => [
            'name' => 'Page of Wands',
            'suit' => 'Wands',
            'number' => 'P',
            'keywords' => [
                'Inspiration',
                'New beginnings',
                'Exploration',
            ],
            'line' => 'Explore the idea that excites you.',
            'action' => 'explore the idea that excites you',
        ],
        'wands_knight' => [
            'name' => 'Knight of Wands',
            'suit' => 'Wands',
            'number' => 'Kn',
            'keywords' => [
                'Action',
                'Passion',
                'Adventure',
            ],
            'line' => 'Energy is high; aim it well.',
            'action' => 'aim your energy well',
        ],
        'wands_queen' => [
            'name' => 'Queen of Wands',
            'suit' => 'Wands',
            'number' => 'Q',
            'keywords' => [
                'Confidence',
                'Leadership',
                'Creativity',
            ],
            'line' => 'Lead with warmth and self-belief.',
            'action' => 'lead with warmth',
        ],
        'wands_king' => [
            'name' => 'King of Wands',
            'suit' => 'Wands',
            'number' => 'K',
            'keywords' => [
                'Vision',
                'Leadership',
                'Execution',
            ],
            'line' => 'Think big and lead the way.',
            'action' => 'think big and lead',
        ],
        'cups_ace' => [
            'name' => 'Ace of Cups',
            'suit' => 'Cups',
            'number' => 'A',
            'keywords' => [
                'Love',
                'Emotional fulfilment',
                'New beginnings',
            ],
            'line' => 'Your heart is open to something new.',
            'action' => 'open your heart',
        ],
        'cups_02' => [
            'name' => 'Two of Cups',
            'suit' => 'Cups',
            'number' => '2',
            'keywords' => [
                'Connection',
                'Partnership',
                'Harmony',
            ],
            'line' => 'A connection grows through give and take.',
            'action' => 'give and take equally',
        ],
        'cups_03' => [
            'name' => 'Three of Cups',
            'suit' => 'Cups',
            'number' => '3',
            'keywords' => [
                'Friendship',
                'Celebration',
                'Community',
            ],
            'line' => 'Share joy with the people around you.',
            'action' => 'share joy with friends',
        ],
        'cups_04' => [
            'name' => 'Four of Cups',
            'suit' => 'Cups',
            'number' => '4',
            'keywords' => [
                'Contemplation',
                'Reflection',
                'New perspective',
            ],
            'line' => 'Look again at what\'s being offered.',
            'action' => 'look again at what is offered',
        ],
        'cups_05' => [
            'name' => 'Five of Cups',
            'suit' => 'Cups',
            'number' => '5',
            'keywords' => [
                'Loss',
                'Regret',
                'Hope ahead',
            ],
            'line' => 'Grieve what\'s gone, then notice what remains.',
            'action' => 'notice what still remains',
        ],
        'cups_06' => [
            'name' => 'Six of Cups',
            'suit' => 'Cups',
            'number' => '6',
            'keywords' => [
                'Nostalgia',
                'Innocence',
                'Reunion',
            ],
            'line' => 'Kindness and good memories can guide you.',
            'action' => 'let kindness guide you',
        ],
        'cups_07' => [
            'name' => 'Seven of Cups',
            'suit' => 'Cups',
            'number' => '7',
            'keywords' => [
                'Choices',
                'Fantasy',
                'Illusion',
            ],
            'line' => 'Too many options; pick what\'s real.',
            'action' => 'choose what is real',
        ],
        'cups_08' => [
            'name' => 'Eight of Cups',
            'suit' => 'Cups',
            'number' => '8',
            'keywords' => [
                'Letting go',
                'Moving on',
                'Higher path',
            ],
            'line' => 'It\'s okay to leave what no longer fills you.',
            'action' => 'release what drains you',
        ],
        'cups_09' => [
            'name' => 'Nine of Cups',
            'suit' => 'Cups',
            'number' => '9',
            'keywords' => [
                'Satisfaction',
                'Contentment',
                'Fulfilment',
            ],
            'line' => 'Take a moment to feel satisfied.',
            'action' => 'feel grateful for what you have',
        ],
        'cups_10' => [
            'name' => 'Ten of Cups',
            'suit' => 'Cups',
            'number' => '10',
            'keywords' => [
                'Family',
                'Harmony',
                'Fulfilment',
            ],
            'line' => 'Emotional peace with the people you love.',
            'action' => 'nurture your close bonds',
        ],
        'cups_page' => [
            'name' => 'Page of Cups',
            'suit' => 'Cups',
            'number' => 'P',
            'keywords' => [
                'New feelings',
                'Creativity',
                'Intuition',
            ],
            'line' => 'Listen to soft feelings and new ideas.',
            'action' => 'listen to soft feelings',
        ],
        'cups_knight' => [
            'name' => 'Knight of Cups',
            'suit' => 'Cups',
            'number' => 'Kn',
            'keywords' => [
                'Romance',
                'Inspiration',
                'Flow',
            ],
            'line' => 'Follow your heart, with your eyes open.',
            'action' => 'follow your heart wisely',
        ],
        'cups_queen' => [
            'name' => 'Queen of Cups',
            'suit' => 'Cups',
            'number' => 'Q',
            'keywords' => [
                'Compassion',
                'Emotional wisdom',
                'Nurturing',
            ],
            'line' => 'Care for others, and for yourself.',
            'action' => 'care for yourself too',
        ],
        'cups_king' => [
            'name' => 'King of Cups',
            'suit' => 'Cups',
            'number' => 'K',
            'keywords' => [
                'Emotional balance',
                'Wisdom',
                'Control',
            ],
            'line' => 'Stay calm and kind under pressure.',
            'action' => 'stay calm and kind',
        ],
        'swords_ace' => [
            'name' => 'Ace of Swords',
            'suit' => 'Swords',
            'number' => 'A',
            'keywords' => [
                'Clarity',
                'Truth',
                'New direction',
            ],
            'line' => 'A clear thought cuts through confusion.',
            'action' => 'say the clear truth',
        ],
        'swords_02' => [
            'name' => 'Two of Swords',
            'suit' => 'Swords',
            'number' => '2',
            'keywords' => [
                'Decision',
                'Inner conflict',
                'Pause',
            ],
            'line' => 'A decision is waiting to be faced.',
            'action' => 'face the decision',
        ],
        'swords_03' => [
            'name' => 'Three of Swords',
            'suit' => 'Swords',
            'number' => '3',
            'keywords' => [
                'Heartbreak',
                'Sorrow',
                'Healing',
            ],
            'line' => 'Let the hurt be felt so it can heal.',
            'action' => 'let the hurt heal',
        ],
        'swords_04' => [
            'name' => 'Four of Swords',
            'suit' => 'Swords',
            'number' => '4',
            'keywords' => [
                'Rest',
                'Recovery',
                'Reflection',
            ],
            'line' => 'Rest is part of the solution.',
            'action' => 'rest before you act',
        ],
        'swords_05' => [
            'name' => 'Five of Swords',
            'suit' => 'Swords',
            'number' => '5',
            'keywords' => [
                'Victory',
                'Conflict',
                'Moving on',
            ],
            'line' => 'Ask whether winning is worth the cost.',
            'action' => 'choose peace over winning',
        ],
        'swords_06' => [
            'name' => 'Six of Swords',
            'suit' => 'Swords',
            'number' => '6',
            'keywords' => [
                'Transition',
                'Moving forward',
                'Healing',
            ],
            'line' => 'You\'re moving towards calmer water.',
            'action' => 'move towards calmer ground',
        ],
        'swords_07' => [
            'name' => 'Seven of Swords',
            'suit' => 'Swords',
            'number' => '7',
            'keywords' => [
                'Strategy',
                'Caution',
                'Deception',
            ],
            'line' => 'Think carefully about your approach.',
            'action' => 'plan your approach carefully',
        ],
        'swords_08' => [
            'name' => 'Eight of Swords',
            'suit' => 'Swords',
            'number' => '8',
            'keywords' => [
                'Limitation',
                'Feeling trapped',
                'New perspective',
            ],
            'line' => 'The limits may be looser than they look.',
            'action' => 'question your limits',
        ],
        'swords_09' => [
            'name' => 'Nine of Swords',
            'suit' => 'Swords',
            'number' => '9',
            'keywords' => [
                'Anxiety',
                'Worry',
                'Overthinking',
            ],
            'line' => 'Worry feels bigger alone; talk it out.',
            'action' => 'talk your worries out',
        ],
        'swords_10' => [
            'name' => 'Ten of Swords',
            'suit' => 'Swords',
            'number' => '10',
            'keywords' => [
                'Painful ending',
                'Release',
                'New beginning',
            ],
            'line' => 'The hardest part is ending.',
            'action' => 'let the ending happen',
        ],
        'swords_page' => [
            'name' => 'Page of Swords',
            'suit' => 'Swords',
            'number' => 'P',
            'keywords' => [
                'Curiosity',
                'Clarity',
                'New ideas',
            ],
            'line' => 'Ask questions and stay alert.',
            'action' => 'ask good questions',
        ],
        'swords_knight' => [
            'name' => 'Knight of Swords',
            'suit' => 'Swords',
            'number' => 'Kn',
            'keywords' => [
                'Action',
                'Speed',
                'Focus',
            ],
            'line' => 'Move fast, but don\'t rush others.',
            'action' => 'act fast but kindly',
        ],
        'swords_queen' => [
            'name' => 'Queen of Swords',
            'suit' => 'Swords',
            'number' => 'Q',
            'keywords' => [
                'Clarity',
                'Independence',
                'Discernment',
            ],
            'line' => 'Speak clearly and kindly.',
            'action' => 'speak clearly and kindly',
        ],
        'swords_king' => [
            'name' => 'King of Swords',
            'suit' => 'Swords',
            'number' => 'K',
            'keywords' => [
                'Clarity',
                'Authority',
                'Decisiveness',
            ],
            'line' => 'Decide with a clear, fair mind.',
            'action' => 'decide with a fair mind',
        ],
        'pentacles_ace' => [
            'name' => 'Ace of Pentacles',
            'suit' => 'Pentacles',
            'number' => 'A',
            'keywords' => [
                'Opportunity',
                'Abundance',
                'Manifestation',
            ],
            'line' => 'A practical opportunity is appearing.',
            'action' => 'take the practical opportunity',
        ],
        'pentacles_02' => [
            'name' => 'Two of Pentacles',
            'suit' => 'Pentacles',
            'number' => '2',
            'keywords' => [
                'Balance',
                'Adaptability',
                'Priorities',
            ],
            'line' => 'Juggle with care and set priorities.',
            'action' => 'set clear priorities',
        ],
        'pentacles_03' => [
            'name' => 'Three of Pentacles',
            'suit' => 'Pentacles',
            'number' => '3',
            'keywords' => [
                'Collaboration',
                'Skill',
                'Growth',
            ],
            'line' => 'Good work grows through teamwork.',
            'action' => 'work with others',
        ],
        'pentacles_04' => [
            'name' => 'Four of Pentacles',
            'suit' => 'Pentacles',
            'number' => '4',
            'keywords' => [
                'Security',
                'Control',
                'Preservation',
            ],
            'line' => 'Safety is good; holding too tight isn\'t.',
            'action' => 'hold on, but not too tightly',
        ],
        'pentacles_05' => [
            'name' => 'Five of Pentacles',
            'suit' => 'Pentacles',
            'number' => '5',
            'keywords' => [
                'Hardship',
                'Insecurity',
                'Support',
            ],
            'line' => 'Help is closer than it seems.',
            'action' => 'ask for help',
        ],
        'pentacles_06' => [
            'name' => 'Six of Pentacles',
            'suit' => 'Pentacles',
            'number' => '6',
            'keywords' => [
                'Generosity',
                'Fairness',
                'Support',
            ],
            'line' => 'Giving and receiving in balance.',
            'action' => 'give and receive fairly',
        ],
        'pentacles_07' => [
            'name' => 'Seven of Pentacles',
            'suit' => 'Pentacles',
            'number' => '7',
            'keywords' => [
                'Patience',
                'Long-term growth',
                'Reward',
            ],
            'line' => 'Your effort needs time to grow.',
            'action' => 'be patient with your effort',
        ],
        'pentacles_08' => [
            'name' => 'Eight of Pentacles',
            'suit' => 'Pentacles',
            'number' => '8',
            'keywords' => [
                'Skill',
                'Mastery',
                'Dedication',
            ],
            'line' => 'Steady practice builds mastery.',
            'action' => 'practise steadily',
        ],
        'pentacles_09' => [
            'name' => 'Nine of Pentacles',
            'suit' => 'Pentacles',
            'number' => '9',
            'keywords' => [
                'Grace',
                'Abundance',
                'Independence',
            ],
            'line' => 'Enjoy what your effort has earned.',
            'action' => 'enjoy what you have earned',
        ],
        'pentacles_10' => [
            'name' => 'Ten of Pentacles',
            'suit' => 'Pentacles',
            'number' => '10',
            'keywords' => [
                'Legacy',
                'Abundance',
                'Stability',
            ],
            'line' => 'You\'re building something that lasts.',
            'action' => 'build for the long term',
        ],
        'pentacles_page' => [
            'name' => 'Page of Pentacles',
            'suit' => 'Pentacles',
            'number' => 'P',
            'keywords' => [
                'Learning',
                'Opportunity',
                'Growth',
            ],
            'line' => 'Start learning something useful.',
            'action' => 'learn a useful skill',
        ],
        'pentacles_knight' => [
            'name' => 'Knight of Pentacles',
            'suit' => 'Pentacles',
            'number' => 'Kn',
            'keywords' => [
                'Discipline',
                'Progress',
                'Stability',
            ],
            'line' => 'Slow and steady works.',
            'action' => 'stay steady and reliable',
        ],
        'pentacles_queen' => [
            'name' => 'Queen of Pentacles',
            'suit' => 'Pentacles',
            'number' => 'Q',
            'keywords' => [
                'Nurture',
                'Abundance',
                'Security',
            ],
            'line' => 'Care for home, body and money.',
            'action' => 'care for home, body and money',
        ],
        'pentacles_king' => [
            'name' => 'King of Pentacles',
            'suit' => 'Pentacles',
            'number' => 'K',
            'keywords' => [
                'Leadership',
                'Prosperity',
                'Stability',
            ],
            'line' => 'Steady discipline builds wealth.',
            'action' => 'stay disciplined',
        ],
    ];

    /** @var array<string, array{label: string, lens: string, for: string}> */
    private const FOCUS_DATA = [
        'love-relationships' => [
            'label' => 'Love & Relationships',
            'lens' => 'in your relationships',
            'for' => 'in your relationships',
        ],
        'career-work' => [
            'label' => 'Career & Work',
            'lens' => 'at work',
            'for' => 'at work',
        ],
        'money-finances' => [
            'label' => 'Money & Finances',
            'lens' => 'with money',
            'for' => 'with your money',
        ],
        'personal-growth' => [
            'label' => 'Personal Growth',
            'lens' => 'in your personal growth',
            'for' => 'for your own growth',
        ],
        'life-direction' => [
            'label' => 'Life Direction',
            'lens' => 'in the direction your life is taking',
            'for' => 'as you choose your next steps',
        ],
        'general-guidance' => [
            'label' => 'General Guidance',
            'lens' => 'in your day-to-day life',
            'for' => 'in daily life',
        ],
    ];
}
