<?php

namespace Tests\Feature;

use App\Models\PsychologyJournalEntry;
use App\Models\User;
use App\Services\DigitalJournal;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase21DigitalJournalHistoryApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureApiActiveSession::class);
        $this->storage();
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_journal_api_filters_by_month_and_prompt_and_groups_entries(): void
    {
        $owner = $this->member('phase21-journal-owner@example.com');
        $other = $this->member('phase21-journal-other@example.com');

        $decThoughts = $this->entry($owner, 'my-thoughts', 'December calm', 'Owner December body', '2026-12-01 09:00:00');
        $novGrowth = $this->entry($owner, 'personal-growth', 'November growth', 'Owner November body', '2026-11-15 09:00:00');
        $this->entry($other, 'my-thoughts', 'Foreign', 'Other private', '2026-12-01 10:00:00');

        Sanctum::actingAs($owner);

        $month = $this->getJson('/api/v1/my/journal-entries?from=2026-11-01&to=2026-12-31&month=2026-12')
            ->assertOk()
            ->assertJsonPath('filters.month', '2026-12')
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.id', $decThoughts->id)
            ->assertJsonPath('entries.0.month_key', '2026-12')
            ->assertJsonPath('groups.0.label', 'December 2026');

        $this->assertStringNotContainsString('Other private', $month->getContent());
        $this->assertStringNotContainsString('November growth', $month->getContent());

        $this->getJson('/api/v1/my/journal-entries?from=2026-11-01&to=2026-12-31&prompt=personal-growth')
            ->assertOk()
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.id', $novGrowth->id)
            ->assertJsonPath('filters.prompt', 'personal-growth');

        $this->getJson('/api/v1/my/journal-entries?from=2026-11-01&to=2026-12-31&q=December')
            ->assertOk()
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.title', 'December calm');

        $this->getJson('/api/v1/my/journal-entries/'.$decThoughts->id)
            ->assertOk()
            ->assertJsonPath('entry.id', $decThoughts->id)
            ->assertJsonPath('entry.body', 'Owner December body');

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/my/journal-entries/'.$decThoughts->id)->assertNotFound();
    }

    public function test_website_month_filter_uses_kolkata_boundaries(): void
    {
        $member = $this->member('phase21-journal-tz@example.com');
        $this->entry(
            $member,
            'my-thoughts',
            'Late November',
            'Still November',
            Carbon::parse('2026-11-30 23:30:00', 'Asia/Kolkata')->utc()->toDateTimeString()
        );
        $this->entry(
            $member,
            'my-thoughts',
            'Early December',
            'December body',
            Carbon::parse('2026-12-01 00:30:00', 'Asia/Kolkata')->utc()->toDateTimeString()
        );

        $service = app(DigitalJournal::class);
        $novIds = $service->historyQuery($member->id, null, '2026-11', null)->pluck('id')->all();
        $decIds = $service->historyQuery($member->id, null, '2026-12', null)->pluck('id')->all();

        $this->assertCount(1, $novIds);
        $this->assertCount(1, $decIds);
        $this->assertNotSame($novIds[0], $decIds[0]);
    }

    private function member(string $email): User
    {
        return User::create([
            'name' => 'Phase21 Journal',
            'email' => $email,
            'password' => 'secret-secret',
        ]);
    }

    private function entry(User $user, string $prompt, string $title, string $body, string $writtenAt): PsychologyJournalEntry
    {
        $entry = new PsychologyJournalEntry([
            'completion_key' => (string) \Illuminate\Support\Str::uuid(),
            'prompt_key' => $prompt,
            'title' => $title,
            'body' => $body,
            'written_at' => Carbon::parse($writtenAt, 'UTC'),
        ]);
        $entry->user_id = $user->id;
        $entry->save();

        return $entry;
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
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('psychology_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->uuid('completion_key')->unique();
            $table->string('prompt_key');
            $table->string('title', 120)->nullable();
            $table->text('body');
            $table->timestamp('written_at');
            $table->timestamps();
        });
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('tool_config_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tool_id')->nullable();
            $table->string('group_key')->nullable();
            $table->string('item_key')->nullable();
            $table->string('label')->nullable();
            $table->text('detail')->nullable();
            $table->integer('display_order')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
    }
}
