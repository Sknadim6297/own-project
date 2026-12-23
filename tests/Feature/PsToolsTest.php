<?php

namespace Tests\Feature;

use App\Models\PsToolResult;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Models\User;
use App\Support\ParentingSpirituality\PsCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PsToolsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
            \App\Http\Middleware\EnsureCustomerTermsAccepted::class,
        ]);
    }

    public function test_ps_hub_redirects_to_tools_index(): void
    {
        $this->storage();

        $this->get(route('tools.ps'))
            ->assertRedirect(route('tools.index'));
    }

    public function test_conversation_guide_hides_breadcrumb_labels(): void
    {
        $this->storage();

        $html = $this->get(route('tools.ps.conversation-guide'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('yk-ps__crumb', $html);
    }

    public function test_parenting_tool_urls_drop_ps_segment(): void
    {
        $this->storage();

        foreach ([
            'stress-check',
            'routine-planner',
            'conversation-guide',
            'mindfulness',
            'values-finder',
        ] as $routeKey) {
            $this->assertSame(
                url('/tools/'.$routeKey),
                route('tools.ps.'.$routeKey)
            );

            $this->get('/tools/ps/'.$routeKey)
                ->assertRedirect('/tools/'.$routeKey);

            $this->get('/tools/ps/'.$routeKey.'/history/26')
                ->assertRedirect('/tools/'.$routeKey.'/history/26');
        }
    }

    public function test_guest_can_complete_stress_check(): void
    {
        $this->storage();

        $this->get(route('tools.ps.stress-check'))
            ->assertOk()
            ->assertSee('Parenting Stress Check')
            ->assertSee('not a medical or psychological diagnosis')
            ->assertSee('Never')
            ->assertSee('Almost always')
            ->assertSee('pressure areas', false)
            ->assertSeeText('Overload');

        $this->post(route('tools.ps.stress-check.calculate'), [
            'q1' => 4, 'q2' => 4, 'q3' => 3, 'q4' => 3,
            'q5' => 2, 'q6' => 2, 'q7' => 4, 'q8' => 4,
        ])->assertRedirect(route('tools.ps.stress-check.results'));

        $this->get(route('tools.ps.stress-check.results'))
            ->assertOk()
            ->assertSee('Overall reflection')
            ->assertSee('pressure areas', false)
            ->assertSeeText('Overload')
            ->assertSee('Area-by-area snapshot');
    }

    public function test_stress_check_uses_light_reference_design_and_keeps_actions_in_card(): void
    {
        $this->storage();

        $content = $this->get(route('tools.ps.stress-check'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('color-scheme:light;', $content);
        $this->assertStringNotContainsString('light-dark(', $content);
        $this->assertStringContainsString('.yk-psc .start h2{font-size:24px;color:#fff}', $content);
        $this->assertStringContainsString('.yk-psc .brand h1{font-size:20px;color:var(--ink)}', $content);
        $this->assertStringContainsString('.yk-psc .cta{position:static;', $content);
        $this->assertStringNotContainsString('position:fixed;left:0;right:0;bottom:0', $content);

        $dom = new \DOMDocument();
        $previousLibxmlErrorState = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML($content);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrorState);
        }
        $xpath = new \DOMXPath($dom);
        $cta = $xpath->query('//*[@id="cta"]')->item(0);

        $this->assertGreaterThan(0, $xpath->query('//header')->length);
        $this->assertGreaterThan(0, $xpath->query('//footer')->length);
        $this->assertNotNull($cta);
        $cardAncestors = $xpath->query('ancestor::*[contains(concat(" ", normalize-space(@class), " "), " card ")]', $cta);
        $this->assertSame(1, $cardAncestors->length);
    }

    public function test_guest_save_requires_login(): void
    {
        $this->storage();

        $this->post(route('tools.ps.mindfulness.calculate'), [
            'state' => 'stressed',
            'duration' => 3,
            'practice' => 'Breathing',
        ])->assertRedirect(route('tools.ps.mindfulness.results'));

        $this->post(route('tools.ps.mindfulness.save'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_save_parenting_check_in_directly(): void
    {
        $this->storage();

        $this->post(route('tools.ps.stress-check.save-result'), [
            'q1' => 4, 'q2' => 4, 'q3' => 3, 'q4' => 3,
            'q5' => 2, 'q6' => 2, 'q7' => 4, 'q8' => 4,
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('ps_tool_results', 0);
    }

    public function test_signed_in_parenting_check_saves_to_account_history(): void
    {
        $this->storage();
        $user = $this->member('ps-stress-sync@example.com');

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.stress-check.save-result'), [
                'q1' => 4, 'q2' => 4, 'q3' => 3, 'q4' => 3,
                'q5' => 2, 'q6' => 2, 'q7' => 4, 'q8' => 4,
            ])->assertRedirect();

        $record = PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', 'parenting-stress-check')
            ->first();

        $this->assertNotNull($record);
        $this->assertSame(4, $record->inputs['q1']);
        $this->assertDatabaseCount('ps_tool_results', 1);
    }

    public function test_authenticated_user_can_save_and_delete_private_history(): void
    {
        $this->storage();
        $user = $this->member('ps-user@example.com');

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.conversation-guide.calculate'), [
                'situation' => 'screen_time',
                'age_band' => '8-12',
                'goal' => 'boundary',
                'context' => 'Child wanted more game time after homework.',
            ])->assertRedirect(route('tools.ps.conversation-guide.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.conversation-guide.save'))
            ->assertRedirect();

        $record = PsToolResult::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($record);
        $this->assertSame('parent-child-conversation-guide', $record->tool_key);

        $other = $this->member('ps-other@example.com');
        $this->actingAs($other, 'user')
            ->get(route('tools.ps.conversation-guide.history.show', $record))
            ->assertForbidden();

        $this->actingAs($user, 'user')
            ->delete(route('tools.ps.conversation-guide.history.destroy', $record))
            ->assertRedirect(route('tools.ps.conversation-guide.history'));

        $this->assertDatabaseMissing('ps_tool_results', ['id' => $record->id]);
    }

    public function test_values_finder_guest_flow(): void
    {
        $this->storage();
        $input = [];
        foreach (\App\Support\ParentingSpirituality\PsContent::valuePairs() as $pair) {
            $input['q'.$pair['q']] = $pair['a'];
        }

        $this->post(route('tools.ps.values-finder.calculate'), $input)
            ->assertRedirect(route('tools.ps.values-finder.results'));

        $this->get(route('tools.ps.values-finder.results'))
            ->assertOk()
            ->assertSee('Top values')
            ->assertSee('Your action plans')
            ->assertDontSee('Rank 1');

        $this->post(route('tools.ps.values-finder.plans'), [
            'plan_action' => 'add',
            'plan_text' => 'Call one friend this week',
            'related_value' => 'Connection',
        ])->assertRedirect(route('tools.ps.values-finder.results'));

        $this->get(route('tools.ps.values-finder.results'))
            ->assertOk()
            ->assertSee('Call one friend this week')
            ->assertSee('1')
            ->assertSee('0%');
    }

    public function test_values_form_has_no_ranking_step(): void
    {
        $this->storage();

        $this->get(route('tools.ps.values-finder'))
            ->assertOk()
            ->assertDontSee('Break ties')
            ->assertDontSee('name="ranking[]"', false)
            ->assertSee('Which feels more important to you right now?');
    }

    public function test_routine_planner_guest_flow(): void
    {
        $this->storage();

        $this->post(route('tools.ps.routine-planner.calculate'), [
            'child_age' => 9,
            'wake_time' => '07:00',
            'bed_time' => '21:00',
            'school_start' => '08:30',
            'school_end' => '14:00',
            'study_minutes' => 40,
            'play_minutes' => 40,
            'screen_minutes' => 20,
            'family_minutes' => 20,
            'commute_minutes' => 15,
            'day_type' => 'school',
            'planner_mode' => 'auto',
        ])->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->get(route('tools.ps.routine-planner.results'))
            ->assertOk()
            ->assertSee('Edit daily schedule')
            ->assertSee('School Time')
            ->assertSee('Wake Up')
            ->assertSee('Quick-add activity');

        $this->post(route('tools.ps.routine-planner.update-schedule'), [
            'blocks_json' => json_encode([
                ['id' => '1', 'label' => 'Wake Up', 'type' => 'anchor', 'start' => '07:00', 'end' => '07:00'],
                ['id' => '2', 'label' => 'Reading Time', 'type' => 'flexible', 'start' => '16:00', 'end' => '16:30'],
                ['id' => '3', 'label' => 'Sleep', 'type' => 'anchor', 'start' => '21:00', 'end' => '21:00'],
            ]),
        ])->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->get(route('tools.ps.routine-planner.results'))
            ->assertOk()
            ->assertSee('Reading Time')
            ->assertSee('customized', false);
    }

    public function test_authenticated_user_can_save_customized_routine_and_reopen(): void
    {
        $this->storage();
        $user = $this->member('routine-user@example.com');

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.calculate'), [
                'child_age' => 8,
                'wake_time' => '07:00',
                'bed_time' => '20:30',
                'school_start' => '08:30',
                'school_end' => '14:00',
                'study_minutes' => 30,
                'play_minutes' => 40,
                'screen_minutes' => 20,
                'family_minutes' => 20,
                'day_type' => 'school',
                'planner_mode' => 'auto',
            ])->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.update-schedule'), [
                'blocks_json' => json_encode([
                    ['id' => '1', 'label' => 'Wake Up', 'type' => 'anchor', 'start' => '07:00', 'end' => '07:00'],
                    ['id' => '2', 'label' => 'Story Time', 'type' => 'flexible', 'start' => '18:00', 'end' => '18:30'],
                    ['id' => '3', 'label' => 'Sleep', 'type' => 'anchor', 'start' => '20:30', 'end' => '20:30'],
                ]),
            ])->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.save'))
            ->assertRedirect();

        $record = \App\Models\PsToolResult::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($record);
        $labels = array_column($record->outputs['blocks'] ?? [], 'label');
        $this->assertContains('Story Time', $labels);

        $this->actingAs($user, 'user')
            ->get(route('tools.ps.routine-planner.continue', $record))
            ->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->actingAs($user, 'user')
            ->get(route('tools.ps.routine-planner.results'))
            ->assertOk()
            ->assertSee('Story Time');

        // Continue keeps the original completion key; edit + save updates the same row.
        $this->actingAs($user, 'user')
            ->get(route('tools.ps.routine-planner.continue', $record))
            ->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.update-schedule'), [
                'blocks_json' => json_encode([
                    ['id' => '1', 'label' => 'Wake Up', 'type' => 'anchor', 'start' => '07:00', 'end' => '07:00'],
                    ['id' => '2', 'label' => 'Music Practice', 'type' => 'flexible', 'start' => '18:00', 'end' => '18:40'],
                    ['id' => '3', 'label' => 'Sleep', 'type' => 'anchor', 'start' => '20:30', 'end' => '20:30'],
                ]),
            ])->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.save'))
            ->assertRedirect();

        $this->assertSame(1, \App\Models\PsToolResult::query()->where('user_id', $user->id)->count());
        $record->refresh();
        $labels = array_column($record->outputs['blocks'] ?? [], 'label');
        $this->assertContains('Music Practice', $labels);
        $this->assertNotContains('Story Time', $labels);
    }

    public function test_ps_recorder_upsert_does_not_overwrite_other_tool_results(): void
    {
        $this->storage();
        $user = $this->member('ps-isolation@example.com');
        $other = $this->member('ps-other-owner@example.com');

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.stress-check.calculate'), [
                'q1' => 3, 'q2' => 3, 'q3' => 3, 'q4' => 3,
                'q5' => 3, 'q6' => 3, 'q7' => 3, 'q8' => 3,
            ])->assertRedirect(route('tools.ps.stress-check.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.stress-check.save'))
            ->assertRedirect();

        $stress = \App\Models\PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', 'parenting-stress-check')
            ->first();
        $this->assertNotNull($stress);
        $stressScore = $stress->outputs['score'] ?? null;

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.calculate'), [
                'child_age' => 9,
                'wake_time' => '07:00',
                'bed_time' => '21:00',
                'school_start' => '08:30',
                'school_end' => '14:00',
                'study_minutes' => 30,
                'play_minutes' => 30,
                'screen_minutes' => 20,
                'family_minutes' => 20,
                'day_type' => 'school',
                'planner_mode' => 'auto',
            ])->assertRedirect(route('tools.ps.routine-planner.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.save'))
            ->assertRedirect();

        $stress->refresh();
        $this->assertSame($stressScore, $stress->outputs['score'] ?? null);
        $this->assertSame('parenting-stress-check', $stress->tool_key);
        $this->assertSame(
            1,
            \App\Models\PsToolResult::query()->where('tool_key', 'parenting-stress-check')->where('user_id', $user->id)->count()
        );
        $this->assertSame(
            1,
            \App\Models\PsToolResult::query()->where('tool_key', 'child-routine-planner')->where('user_id', $user->id)->count()
        );

        $routine = \App\Models\PsToolResult::query()
            ->where('user_id', $user->id)
            ->where('tool_key', 'child-routine-planner')
            ->first();
        $this->assertNotNull($routine);

        $this->actingAs($other, 'user')
            ->get(route('tools.ps.routine-planner.history.show', $routine))
            ->assertForbidden();

        // After save the draft is cleared; another save without a draft does not invent a row.
        $this->actingAs($user, 'user')
            ->post(route('tools.ps.routine-planner.save'))
            ->assertRedirect(route('tools.ps.routine-planner'));

        $this->assertSame(
            1,
            \App\Models\PsToolResult::query()->where('tool_key', 'child-routine-planner')->where('user_id', $user->id)->count()
        );
    }

    public function test_mindfulness_form_lists_catalogue_and_guided_steps(): void
    {
        $this->storage();

        $this->get(route('tools.ps.mindfulness'))
            ->assertOk()
            ->assertSee('Gentle Breathing Awareness')
            ->assertSee('Grounding Practice')
            ->assertSee('Self-Compassion Practice')
            ->assertSee('Choose practice');

        $this->post(route('tools.ps.mindfulness.calculate'), [
            'practice_id' => 'gentle-breathing-awareness',
            'duration' => 3,
        ])->assertRedirect(route('tools.ps.mindfulness.results'));

        $this->get(route('tools.ps.mindfulness.results'))
            ->assertOk()
            ->assertSee('Step 1 of')
            ->assertSee('Find a comfortable sitting position')
            ->assertSee('Guided')
            ->assertSee('Read all')
            ->assertDontSee('Sit comfortably. Let your shoulders drop. Notice your breathing without changing it.', false);
    }

    public function test_mindfulness_session_progress_and_history_isolation(): void
    {
        $this->storage();
        $user = $this->member('ps-mindfulness@example.com');
        $other = $this->member('ps-mindfulness-other@example.com');

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.mindfulness.calculate'), [
                'practice_id' => 'focus-reset',
                'duration' => 3,
            ])->assertRedirect(route('tools.ps.mindfulness.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.mindfulness.session-progress'), [
                'completed_seconds' => 120,
                'completion_status' => 'ended_early',
                'reflection' => 'Useful pause.',
            ])->assertRedirect(route('tools.ps.mindfulness.results'));

        $this->actingAs($user, 'user')
            ->get(route('tools.ps.mindfulness.results'))
            ->assertOk()
            ->assertSee('Session ended early')
            ->assertSee('Useful pause.');

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.mindfulness.save'))
            ->assertRedirect();

        $first = PsToolResult::query()->where('user_id', $user->id)->where('tool_key', 'daily-mindfulness-calm')->first();
        $this->assertNotNull($first);
        $this->assertSame('focus-reset', $first->outputs['practice_id'] ?? null);
        $this->assertSame('ended_early', $first->outputs['completion_status'] ?? null);
        $this->assertSame(120, $first->outputs['completed_seconds'] ?? null);

        $this->actingAs($other, 'user')
            ->get(route('tools.ps.mindfulness.history.show', $first))
            ->assertForbidden();

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.mindfulness.calculate'), [
                'practice_id' => 'gratitude-reflection',
                'duration' => 5,
            ])->assertRedirect(route('tools.ps.mindfulness.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.mindfulness.session-progress'), [
                'completed_seconds' => 300,
                'completion_status' => 'completed',
            ])->assertRedirect(route('tools.ps.mindfulness.results'));

        $this->actingAs($user, 'user')
            ->post(route('tools.ps.mindfulness.save'))
            ->assertRedirect();

        $this->assertSame(
            2,
            PsToolResult::query()->where('user_id', $user->id)->where('tool_key', 'daily-mindfulness-calm')->count()
        );

        $first->refresh();
        $this->assertSame('focus-reset', $first->outputs['practice_id'] ?? null);
        $this->assertSame('Useful pause.', $first->outputs['reflection'] ?? null);
    }

    private function storage(): void
    {
        foreach (['ps_tool_results', 'tools', 'tool_categories', 'customer_profiles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('profile_image')->nullable();
        });

        Schema::create('tool_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_category_id')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('module_key');
            $table->text('description')->nullable();
            $table->string('status');
            $table->string('route_name')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_implemented')->default(false);
            $table->timestamps();
        });

        Schema::create('ps_tool_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('tool_key', 64)->index();
            $table->string('title', 160);
            $table->json('inputs');
            $table->json('outputs');
            $table->string('summary', 255)->nullable();
            $table->string('content_version', 64)->nullable();
            $table->uuid('completion_key')->unique();
            $table->boolean('is_draft')->default(false)->index();
            $table->timestamps();
        });

        $parenting = ToolCategory::query()->create([
            'name' => 'Parenting',
            'slug' => 'parenting',
            'is_active' => true,
            'display_order' => 6,
        ]);
        $spirituality = ToolCategory::query()->create([
            'name' => 'Spirituality',
            'slug' => 'spirituality',
            'is_active' => true,
            'display_order' => 7,
        ]);

        foreach (PsCatalog::TOOLS as $tool) {
            $categoryId = $tool['category'] === 'spirituality' ? $spirituality->id : $parenting->id;
            Tool::query()->create([
                'tool_category_id' => $categoryId,
                'name' => $tool['name'],
                'slug' => $tool['slug'],
                'module_key' => $tool['module_key'],
                'description' => $tool['description'],
                'status' => 'active',
                'route_name' => $tool['route'],
                'is_implemented' => true,
                'display_order' => $tool['display_order'],
            ]);
        }
    }

    private function member(string $email): User
    {
        return User::query()->create([
            'name' => 'PS Member',
            'email' => $email,
            'password' => 'password-123',
        ]);
    }
}
