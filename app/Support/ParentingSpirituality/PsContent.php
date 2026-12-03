<?php

namespace App\Support\ParentingSpirituality;

/**
 * Client-approved content pack (CONTENT v3).
 */
class PsContent
{
    /**
     * Parenting Stress Check questions (CONTENT 01_Parenting_Stress).
     *
     * @return list<array{id:int,question:string,area:string,reverse:bool,scale:string}>
     */
    public static function stressQuestions(): array
    {
        return [
            ['id' => 1, 'question' => 'I feel overwhelmed by the number of things I have to manage as a parent.', 'area' => 'Overload', 'reverse' => false, 'scale' => 'frequency'],
            ['id' => 2, 'question' => 'I feel physically or mentally exhausted by my parenting responsibilities.', 'area' => 'Exhaustion', 'reverse' => false, 'scale' => 'frequency'],
            ['id' => 3, 'question' => 'I often feel guilty that I am not doing enough for my child.', 'area' => 'Guilt', 'reverse' => false, 'scale' => 'frequency'],
            ['id' => 4, 'question' => 'I find it difficult to stay patient when my child is upset or not cooperating.', 'area' => 'Patience', 'reverse' => false, 'scale' => 'frequency'],
            ['id' => 5, 'question' => 'I have someone I can genuinely ask for help when parenting feels difficult.', 'area' => 'Support', 'reverse' => true, 'scale' => 'frequency'],
            ['id' => 6, 'question' => 'I get enough time to rest, recover or do something that helps me recharge.', 'area' => 'Recovery', 'reverse' => true, 'scale' => 'frequency'],
            ['id' => 7, 'question' => 'Work, household responsibilities and parenting often compete for my attention.', 'area' => 'Work/Home Load', 'reverse' => false, 'scale' => 'frequency'],
            ['id' => 8, 'question' => 'I often feel that I am handling parenting challenges mostly on my own.', 'area' => 'Aloneness', 'reverse' => false, 'scale' => 'frequency'],
        ];
    }

    /**
     * Human-readable answer labels keyed by scale type and numeric value (1–5).
     * Scoring still uses the numeric values; labels are presentation only.
     *
     * @return array<string, array<int, string>>
     */
    public static function stressScaleLabels(): array
    {
        return [
            'frequency' => [
                1 => 'Never',
                2 => 'Rarely',
                3 => 'Sometimes',
                4 => 'Often',
                5 => 'Almost always',
            ],
            'agreement' => [
                1 => 'Strongly disagree',
                2 => 'Disagree',
                3 => 'Neither agree nor disagree',
                4 => 'Agree',
                5 => 'Strongly agree',
            ],
            'intensity' => [
                1 => 'Not at all',
                2 => 'Slightly',
                3 => 'Moderately',
                4 => 'Very',
                5 => 'Extremely',
            ],
        ];
    }

    /**
     * Labels for a single question (falls back to frequency).
     *
     * @return array<int, string>
     */
    public static function stressLabelsForQuestion(array $question): array
    {
        $scales = self::stressScaleLabels();
        $key = (string) ($question['scale'] ?? 'frequency');

        return $scales[$key] ?? $scales['frequency'];
    }

    /**
     * Unique pressure / parenting areas from the question bank (dynamic count).
     *
     * @return list<string>
     */
    public static function stressPressureAreas(): array
    {
        $areas = [];
        foreach (self::stressQuestions() as $question) {
            $area = trim((string) ($question['area'] ?? ''));
            if ($area !== '' && ! in_array($area, $areas, true)) {
                $areas[] = $area;
            }
        }

        return $areas;
    }

    /**
     * Age-group routine presets for Child Routine Planner auto-generate.
     *
     * @return array<string, array{label:string,min:int,max:int,study:int,play:int,screen:int,family:int,wake:string,bed:string,school_start:string,school_end:string}>
     */
    public static function routineAgePresets(): array
    {
        return [
            '3-5' => [
                'label' => 'Ages 3–5',
                'min' => 3,
                'max' => 5,
                'study' => 20,
                'play' => 90,
                'screen' => 20,
                'family' => 45,
                'wake' => '07:00',
                'bed' => '20:00',
                'school_start' => '09:00',
                'school_end' => '13:00',
            ],
            '6-9' => [
                'label' => 'Ages 6–9',
                'min' => 6,
                'max' => 9,
                'study' => 40,
                'play' => 60,
                'screen' => 30,
                'family' => 40,
                'wake' => '07:00',
                'bed' => '20:30',
                'school_start' => '08:30',
                'school_end' => '14:00',
            ],
            '10-12' => [
                'label' => 'Ages 10–12',
                'min' => 10,
                'max' => 12,
                'study' => 60,
                'play' => 45,
                'screen' => 45,
                'family' => 30,
                'wake' => '06:45',
                'bed' => '21:00',
                'school_start' => '08:00',
                'school_end' => '14:30',
            ],
            '13-18' => [
                'label' => 'Ages 13–18',
                'min' => 13,
                'max' => 18,
                'study' => 90,
                'play' => 30,
                'screen' => 60,
                'family' => 30,
                'wake' => '06:30',
                'bed' => '22:00',
                'school_start' => '08:00',
                'school_end' => '15:00',
            ],
        ];
    }

    /**
     * Quick-add activity name suggestions for manual routine tweaks.
     *
     * @return list<string>
     */
    public static function routineActivitySuggestions(): array
    {
        return [
            'Wake Up',
            'Morning Hygiene',
            'Breakfast',
            'School Preparation',
            'School Time',
            'Lunch',
            'Rest Time',
            'Homework',
            'Outdoor Play',
            'Creative Activities',
            'Family Time',
            'Dinner',
            'Bedtime Preparation',
            'Sleep',
        ];
    }

    /**
     * Default durations (minutes) for quick-add / custom activities.
     * Zero means an anchor point (start === end).
     *
     * @return array<string, int>
     */
    public static function routineDefaultDurations(): array
    {
        return [
            'Wake Up' => 0,
            'Morning Hygiene' => 20,
            'Breakfast' => 30,
            'School Preparation' => 20,
            'School Time' => 0,
            'Lunch' => 30,
            'Rest Time' => 15,
            'Homework' => 40,
            'Outdoor Play' => 45,
            'Creative Activities' => 45,
            'Family Time' => 30,
            'Dinner' => 30,
            'Bedtime Preparation' => 20,
            'Sleep' => 0,
            'Screen time' => 30,
            'Commute to school' => 20,
            'Commute home' => 20,
            'Tuition / activity' => 60,
            'Buffer / free time' => 30,
        ];
    }

    /**
     * @return array<string, array{title:string,content:string}>
     */
    public static function stressActions(): array
    {
        return [
            'Overload' => [
                'title' => 'Reduce the load, not your standards.',
                'content' => 'Choose one task this week that can be postponed, simplified or delegated.',
            ],
            'Exhaustion' => [
                'title' => 'Protect a small recovery window.',
                'content' => 'Block 15–20 minutes for uninterrupted rest or a restorative activity.',
            ],
            'Guilt' => [
                'title' => "Replace 'perfect parent' with 'good-enough parent'.",
                'content' => 'Write down one thing you did well for your child today.',
            ],
            'Patience' => [
                'title' => 'Create a pause before responding.',
                'content' => 'When tension rises, pause for 10 seconds, lower your voice and respond to the issue—not the emotion.',
            ],
            'Support' => [
                'title' => 'Make support specific.',
                'content' => 'Ask one person for one concrete task instead of asking generally for help.',
            ],
            'Recovery' => [
                'title' => 'Treat recovery as part of parenting.',
                'content' => 'Schedule one small activity that restores you and protect it like an appointment.',
            ],
            'Work/Home Load' => [
                'title' => 'Separate urgent from important.',
                'content' => 'Pick the three non-negotiables for today; let lower-priority tasks wait.',
            ],
            'Aloneness' => [
                'title' => 'Build one reliable support point.',
                'content' => 'Identify one trusted person or professional you could contact when things feel too heavy.',
            ],
        ];
    }

    /**
     * Pressure area groups for ranking (logic sheet).
     *
     * @return array<string, list<string>>
     */
    public static function stressAreaGroups(): array
    {
        return [
            'overload' => ['Overload', 'Work/Home Load'],
            'exhaustion' => ['Exhaustion'],
            'guilt_patience' => ['Guilt', 'Patience'],
            'support_recovery' => ['Support', 'Recovery', 'Aloneness'],
        ];
    }

    /**
     * @return list<array{q:int,a:string,b:string,prompt:string}>
     */
    public static function valuePairs(): array
    {
        return [
            ['q' => 1, 'a' => 'Freedom', 'b' => 'Security', 'prompt' => 'Which matters more to you right now?'],
            ['q' => 2, 'a' => 'Connection', 'b' => 'Independence', 'prompt' => 'Which feels more important to you right now?'],
            ['q' => 3, 'a' => 'Creativity', 'b' => 'Stability', 'prompt' => 'Which gives you more energy?'],
            ['q' => 4, 'a' => 'Growth', 'b' => 'Comfort', 'prompt' => 'Which would you rather move toward?'],
            ['q' => 5, 'a' => 'Contribution', 'b' => 'Achievement', 'prompt' => 'Which feels more meaningful?'],
            ['q' => 6, 'a' => 'Adventure', 'b' => 'Predictability', 'prompt' => 'Which would you choose for the next chapter?'],
            ['q' => 7, 'a' => 'Learning', 'b' => 'Recognition', 'prompt' => 'Which would you still want without external praise?'],
            ['q' => 8, 'a' => 'Family', 'b' => 'Ambition', 'prompt' => 'Which needs more attention from you right now?'],
            ['q' => 9, 'a' => 'Honesty', 'b' => 'Harmony', 'prompt' => 'Which would you prioritise in a difficult conversation?'],
            ['q' => 10, 'a' => 'Health', 'b' => 'Productivity', 'prompt' => 'Which should influence your schedule more?'],
            ['q' => 11, 'a' => 'Purpose', 'b' => 'Pleasure', 'prompt' => 'Which feels more important when making a major decision?'],
            ['q' => 12, 'a' => 'Belonging', 'b' => 'Self-expression', 'prompt' => 'Which would you like more of right now?'],
            ['q' => 13, 'a' => 'Compassion', 'b' => 'Fairness', 'prompt' => 'Which principle matters more in conflict?'],
            ['q' => 14, 'a' => 'Curiosity', 'b' => 'Certainty', 'prompt' => 'Which helps you make better decisions?'],
            ['q' => 15, 'a' => 'Discipline', 'b' => 'Spontaneity', 'prompt' => 'Which quality would you like to practise more?'],
            ['q' => 16, 'a' => 'Peace', 'b' => 'Progress', 'prompt' => 'Which would you choose if you could strengthen only one this year?'],
        ];
    }

    /**
     * @return array<string, array{theme:string,action:string}>
     */
    public static function valueMappings(): array
    {
        return [
            'Freedom' => ['theme' => 'Autonomy / Choice', 'action' => 'Create one area of the week with fewer unnecessary constraints.'],
            'Security' => ['theme' => 'Stability / Safety', 'action' => 'Review one financial, work or home uncertainty and define a practical next step.'],
            'Connection' => ['theme' => 'Relationships / Belonging', 'action' => 'Schedule one meaningful conversation or shared activity.'],
            'Independence' => ['theme' => 'Autonomy / Confidence', 'action' => 'Take ownership of one decision you have been postponing.'],
            'Creativity' => ['theme' => 'Expression / Exploration', 'action' => 'Make 30 minutes for creating, designing or experimenting.'],
            'Stability' => ['theme' => 'Security / Structure', 'action' => 'Create one repeatable routine that reduces daily friction.'],
            'Growth' => ['theme' => 'Learning / Development', 'action' => 'Choose one skill or area to improve over the next month.'],
            'Comfort' => ['theme' => 'Wellbeing / Ease', 'action' => 'Remove one avoidable source of friction from your week.'],
            'Contribution' => ['theme' => 'Service / Impact', 'action' => 'Identify one person, team or cause you can help meaningfully.'],
            'Achievement' => ['theme' => 'Progress / Mastery', 'action' => 'Define one measurable milestone and the smallest next action.'],
            'Adventure' => ['theme' => 'Exploration / Novelty', 'action' => 'Try one new place, activity or learning experience.'],
            'Predictability' => ['theme' => 'Structure / Stability', 'action' => 'Clarify one uncertain commitment or decision.'],
            'Learning' => ['theme' => 'Curiosity / Mastery', 'action' => 'Set one learning goal and a weekly practice slot.'],
            'Recognition' => ['theme' => 'Achievement / Visibility', 'action' => 'Identify work that deserves clearer evidence or communication of impact.'],
            'Family' => ['theme' => 'Relationships / Care', 'action' => 'Protect one recurring family connection point.'],
            'Ambition' => ['theme' => 'Progress / Achievement', 'action' => 'Choose one stretch goal and define the next measurable step.'],
            'Honesty' => ['theme' => 'Integrity / Authenticity', 'action' => 'Have one conversation where you state your position clearly and respectfully.'],
            'Harmony' => ['theme' => 'Peace / Relationships', 'action' => 'Identify one conflict where a calmer boundary could reduce friction.'],
            'Health' => ['theme' => 'Wellbeing / Vitality', 'action' => 'Choose one sustainable routine that supports your physical wellbeing.'],
            'Productivity' => ['theme' => 'Progress / Effectiveness', 'action' => 'Remove or automate one low-value task.'],
            'Purpose' => ['theme' => 'Meaning / Contribution', 'action' => 'Connect one current task to the bigger reason it matters.'],
            'Pleasure' => ['theme' => 'Joy / Wellbeing', 'action' => 'Add one healthy, enjoyable activity without turning it into a productivity task.'],
            'Belonging' => ['theme' => 'Connection / Community', 'action' => 'Join or reconnect with one group, person or community.'],
            'Self-expression' => ['theme' => 'Creativity / Authenticity', 'action' => 'Make one decision that reflects your genuine preference rather than expectation.'],
            'Compassion' => ['theme' => 'Care / Empathy', 'action' => 'Practise one response that is firm without being harsh.'],
            'Fairness' => ['theme' => 'Integrity / Justice', 'action' => 'Clarify what fair treatment looks like for everyone involved.'],
            'Curiosity' => ['theme' => 'Learning / Exploration', 'action' => 'Replace one assumption with a question.'],
            'Certainty' => ['theme' => 'Security / Clarity', 'action' => 'List what is known, unknown and controllable in one decision.'],
            'Discipline' => ['theme' => 'Structure / Mastery', 'action' => 'Create a small repeatable habit rather than relying on motivation.'],
            'Spontaneity' => ['theme' => 'Freedom / Novelty', 'action' => 'Leave one small part of your week intentionally unplanned.'],
            'Peace' => ['theme' => 'Calm / Balance', 'action' => 'Protect one quiet period and reduce one avoidable source of noise.'],
            'Progress' => ['theme' => 'Growth / Achievement', 'action' => "Define what 'better' looks like and the next visible step."],
        ];
    }

    /**
     * Conversation guide rows from CONTENT 03.
     *
     * @return list<array<string, string>>
     */
    public static function conversationGuides(): array
    {
        return [
            [
                'situation' => 'screen_time',
                'situation_label' => 'Screen time',
                'age_band' => '8-12',
                'goal' => 'boundary',
                'goal_label' => 'Set a boundary without escalating',
                'opening' => "I know you want more time on the device. Let's talk about what feels fair and what we need to finish first.",
                'say' => 'First ask what they were doing and why stopping feels difficult. Then explain the boundary briefly. Offer a clear next chance to use the device.',
                'avoid' => "You're addicted. / Because I said so. / Threatening to take everything away.",
                'shutdown' => "If the child shuts down, pause the argument and say: 'We don't have to solve it this second. We can come back to it when we're calmer.'",
                'next' => 'Agree on one specific rule and one review time.',
            ],
            [
                'situation' => 'studies',
                'situation_label' => 'Studies',
                'age_band' => '8-12',
                'goal' => 'understand',
                'goal_label' => 'Understand resistance and create a workable plan',
                'opening' => 'I can see starting this feels difficult. Let’s figure out which part is getting in the way.',
                'say' => 'Ask whether the problem is understanding, boredom, fatigue, workload or fear of getting it wrong. Break the task into one small start.',
                'avoid' => 'Comparing them with other children. / Calling them lazy. / Turning every conversation into marks.',
                'shutdown' => 'Offer a short reset and return with one smaller task rather than repeating the whole lecture.',
                'next' => 'Choose one 20–30 minute study block and review how it went.',
            ],
            [
                'situation' => 'anger',
                'situation_label' => 'Anger',
                'age_band' => '8-12',
                'goal' => 'boundary',
                'goal_label' => 'Set a boundary while validating emotion',
                'opening' => "It's okay to be angry. It's not okay to hurt people or break things. Let's work out what happened.",
                'say' => 'Name the emotion without approving harmful behavior. Give space. Discuss the trigger after calm returns.',
                'avoid' => 'Shaming the child for being angry. / Arguing during peak anger. / Threatening consequences immediately.',
                'shutdown' => 'Give time to settle, then revisit the situation using short questions.',
                'next' => "Agree on one safe way to signal 'I need a break.'",
            ],
            [
                'situation' => 'friends',
                'situation_label' => 'Friends',
                'age_band' => '13-17',
                'goal' => 'understand',
                'goal_label' => 'Stay connected while discussing a concern',
                'opening' => 'I want to understand what happened from your side before I give my opinion.',
                'say' => "Ask open questions. Listen before advising. Separate the child's friend from the specific behavior you are concerned about.",
                'avoid' => 'Insulting the friend. / Interrogating. / Assuming the worst.',
                'shutdown' => 'If they stop talking, reassure them that the door is open and avoid forcing an immediate disclosure.',
                'next' => 'Ask one low-pressure follow-up question later.',
            ],
            [
                'situation' => 'confidence',
                'situation_label' => 'Confidence',
                'age_band' => '8-17',
                'goal' => 'reassure',
                'goal_label' => 'Support confidence without empty praise',
                'opening' => 'I noticed how you handled that. What part felt difficult, and what helped you keep going?',
                'say' => 'Praise effort, strategy and persistence. Ask what they want help with rather than immediately fixing it.',
                'avoid' => "Comparing siblings. / 'You're the best' when the child is struggling. / Taking over every problem.",
                'shutdown' => 'If they reject praise, keep it specific and factual rather than arguing with them.',
                'next' => 'Identify one skill they want to practise this week.',
            ],
            [
                'situation' => 'discipline',
                'situation_label' => 'Discipline',
                'age_band' => '5-12',
                'goal' => 'boundary',
                'goal_label' => 'Set a clear boundary without humiliation',
                'opening' => 'We need to talk about what happened and what the rule is. I want us to work out what happens next.',
                'say' => 'State the behavior, the boundary and the consequence calmly. Keep the consequence proportionate and predictable.',
                'avoid' => 'Name-calling. / Public shaming. / Changing consequences in anger.',
                'shutdown' => 'If the child refuses to talk, give a short pause and return to the same boundary later.',
                'next' => 'Restate the rule and agree on the next opportunity to repair.',
            ],
        ];
    }

    /**
     * Selection filters for the mindfulness practice browser.
     *
     * @return array<string, string>
     */
    public static function mindfulnessSelectionCategories(): array
    {
        return [
            'relax' => 'Relax',
            'focus' => 'Focus',
            'stress' => 'Reduce Everyday Stress',
            'rest' => 'Prepare for Rest',
            'reflection' => 'Self-Reflection',
            'emotional' => 'Emotional Balance',
        ];
    }

    /**
     * Human labels for supported session durations (minutes).
     *
     * @return array<int, string>
     */
    public static function mindfulnessDurationLabels(): array
    {
        return [
            1 => 'Quick Pause',
            3 => 'Short Reset',
            5 => 'Daily Practice',
            10 => 'Extended Practice',
            15 => 'Longer Reflection',
        ];
    }

    /**
     * Full guided-practice catalogue. Scripts are stored as ordered instruction steps.
     *
     * @return list<array{
     *   id:string,
     *   name:string,
     *   description:string,
     *   category:string,
     *   category_label:string,
     *   icon:string,
     *   durations:list<int>,
     *   purpose:string,
     *   steps:list<string>,
     *   legacy_state:?string,
     *   legacy_practice:string,
     *   is_new:bool
     * }>
     */
    public static function mindfulnessCatalogue(): array
    {
        $categories = self::mindfulnessSelectionCategories();

        $rows = [
            [
                'id' => 'gentle-breathing-awareness',
                'name' => 'Gentle Breathing Awareness',
                'description' => 'A soft check-in with your natural breath to settle body and mind.',
                'category' => 'relax',
                'icon' => 'leaf',
                'durations' => [1, 3, 5],
                'purpose' => 'Settle the body',
                'legacy_state' => 'stressed',
                'legacy_practice' => 'Breathing',
                'is_new' => false,
                'steps' => [
                    'Find a comfortable sitting position, or lie down if that feels better.',
                    'You may keep your eyes open with a soft gaze, or close them if you prefer.',
                    'Gently let your shoulders drop.',
                    'Notice your breathing without trying to change it.',
                    'Slowly breathe in through the nose if that feels comfortable.',
                    'Slowly breathe out, allowing the exhale to feel easy.',
                    'If your mind wanders, gently return your attention to the next breath.',
                    'When you are ready, bring your awareness back to the room.',
                ],
            ],
            [
                'id' => 'calm-breathing',
                'name' => 'Calm Breathing',
                'description' => 'A brief breathing practice with a slightly longer, unforced exhale.',
                'category' => 'relax',
                'icon' => 'leaf',
                'durations' => [1, 3, 5],
                'purpose' => 'Ease physical tension through gentle breath',
                'legacy_state' => null,
                'legacy_practice' => 'Breathing',
                'is_new' => true,
                'steps' => [
                    'Sit in a way that feels supported and upright enough to breathe easily.',
                    'Rest your hands where they feel natural.',
                    'Take a normal breath in.',
                    'Let the breath out a little more slowly than usual, without forcing it.',
                    'Notice the pause that may appear at the end of the exhale.',
                    'Continue at a pace that feels comfortable for you.',
                    'If anything feels strained, return to your ordinary breathing.',
                    'Finish by taking one easy breath and opening your attention outward.',
                ],
            ],
            [
                'id' => 'mindful-breathing-break',
                'name' => 'Mindful Breathing Break',
                'description' => 'A short reset you can use between tasks or conversations.',
                'category' => 'focus',
                'icon' => 'clock',
                'durations' => [1, 3],
                'purpose' => 'Create a quick pause in a busy day',
                'legacy_state' => null,
                'legacy_practice' => 'Breathing',
                'is_new' => true,
                'steps' => [
                    'Pause what you are doing for a moment.',
                    'Feel your feet on the floor or your body in the chair.',
                    'Take three natural breaths.',
                    'On each breath, notice the air moving in and out.',
                    'Let your shoulders soften a little if they can.',
                    'Choose one small next action to return to your day.',
                ],
            ],
            [
                'id' => 'gentle-body-scan',
                'name' => 'Gentle Body Scan',
                'description' => 'Move attention through the body slowly, noticing without fixing.',
                'category' => 'relax',
                'icon' => 'heart-pulse',
                'durations' => [5, 10, 15],
                'purpose' => 'Slow down and notice',
                'legacy_state' => 'overwhelmed',
                'legacy_practice' => 'Body scan',
                'is_new' => false,
                'steps' => [
                    'Find a comfortable position sitting or lying down.',
                    'You may keep your eyes open or closed.',
                    'Begin by noticing your feet and any sensations there.',
                    'Move your attention gently to your legs.',
                    'Notice your abdomen and the natural movement of breathing.',
                    'Bring awareness to your chest and shoulders.',
                    'Notice your face, jaw and forehead, allowing soft space if it appears.',
                    'At each area, notice tension without needing to change it.',
                    'Breathe slowly and allow each area to soften if it naturally does.',
                    'When ready, widen your attention to the whole body resting here.',
                ],
            ],
            [
                'id' => 'shoulder-jaw-relaxation',
                'name' => 'Shoulder and Jaw Relaxation',
                'description' => 'Release common holding patterns in the shoulders, neck and jaw.',
                'category' => 'relax',
                'icon' => 'heart-pulse',
                'durations' => [1, 3, 5],
                'purpose' => 'Ease tension in the upper body',
                'legacy_state' => null,
                'legacy_practice' => 'Body scan',
                'is_new' => true,
                'steps' => [
                    'Sit comfortably with your spine supported.',
                    'Lift your shoulders gently toward your ears, then let them drop.',
                    'Repeat that once more, a little slower.',
                    'Unclench your jaw and let your tongue rest softly.',
                    'Notice whether your forehead can soften.',
                    'Take two easy breaths while keeping the shoulders relaxed.',
                    'Return to your day with a little more space in the upper body.',
                ],
            ],
            [
                'id' => 'full-body-relaxation',
                'name' => 'Full Body Relaxation',
                'description' => 'A longer, unhurried practice for whole-body settling.',
                'category' => 'rest',
                'icon' => 'leaf',
                'durations' => [10, 15],
                'purpose' => 'Invite deep physical ease',
                'legacy_state' => null,
                'legacy_practice' => 'Body scan',
                'is_new' => true,
                'steps' => [
                    'Lie down or sit with full support.',
                    'Allow your arms and hands to rest heavily.',
                    'Notice your feet and invite them to feel heavy and warm.',
                    'Move slowly through the lower body, resting attention without effort.',
                    'Let the belly rise and fall with natural breath.',
                    'Soften the chest, shoulders and arms.',
                    'Let the neck and face release any unnecessary holding.',
                    'Rest in the feeling of the whole body being supported.',
                    'There is nothing you need to achieve in this moment.',
                    'When you finish, move gently as you return to alertness.',
                ],
            ],
            [
                'id' => 'stress-reset',
                'name' => 'Stress Reset',
                'description' => 'A practical pause when everyday pressure feels high.',
                'category' => 'stress',
                'icon' => 'shield',
                'durations' => [3, 5],
                'purpose' => 'Create breathing room under pressure',
                'legacy_state' => null,
                'legacy_practice' => 'Breathing',
                'is_new' => true,
                'steps' => [
                    'Acknowledge that this is a stressful moment without judging it.',
                    'Place both feet on the floor if you can.',
                    'Take one steady breath in.',
                    'Let a longer, gentle exhale follow.',
                    'Name one sensation in your body right now.',
                    'Name one thing within your control in the next ten minutes.',
                    'Return to that next step when you feel ready.',
                ],
            ],
            [
                'id' => 'grounding-five-senses',
                'name' => 'Grounding Practice',
                'description' => 'Use the senses to return to the present moment.',
                'category' => 'stress',
                'icon' => 'compass',
                'durations' => [3, 5],
                'purpose' => 'Come back to the present',
                'legacy_state' => 'restless',
                'legacy_practice' => 'Grounding',
                'is_new' => false,
                'steps' => [
                    'Look around and notice five things you can see.',
                    'Notice four things you can physically feel.',
                    'Notice three sounds near or far.',
                    'Notice two smells or subtle sensations.',
                    'Notice one thing you are grateful to have in this moment.',
                    'Finish with three slow, comfortable breaths.',
                ],
            ],
            [
                'id' => 'mindful-pause',
                'name' => 'Mindful Pause',
                'description' => 'Stop, notice and choose a kinder next response.',
                'category' => 'emotional',
                'icon' => 'pause',
                'durations' => [1, 3],
                'purpose' => 'Create a pause before reacting',
                'legacy_state' => 'angry',
                'legacy_practice' => 'Breathing',
                'is_new' => false,
                'steps' => [
                    'You do not need to force strong feelings away.',
                    'Notice where the feeling is strongest in the body.',
                    'Breathe in gently.',
                    'Make the exhale a little longer if that feels okay.',
                    'Repeat for a few breaths at your own pace.',
                    'At the end, name one thing you can control in the next ten minutes.',
                ],
            ],
            [
                'id' => 'emotional-awareness',
                'name' => 'Emotional Awareness',
                'description' => 'Notice feelings with curiosity and a little more kindness.',
                'category' => 'emotional',
                'icon' => 'heart-pulse',
                'durations' => [3, 5, 10],
                'purpose' => 'Meet emotions without overwhelm',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Sit comfortably and take one settling breath.',
                    'Ask yourself quietly: what am I feeling right now?',
                    'Name the feeling with a simple word, such as tired, tense or hopeful.',
                    'Notice where that feeling appears in the body.',
                    'Allow the feeling to be present without needing to solve it yet.',
                    'Offer yourself a kind phrase, such as “this is hard, and I can take one step”.',
                    'Return to your breath for two more cycles.',
                    'When ready, continue with one gentle next action.',
                ],
            ],
            [
                'id' => 'morning-mindfulness',
                'name' => 'Morning Mindfulness',
                'description' => 'Begin the day with clarity and a manageable intention.',
                'category' => 'focus',
                'icon' => 'sparkle',
                'durations' => [3, 5],
                'purpose' => 'Start the day with steady attention',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Sit upright and notice that a new day has begun.',
                    'Feel the contact of your body with the chair or floor.',
                    'Take five natural breaths.',
                    'Notice one sound in your environment.',
                    'Ask what would make today feel a little more workable.',
                    'Choose one small intention for the morning.',
                    'Carry that intention with you as you begin.',
                ],
            ],
            [
                'id' => 'focus-reset',
                'name' => 'Focus Reset',
                'description' => 'Return attention to one simple anchor when distracted.',
                'category' => 'focus',
                'icon' => 'bulb',
                'durations' => [1, 3, 5],
                'purpose' => 'Return attention to one anchor',
                'legacy_state' => 'distracted',
                'legacy_practice' => 'Quiet focus',
                'is_new' => false,
                'steps' => [
                    'Choose one anchor: a sound, or the feeling of your feet on the floor.',
                    'Stay with that anchor for one breath at a time.',
                    'When thoughts pull you away, notice that kindly.',
                    'Return to the anchor without judging yourself.',
                    'Continue for a few more breaths.',
                    'When finished, bring your attention back to your next task.',
                ],
            ],
            [
                'id' => 'mindful-work-break',
                'name' => 'Mindful Work Break',
                'description' => 'A short break to reset posture, eyes and attention.',
                'category' => 'focus',
                'icon' => 'clock',
                'durations' => [1, 3],
                'purpose' => 'Recover focus during work',
                'legacy_state' => null,
                'legacy_practice' => 'Grounding',
                'is_new' => true,
                'steps' => [
                    'Look away from the screen if you have been using one.',
                    'Roll your shoulders slowly once or twice.',
                    'Unclench your hands and rest them open.',
                    'Take three comfortable breaths.',
                    'Notice one object nearby with fresh attention.',
                    'Decide whether to continue, pause longer, or switch tasks.',
                ],
            ],
            [
                'id' => 'evening-reflection',
                'name' => 'Evening Reflection',
                'description' => 'Close the day with a calm review and soft release.',
                'category' => 'reflection',
                'icon' => 'book',
                'durations' => [5, 10],
                'purpose' => 'Reflect without rumination',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Sit quietly and let the day settle for a moment.',
                    'Recall one thing that went reasonably well today.',
                    'Recall one moment that felt difficult, without replaying every detail.',
                    'Offer yourself appreciation for getting through the day.',
                    'Choose one thing you can leave unfinished until tomorrow.',
                    'Take three slow breaths.',
                    'When ready, transition gently into the rest of your evening.',
                ],
            ],
            [
                'id' => 'bedtime-wind-down',
                'name' => 'Bedtime Wind-Down',
                'description' => 'A restful practice to help the body prepare for sleep.',
                'category' => 'rest',
                'icon' => 'moon',
                'durations' => [5, 10, 15],
                'purpose' => 'Prepare for rest',
                'legacy_state' => null,
                'legacy_practice' => 'Body scan',
                'is_new' => true,
                'steps' => [
                    'Dim bright lights if you can, and settle into bed or a restful seat.',
                    'Let your breathing become slow and natural.',
                    'Release the day from your shoulders and hands.',
                    'If thoughts appear, imagine setting them aside until morning.',
                    'Feel the support of the surface beneath you.',
                    'There is nothing you need to solve right now.',
                    'Rest with the next few breaths.',
                    'Allow sleepiness to come in its own time.',
                ],
            ],
            [
                'id' => 'letting-go-of-the-day',
                'name' => 'Letting Go of the Day',
                'description' => 'Release unfinished loops with kindness before rest.',
                'category' => 'rest',
                'icon' => 'leaf',
                'durations' => [3, 5],
                'purpose' => 'Put the day down gently',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Bring to mind one unfinished thought from today.',
                    'Acknowledge it without trying to solve it now.',
                    'Silently say: “I can return to this tomorrow.”',
                    'Take a slow breath out as if placing that thought down.',
                    'Do the same with one more thought if needed.',
                    'Return to the feeling of your body resting.',
                ],
            ],
            [
                'id' => 'self-compassion-practice',
                'name' => 'Self-Compassion Practice',
                'description' => 'Meet yourself with the same kindness you would offer a friend.',
                'category' => 'emotional',
                'icon' => 'heart-pulse',
                'durations' => [3, 5, 10],
                'purpose' => 'Respond to difficulty with care',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Place a hand on your chest or abdomen if that feels comforting.',
                    'Notice that difficulty is part of being human.',
                    'Silently offer: “May I be kind to myself in this moment.”',
                    'Breathe gently while staying with that intention.',
                    'If self-criticism appears, notice it and return to kindness.',
                    'Finish by thanking yourself for taking this pause.',
                ],
            ],
            [
                'id' => 'gratitude-reflection',
                'name' => 'Gratitude Reflection',
                'description' => 'Notice simple appreciations without forcing positivity.',
                'category' => 'reflection',
                'icon' => 'sparkle',
                'durations' => [3, 5],
                'purpose' => 'Notice what supports you',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Take one settling breath.',
                    'Bring to mind one small thing that supported you today.',
                    'It can be ordinary: clean water, a message, a quiet moment.',
                    'Notice how appreciation feels in the body, even briefly.',
                    'Add a second appreciation if one comes easily.',
                    'There is no need to invent gratitude if it does not appear.',
                    'Close with one breath and a soft return to the room.',
                ],
            ],
            [
                'id' => 'kindness-meditation',
                'name' => 'Kindness Meditation',
                'description' => 'Offer simple well-wishes to yourself and others.',
                'category' => 'emotional',
                'icon' => 'heart-pulse',
                'durations' => [5, 10],
                'purpose' => 'Cultivate warmth without pressure',
                'legacy_state' => null,
                'legacy_practice' => 'Quiet focus',
                'is_new' => true,
                'steps' => [
                    'Sit comfortably and soften your gaze.',
                    'Silently wish for yourself: “May I be safe. May I be at ease.”',
                    'If that feels difficult, keep the wish gentle and brief.',
                    'Bring to mind someone you care about.',
                    'Offer the same simple wishes to them.',
                    'Widen the wish to people nearby in your life.',
                    'Return to your own breath and rest for a moment.',
                ],
            ],
            [
                'id' => 'calm-reset',
                'name' => 'Calm Reset',
                'description' => 'A balanced practice for a general calm reset anytime.',
                'category' => 'relax',
                'icon' => 'leaf',
                'durations' => [3, 5, 10],
                'purpose' => 'Create a calm reset',
                'legacy_state' => 'general_calm',
                'legacy_practice' => 'Quiet focus',
                'is_new' => false,
                'steps' => [
                    'Sit or lie comfortably.',
                    'Notice the contact between your body and the surface supporting you.',
                    'Follow five natural breaths.',
                    'Notice sounds around you without needing to label them.',
                    'Return your attention to your breath.',
                    'Finish by choosing one small, manageable next step.',
                ],
            ],
        ];

        foreach ($rows as &$row) {
            $row['category_label'] = $categories[$row['category']] ?? $row['category'];
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function mindfulnessPracticeById(string $id): ?array
    {
        foreach (self::mindfulnessCatalogue() as $practice) {
            if ($practice['id'] === $id) {
                return $practice;
            }
        }

        return null;
    }

    /**
     * Optional guided media for a practice. Files live under public/; missing files return null
     * so the text/voiceover player still works without broken URLs.
     *
     * Catalogue shape: 'media' => ['type' => 'video'|'audio', 'path' => 'frontend/assets/mindfulness/foo.mp4']
     *
     * @param  array<string, mixed>|null  $practice
     * @return array{type:string,path:string,url:string}|null
     */
    public static function resolveMindfulnessMedia(?array $practice): ?array
    {
        if ($practice === null) {
            return null;
        }

        $media = $practice['media'] ?? null;
        if (! is_array($media)) {
            return null;
        }

        $type = strtolower(trim((string) ($media['type'] ?? '')));
        $path = ltrim(str_replace('\\', '/', trim((string) ($media['path'] ?? ''))), '/');
        if (! in_array($type, ['video', 'audio'], true) || $path === '' || str_contains($path, '..')) {
            return null;
        }

        $absolute = public_path($path);
        if (! is_file($absolute)) {
            return null;
        }

        return [
            'type' => $type,
            'path' => $path,
            'url' => asset($path),
        ];
    }

    /**
     * Catalogue rows with resolved media URLs for API / mobile clients.
     *
     * @return list<array<string, mixed>>
     */
    public static function mindfulnessCatalogueForApi(): array
    {
        $rows = [];
        foreach (self::mindfulnessCatalogue() as $practice) {
            $resolved = self::resolveMindfulnessMedia($practice);
            unset($practice['media']);
            $practice['media'] = $resolved;
            $rows[] = $practice;
        }

        return $rows;
    }

    /**
     * Legacy state-shaped rows for backward-compatible calculator paths and older tests.
     *
     * @return list<array{state:string,duration:int,practice:string,purpose:string,script:string,practice_id:string,steps:list<string>}>
     */
    public static function mindfulnessPractices(): array
    {
        $legacy = [];
        foreach (self::mindfulnessCatalogue() as $practice) {
            if (empty($practice['legacy_state'])) {
                continue;
            }
            $legacy[] = [
                'state' => $practice['legacy_state'],
                'duration' => (int) ($practice['durations'][0] ?? 5),
                'practice' => $practice['legacy_practice'],
                'purpose' => $practice['purpose'],
                'script' => implode(' ', $practice['steps']),
                'practice_id' => $practice['id'],
                'steps' => $practice['steps'],
            ];
        }

        return $legacy;
    }

    /**
     * Split a legacy paragraph script into sentence steps for historical sessions.
     *
     * @return list<string>
     */
    public static function mindfulnessStepsFromScript(string $script): array
    {
        $script = trim(preg_replace('/\s+/', ' ', $script) ?? '');
        if ($script === '') {
            return [];
        }

        $parts = preg_split('/(?<=[.!?])\s+/', $script) ?: [];
        $steps = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $steps[] = $part;
            }
        }

        return $steps !== [] ? $steps : [$script];
    }
}
