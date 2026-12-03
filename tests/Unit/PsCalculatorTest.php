<?php

namespace Tests\Unit;

use App\Services\Ps\PsCalculator;
use Tests\TestCase;

class PsCalculatorTest extends TestCase
{
    public function test_stress_check_scoring_and_levels(): void
    {
        $calculator = new PsCalculator();

        // All 1s: reverse Q5/Q6 become 5 → total = 6*1 + 2*5 = 16 → ((16-8)/(40-8))*100 = 25 → Low
        $low = $calculator->calculate('parenting-stress-check', [
            'q1' => 1, 'q2' => 1, 'q3' => 1, 'q4' => 1,
            'q5' => 1, 'q6' => 1, 'q7' => 1, 'q8' => 1,
        ]);
        $this->assertSame(25, $low['result']['score']);
        $this->assertSame('Low', $low['result']['level']);

        // All 5s: reverse Q5/Q6 become 1 → total = 6*5 + 2*1 = 32 → ((32-8)/32)*100 = 75 → High
        $high = $calculator->calculate('parenting-stress-check', [
            'q1' => 5, 'q2' => 5, 'q3' => 5, 'q4' => 5,
            'q5' => 5, 'q6' => 5, 'q7' => 5, 'q8' => 5,
        ]);
        $this->assertSame(75, $high['result']['score']);
        $this->assertSame('High', $high['result']['level']);
        $this->assertNotEmpty($high['result']['pressure_areas']);
        $this->assertSame(8, $high['result']['pressure_area_count']);
        $this->assertCount(8, $high['result']['all_pressure_areas']);
        $this->assertCount(8, $high['result']['area_scores']);
        $this->assertArrayHasKey('q1', $high['result']['answer_details']);
        $this->assertSame('Almost always', $high['result']['answer_details']['q1']['label']);
        $this->assertStringContainsString('not a diagnosis', strtolower($high['result']['disclaimer']));

        // All 3s → total 24 → score 50 → Moderate (approved ≤33 Low / ≤66 Moderate / else High)
        $moderate = $calculator->calculate('parenting-stress-check', [
            'q1' => 3, 'q2' => 3, 'q3' => 3, 'q4' => 3,
            'q5' => 3, 'q6' => 3, 'q7' => 3, 'q8' => 3,
        ]);
        $this->assertSame(50, $moderate['result']['score']);
        $this->assertSame('Moderate', $moderate['result']['level']);
    }

    public function test_stress_check_preserves_reverse_scoring_with_labels(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('parenting-stress-check', [
            'q1' => 1, 'q2' => 1, 'q3' => 1, 'q4' => 1,
            'q5' => 5, 'q6' => 5, 'q7' => 1, 'q8' => 1,
        ]);

        // Q5/Q6 raw 5 reverse to 1 — low pressure on support/recovery when help & rest are plentiful.
        $this->assertSame(1, $payload['result']['answer_details']['q5']['adjusted']);
        $this->assertSame('Almost always', $payload['result']['answer_details']['q5']['label']);
        $this->assertContains('Support', array_column($payload['result']['lower_pressure_areas'], 'area'));
    }

    public function test_stress_scale_labels_are_descriptive(): void
    {
        $labels = \App\Support\ParentingSpirituality\PsContent::stressScaleLabels()['frequency'];
        $this->assertSame(['Never', 'Rarely', 'Sometimes', 'Often', 'Almost always'], array_values($labels));
        $this->assertSame(8, count(\App\Support\ParentingSpirituality\PsContent::stressPressureAreas()));
    }

    public function test_conversation_guide_screen_time_content(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('parent-child-conversation-guide', [
            'situation' => 'screen_time',
            'age_band' => '8-12',
            'goal' => 'boundary',
            'context' => 'Child refused to stop playing a game after dinner.',
        ]);

        $this->assertSame('Screen time', $payload['result']['situation_label']);
        $this->assertStringContainsString('device', $payload['result']['opening']);
        $this->assertStringContainsString("You're addicted", $payload['result']['avoid']);
    }

    public function test_conversation_guide_flags_urgent_support(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('parent-child-conversation-guide', [
            'situation' => 'anger',
            'age_band' => '8-12',
            'goal' => 'boundary',
            'context' => 'I am worried about self-harm language after the argument.',
        ]);

        $this->assertTrue($payload['result']['urgent_support']);
    }

    public function test_values_finder_top_values_and_tie_break(): void
    {
        $calculator = new PsCalculator();
        $input = [];
        // Pick option A for every pair.
        foreach (range(1, 16) as $q) {
            $pairs = \App\Support\ParentingSpirituality\PsContent::valuePairs();
            $pair = $pairs[$q - 1];
            $input['q'.$q] = $pair['a'];
        }
        $input['ranking'] = ['Peace', 'Freedom'];

        $payload = $calculator->calculate('purpose-values-finder', $input);
        $this->assertCount(5, $payload['result']['top_values']);
        $this->assertContains('Freedom', $payload['result']['top_values']);
        $this->assertNotEmpty($payload['result']['themes']);
        $this->assertNotEmpty($payload['result']['actions']);
    }

    public function test_routine_planner_places_school_and_detects_conflict(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('child-routine-planner', [
            'child_age' => 10,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:30',
            'study_minutes' => 240,
            'play_minutes' => 180,
            'screen_minutes' => 120,
            'family_minutes' => 90,
            'commute_minutes' => 20,
            'day_type' => 'school',
            'planner_mode' => 'manual',
        ]);

        $this->assertTrue($payload['result']['conflict']);
        $labels = array_column($payload['result']['blocks'], 'label');
        $this->assertContains('School Time', $labels);
        $this->assertContains('Wake Up', $labels);
    }

    public function test_routine_planner_auto_mode_uses_age_preset_and_holiday(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('child-routine-planner', [
            'child_age' => 8,
            'age_group' => '6-9',
            'planner_mode' => 'auto',
            'day_type' => 'holiday',
            'wake_time' => '07:30',
            'bed_time' => '20:30',
        ]);

        $this->assertSame('holiday', $payload['result']['day_type']);
        $this->assertSame('auto', $payload['result']['planner_mode']);
        $labels = array_column($payload['result']['blocks'], 'label');
        $this->assertNotContains('School Time', $labels);
        $this->assertContains('Outdoor Play', $labels);
        $this->assertFalse($payload['result']['conflict']);
        $this->assertGreaterThan(0, $payload['normalized']['study_minutes']);
    }

    public function test_routine_lunch_during_school_is_not_a_separate_overlapping_block(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('child-routine-planner', [
            'child_age' => 9,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:30',
            'lunch_time' => '13:00',
            'study_minutes' => 40,
            'play_minutes' => 40,
            'screen_minutes' => 20,
            'family_minutes' => 20,
            'day_type' => 'school',
            'planner_mode' => 'manual',
        ]);

        $labels = array_column($payload['result']['blocks'], 'label');
        $this->assertNotContains('Lunch', $labels);
        $school = collect($payload['result']['blocks'])->first(
            fn ($b) => str_starts_with($b['label'], 'School Time')
        );
        $this->assertNotNull($school);
        $this->assertStringContainsString('includes lunch', $school['label']);
    }

    public function test_routine_extra_activities_become_real_blocks(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('child-routine-planner', [
            'child_age' => 10,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:00',
            'study_minutes' => 30,
            'play_minutes' => 30,
            'screen_minutes' => 15,
            'family_minutes' => 20,
            'day_type' => 'school',
            'planner_mode' => 'auto',
            'extra_activities' => [
                ['label' => 'Piano Practice', 'duration' => 25],
            ],
        ]);

        $labels = array_column($payload['result']['blocks'], 'label');
        $this->assertContains('Piano Practice', $labels);
    }

    public function test_routine_edited_blocks_persist_and_reject_overlaps(): void
    {
        $calculator = new PsCalculator();
        $ok = $calculator->calculate('child-routine-planner', [
            'child_age' => 10,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:00',
            'day_type' => 'school',
            'planner_mode' => 'manual',
            'blocks' => [
                ['id' => '1', 'label' => 'Wake Up', 'type' => 'anchor', 'start' => '07:00', 'end' => '07:00'],
                ['id' => '2', 'label' => 'Homework', 'type' => 'flexible', 'start' => '15:00', 'end' => '15:40'],
                ['id' => '3', 'label' => 'Outdoor Play', 'type' => 'flexible', 'start' => '16:00', 'end' => '16:45'],
                ['id' => '4', 'label' => 'Sleep', 'type' => 'anchor', 'start' => '21:00', 'end' => '21:00'],
            ],
        ]);
        $this->assertTrue($ok['result']['schedule_customized']);
        $this->assertCount(4, $ok['result']['blocks']);
        $this->assertSame('Homework', $ok['result']['blocks'][1]['label']);

        $this->expectException(\InvalidArgumentException::class);
        $calculator->calculate('child-routine-planner', [
            'child_age' => 10,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:00',
            'day_type' => 'school',
            'blocks' => [
                ['label' => 'Homework', 'type' => 'flexible', 'start' => '15:00', 'end' => '16:00'],
                ['label' => 'Outdoor Play', 'type' => 'flexible', 'start' => '15:30', 'end' => '16:30'],
            ],
        ]);
    }

    public function test_routine_rejects_activity_overlapping_school_hours(): void
    {
        $calculator = new PsCalculator();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('school hours');
        $calculator->calculate('child-routine-planner', [
            'child_age' => 10,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:00',
            'day_type' => 'school',
            'blocks' => [
                ['label' => 'Lunch', 'type' => 'meal', 'start' => '13:00', 'end' => '13:30'],
            ],
        ]);
    }

    public function test_mindfulness_maps_stressed_practice(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('daily-mindfulness-calm', [
            'state' => 'stressed',
            'duration' => 3,
            'practice' => 'Breathing',
        ]);

        $this->assertStringContainsString('Breathing', $payload['result']['practice']);
        $this->assertStringContainsString('shoulders drop', strtolower($payload['result']['script']));
        $this->assertSame(180, $payload['result']['target_seconds']);
        $this->assertNotEmpty($payload['result']['steps']);
        $this->assertGreaterThan(1, count($payload['result']['steps']));
        $this->assertSame('not_started', $payload['result']['completion_status']);
        $this->assertSame(0, $payload['result']['completed_seconds']);
    }

    public function test_mindfulness_catalogue_practice_has_structured_steps(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('daily-mindfulness-calm', [
            'practice_id' => 'grounding-five-senses',
            'duration' => 5,
        ]);

        $this->assertSame('grounding-five-senses', $payload['result']['practice_id']);
        $this->assertSame('Grounding Practice', $payload['result']['practice_name']);
        $this->assertSame(300, $payload['result']['target_seconds']);
        $this->assertCount(6, $payload['result']['steps']);
        $this->assertSame($payload['result']['steps'][0], 'Look around and notice five things you can see.');
        $this->assertStringNotContainsString('  ', implode('', $payload['result']['steps']));
    }

    public function test_mindfulness_rejects_invalid_practice_and_duration(): void
    {
        $calculator = new PsCalculator();

        $this->expectException(\InvalidArgumentException::class);
        $calculator->calculate('daily-mindfulness-calm', [
            'practice_id' => 'does-not-exist',
            'duration' => 5,
        ]);
    }

    public function test_mindfulness_rejects_unsupported_duration_for_practice(): void
    {
        $calculator = new PsCalculator();

        try {
            $calculator->calculate('daily-mindfulness-calm', [
                'practice_id' => 'mindful-breathing-break',
                'duration' => 15,
            ]);
            $this->fail('Expected invalid duration to be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('duration', strtolower($exception->getMessage()));
        }
    }

    public function test_mindfulness_completion_status_and_reflection(): void
    {
        $calculator = new PsCalculator();
        $payload = $calculator->calculate('daily-mindfulness-calm', [
            'practice_id' => 'focus-reset',
            'duration' => 3,
            'completed_seconds' => 180,
            'completion_status' => 'completed',
            'reflection' => 'Felt steadier afterward.',
        ]);

        $this->assertTrue($payload['result']['completed']);
        $this->assertSame('completed', $payload['result']['completion_status']);
        $this->assertSame(180, $payload['result']['completed_seconds']);
        $this->assertSame('Felt steadier afterward.', $payload['result']['reflection']);
    }

    public function test_mindfulness_catalogue_unique_ids_and_valid_scripts(): void
    {
        $rows = \App\Support\ParentingSpirituality\PsContent::mindfulnessCatalogue();
        $ids = array_column($rows, 'id');
        $this->assertSame($ids, array_values(array_unique($ids)));
        $this->assertGreaterThanOrEqual(12, count($rows));

        foreach ($rows as $row) {
            $this->assertNotEmpty($row['steps']);
            $this->assertNotEmpty($row['durations']);
            foreach ($row['durations'] as $minutes) {
                $this->assertContains($minutes, [1, 3, 5, 10, 15]);
            }
            foreach ($row['steps'] as $step) {
                $this->assertIsString($step);
                $this->assertNotSame('', trim($step));
                $this->assertLessThanOrEqual(220, mb_strlen($step));
            }
        }
    }
}
