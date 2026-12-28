<?php

namespace Tests\Feature;

use App\Models\PsychologyGratitudeEntry;
use App\Models\User;
use App\Services\GratitudeJournal;
use App\Support\Psychology\PsychologyCatalog;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class GratitudeJournalManageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);
    }

    public function test_g3_history_shows_stats_calendar_and_recent_entries(): void
    {
        $this->storage();
        $member = $this->member('g3-history@example.com');
        $other = $this->member('g3-history-other@example.com');

        $this->entry($member, 'Tea', null, 'Rest', '2026-11-05 09:00:00');
        $this->entry($member, 'Walk', 'Neighbour', null, '2026-11-05 18:00:00');
        $this->entry($member, 'October calm', null, null, '2026-10-12 10:00:00');
        $this->entry($other, 'Hidden', null, null, '2026-11-05 12:00:00');

        $this->get(route('tools.psychology.gratitude.history'))
            ->assertRedirect(route('login'));

        $response = $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history', ['month' => '2026-11']));

        $response->assertOk()
            ->assertSee('My gratitude history')
            ->assertSee('Your little moments of gratitude')
            ->assertSee('Day streak')
            ->assertSee('Days written')
            ->assertSee('Notes in your jar')
            ->assertSee('data-gratitude-history-actions', false)
            ->assertSee('Download')
            ->assertSee('Write today')
            ->assertSee('My milestones')
            ->assertSee('November 2026')
            ->assertSee('Recent entries')
            ->assertSee('Thu, 5 Nov')
            ->assertDontSee('Mon, 12 Oct')
            ->assertSee('Walk')
            ->assertSee('View all')
            ->assertSee(route('tools.psychology.gratitude.history.all'), false)
            ->assertSee('Delete')
            ->assertSee('data-delete-action=', false)
            ->assertSee('data-gratitude-delete-dialog', false)
            ->assertDontSee('Open entry')
            ->assertSee('yk-gratitude-entry__card', false)
            ->assertDontSee('Gratitude history pages')
            ->assertSee('is-marked', false)
            ->assertDontSee('Hidden')
            ->assertSee(route('tools.psychology.gratitude.history', ['month' => '2026-10']), false)
            ->assertSee(route('tools.psychology.gratitude.history', ['month' => '2026-12']), false);

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history.all'))
            ->assertOk()
            ->assertSee('data-gratitude-history-all-actions', false)
            ->assertSee('yk-gratitude-history-all__topbar', false)
            ->assertSee('All gratitude entries')
            ->assertSee('Tea')
            ->assertSee('Walk')
            ->assertSee('October calm')
            ->assertDontSee('Open entry');

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history', ['month' => '2026-10', 'page' => 3]))
            ->assertOk()
            ->assertSee('October 2026')
            ->assertSee('Mon, 12 Oct');
    }

    public function test_g3_history_empty_state_and_pagination(): void
    {
        $this->storage();
        $member = $this->member('g3-empty@example.com');

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history'))
            ->assertOk()
            ->assertSee('Your jar is empty')
            ->assertSee('Write your first note')
            ->assertSee('data-gratitude-history-actions', false)
            ->assertDontSee('View all')
            ->assertDontSee('View Older Entries');

        $oldestEntry = null;
        foreach (range(1, 9) as $day) {
            $entry = $this->entry(
                $member,
                'Moment '.$day,
                null,
                null,
                sprintf('2026-11-%02d 12:00:00', $day)
            );
            if ($day === 1) {
                $oldestEntry = $entry;
            }
        }

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history', ['month' => '2026-11']))
            ->assertOk()
            ->assertSee('Mon, 9 Nov')
            ->assertDontSee('Sun, 8 Nov')
            ->assertSee('View all')
            ->assertDontSee('Gratitude history pages');

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history.all'))
            ->assertOk()
            ->assertSee('Showing 1–5 of 9')
            ->assertSee('Mon, 9 Nov')
            ->assertSee('Thu, 5 Nov')
            ->assertDontSee('Wed, 4 Nov')
            ->assertSee('aria-label="Page 2"', false)
            ->assertSee('aria-label="Next page"', false);

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history.all', ['page' => 2]))
            ->assertOk()
            ->assertSee('Wed, 4 Nov')
            ->assertSee('Tue, 3 Nov')
            ->assertSee('Sun, 1 Nov')
            ->assertSee('aria-current="page" aria-label="Page 2"', false)
            ->assertSee('aria-label="Previous page"', false);

        $this->assertNotNull($oldestEntry);
        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history', ['month' => '2026-11', 'entry' => $oldestEntry->id]))
            ->assertRedirect(route('tools.psychology.gratitude.history', [
                'month' => '2026-11',
                'page' => 9,
                'entry' => $oldestEntry->id,
            ]));

        $this->actingAs($member, 'user')
            ->get(route('tools.psychology.gratitude.history', [
                'month' => '2026-11',
                'page' => 9,
                'entry' => $oldestEntry->id,
            ]))
            ->assertOk()
            ->assertSee('Sun, 1 Nov')
            ->assertSee('is-selected', false);
    }

    public function test_g3_show_edit_update_delete_and_ownership(): void
    {
        $this->storage();
        $owner = $this->member('g3-owner@example.com');
        $other = $this->member('g3-other@example.com');
        $entry = $this->entry($owner, 'Original good', null, 'Original self', '2026-09-01 08:30:00', ['tired', 'happy']);
        $key = $entry->completion_key;
        $writtenAt = $entry->written_at->toDateTimeString();
        $id = $entry->id;

        $this->actingAs($owner, 'user')
            ->get(route('tools.psychology.gratitude.show', $id))
            ->assertOk()
            ->assertSee('Original good')
            ->assertSee('Skipped')
            ->assertSee('Original self')
            ->assertSee('Tue, 1 Sep')
            ->assertSee('What made you smile today?')
            ->assertSee('What strength helped you today?')
            ->assertSee('yk-gratitude-entry__card', false)
            ->assertSee('yk-gratitude-entry__note--sun', false)
            ->assertSee('😴')
            ->assertSee('😊')
            ->assertSee('Edit')
            ->assertSee('Delete')
            ->assertSee('value="DELETE"', false);

        $this->actingAs($owner, 'user')
            ->get(route('tools.psychology.gratitude.edit', $id))
            ->assertOk()
            ->assertSee('Edit gratitude entry')
            ->assertSee('Save changes')
            ->assertSee('Original good')
            ->assertSee('Original self')
            ->assertSee('value="PUT"', false);

        $this->travel(5)->minutes();

        $this->actingAs($owner, 'user')
            ->put(route('tools.psychology.gratitude.update', $id), [
                'answers' => [
                    'something-good-today' => 'Updated good',
                    'someone-i-appreciate' => 'Updated person',
                    'something-about-myself' => '',
                ],
                'feelings' => ['calm', 'stressed'],
            ])
            ->assertRedirect(route('tools.psychology.gratitude.show', $id))
            ->assertSessionHas('status', 'Your gratitude entry was updated.');

        $entry->refresh();
        $this->assertSame('Updated good', $entry->something_good_today);
        $this->assertSame('Updated person', $entry->someone_i_appreciate);
        $this->assertNull($entry->something_about_myself);
        $this->assertSame(['calm', 'stressed'], $entry->feelings);
        $this->assertSame($key, $entry->completion_key);
        $this->assertSame($writtenAt, $entry->written_at->toDateTimeString());
        $this->assertTrue($entry->updated_at->greaterThan($entry->created_at));

        $this->actingAs($owner, 'user')
            ->from(route('tools.psychology.gratitude.edit', $id))
            ->put(route('tools.psychology.gratitude.update', $id), [
                'answers' => [
                    'something-good-today' => '',
                    'someone-i-appreciate' => '',
                    'something-about-myself' => '',
                ],
            ])
            ->assertRedirect(route('tools.psychology.gratitude.edit', $id))
            ->assertSessionHasErrors('answers');

        $entry->refresh();
        $this->assertSame('Updated good', $entry->something_good_today);

        $this->actingAs($other, 'user')
            ->get(route('tools.psychology.gratitude.show', $id))
            ->assertRedirect(route('tools.psychology.gratitude.history'));

        $this->actingAs($other, 'user')
            ->put(route('tools.psychology.gratitude.update', $id), [
                'answers' => ['something-good-today' => 'Hacked'],
            ])
            ->assertRedirect(route('tools.psychology.gratitude.history'));

        $this->actingAs($other, 'user')
            ->delete(route('tools.psychology.gratitude.destroy', $id))
            ->assertRedirect(route('tools.psychology.gratitude.history'));

        $entry->refresh();
        $this->assertSame('Updated good', $entry->something_good_today);

        $this->actingAs($owner, 'user')
            ->delete(route('tools.psychology.gratitude.destroy', $id))
            ->assertRedirect(route('tools.psychology.gratitude.history'))
            ->assertSessionHas('status', 'Your gratitude entry was deleted.');

        $this->assertNull(PsychologyGratitudeEntry::query()->find($id));

        $this->actingAs($owner, 'user')
            ->delete(route('tools.psychology.gratitude.destroy', $id))
            ->assertRedirect(route('tools.psychology.gratitude.history'));
    }

    public function test_private_journal_download_contains_only_the_authenticated_members_entries(): void
    {
        $this->storage();
        $owner = $this->member('g3-download-owner@example.com');
        $other = $this->member('g3-download-other@example.com');
        $this->entry($owner, 'Owner’s quiet morning', null, null, '2026-09-01 08:30:00');
        $this->entry($other, 'Other member’s private note', null, null, '2026-09-01 08:30:00');

        $this->get(route('tools.psychology.gratitude.download'))
            ->assertRedirect(route('login'));

        $response = $this->actingAs($owner, 'user')
            ->get(route('tools.psychology.gratitude.download'));

        $response->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=gratitude-journal.txt');
        $content = $response->streamedContent();
        $this->assertStringContainsString('Owner’s quiet morning', $content);
        $this->assertStringNotContainsString('Other member’s private note', $content);
    }

    public function test_g3_rejects_oversized_answers_on_update(): void
    {
        $this->storage();
        $member = $this->member('g3-limits@example.com');
        $entry = $this->entry($member, 'Keep me', null, null, '2026-08-01 10:00:00');

        $this->actingAs($member, 'user')
            ->put(route('tools.psychology.gratitude.update', $entry->id), [
                'answers' => [
                    'something-good-today' => str_repeat('a', PsychologyCatalog::GRATITUDE_ANSWER_MAX + 1),
                ],
            ])
            ->assertSessionHasErrors('answers.something-good-today');

        $entry->refresh();
        $this->assertSame('Keep me', $entry->something_good_today);
    }

    private function storage(): void
    {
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
        Schema::create('psychology_gratitude_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->uuid('completion_key')->unique();
            $table->text('something_good_today')->nullable();
            $table->text('someone_i_appreciate')->nullable();
            $table->text('something_about_myself')->nullable();
            $table->json('feelings')->nullable();
            $table->timestamp('written_at');
            $table->timestamps();
        });
    }

    private function member(string $email): User
    {
        return User::query()->create([
            'name' => 'Gratitude Manage Member',
            'email' => $email,
            'password' => 'password-123',
        ]);
    }

    private function entry(
        User $user,
        ?string $good,
        ?string $someone,
        ?string $myself,
        string $writtenAt,
        array $feelings = []
    ): PsychologyGratitudeEntry {
        $record = new PsychologyGratitudeEntry([
            'completion_key' => (string) Str::uuid(),
            'something_good_today' => $good,
            'someone_i_appreciate' => $someone,
            'something_about_myself' => $myself,
            'feelings' => $feelings,
            'written_at' => Carbon::parse($writtenAt, GratitudeJournal::TIMEZONE),
        ]);
        $record->user_id = $user->id;
        $record->save();

        return $record;
    }
}
