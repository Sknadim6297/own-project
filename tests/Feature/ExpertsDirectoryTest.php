<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExpertsDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);

        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->string('specialization')->nullable();
            $table->string('experience')->nullable();
            $table->string('education')->nullable();
            $table->string('education2')->nullable();
            $table->decimal('starting_price', 10, 2)->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();
        });
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('sub_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('professional_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('service_name')->nullable();
            $table->string('tags')->nullable();
            $table->timestamps();
        });
        Schema::create('prof_service_sub_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_service_id');
            $table->unsignedBigInteger('sub_service_id');
        });
        Schema::create('rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->string('session_type')->nullable();
            $table->decimal('rate_per_session', 10, 2)->nullable();
            $table->decimal('final_rate', 10, 2)->nullable();
            $table->timestamps();
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->unsignedTinyInteger('rating')->default(5);
            $table->boolean('is_approved')->default(false);
            $table->timestamps();
        });
        Schema::create('availabilities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('professional_id');
            $table->text('weekdays')->nullable();
            $table->timestamps();
        });
        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('availability_id');
            $table->string('weekday')->nullable();
            $table->timestamps();
        });
        Schema::create('all_events', function (Blueprint $table) {
            $table->id();
            $table->string('heading')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('event_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->timestamps();
        });
        Schema::create('blogs', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('blog_id');
            $table->string('category')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        DB::table('professionals')->insert([
            ['id' => 1, 'name' => 'Career Coach Ava', 'email' => 'ava@example.com', 'status' => 'accepted', 'active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Psych Therapist Bo', 'email' => 'bo@example.com', 'status' => 'accepted', 'active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'Pending Expert', 'email' => 'pending@example.com', 'status' => 'pending', 'active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 4, 'name' => 'Inactive Expert', 'email' => 'inactive@example.com', 'status' => 'accepted', 'active' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 5, 'name' => 'Archana Career Counsellor', 'email' => 'archana@example.com', 'status' => 'accepted', 'active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 6, 'name' => 'Mental Health Only Sam', 'email' => 'sam@example.com', 'status' => 'accepted', 'active' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('profiles')->insert([
            [
                'professional_id' => 1,
                'specialization' => 'Career coaching',
                'experience' => '2-4',
                'education' => 'MBA Coaching',
                'starting_price' => 800,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 2,
                'specialization' => 'Clinical psychology',
                'experience' => '10+',
                'education' => 'M.Phil Psychology',
                'starting_price' => 1200,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 3,
                'specialization' => 'Psychology',
                'experience' => '4-6',
                'education' => null,
                'starting_price' => 500,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 4,
                'specialization' => 'Therapy',
                'experience' => '6-8',
                'education' => null,
                'starting_price' => 400,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 5,
                'specialization' => 'Career Counsellor',
                'experience' => '4-6',
                'education' => 'Psychological Counselling',
                'starting_price' => 1500,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 6,
                'specialization' => 'Mental Health Counselling (Mental and Emotional Health)',
                'experience' => '2-4',
                'education' => 'MA Psychology',
                'starting_price' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('services')->insert([
            [
                'id' => 1,
                'name' => 'Career Guidance',
                'slug' => 'qa-career-guidance',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'name' => 'Career Counsellor',
                'slug' => 'best-career-counsellor-online-india',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 3,
                'name' => 'Psychologists',
                'slug' => 'best-online-psychologists-india',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('professional_services')->insert([
            [
                'professional_id' => 1,
                'service_id' => 1,
                'service_name' => 'Career Guidance',
                'tags' => 'career,job',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 2,
                'service_id' => 3,
                'service_name' => 'Psychologists',
                'tags' => 'psychology,therapy',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 5,
                'service_id' => 2,
                'service_name' => 'Career Counsellor',
                'tags' => 'career,counsellor',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function test_professionals_page_shows_premium_shell_and_eligible_experts_only(): void
    {
        $response = $this->get(route('professionals'));

        $response->assertOk()
            ->assertSee('yk-tools-hero', false)
            ->assertSee('yk-tools-hero__title', false)
            ->assertSee('yuktione-tools-hero-lotus.png', false)
            ->assertSee('Experts', false)
            ->assertSee('yuktione-experts.css', false)
            ->assertSee('yuktione-pro-directory.css', false)
            ->assertSee('yuktione-tools-page.css', false)
            ->assertSee('yk-experts-filterbar', false)
            ->assertSee('yk-experts-filterbar__trigger', false)
            ->assertSee('yk-pro__pill', false)
            ->assertSee('data-pro-cats', false)
            ->assertDontSee('yk-pro__cat-card', false)
            ->assertSee('yk-pcard', false)
            ->assertSee('data-pro-fav', false)
            ->assertSee('Book a Session', false)
            ->assertSee('Career Coach Ava', false)
            ->assertSee('Psych Therapist Bo', false)
            ->assertDontSee('Pending Expert', false)
            ->assertDontSee('Inactive Expert', false)
            ->assertDontSee('Find the right', false)
            ->assertDontSee('yk-toolpage__hero', false)
            ->assertDontSee('yk-filter-chip', false)
            ->assertSee('View Profile', false)
            ->assertSee('Book', false)
            ->assertSee('yuktione-experts.js', false)
            ->assertSee('2–4 yrs', false)
            ->assertSee('10+ yrs', false);
    }

    public function test_expert_name_prefix_search_is_case_insensitive(): void
    {
        $this->get(route('professionals', ['q' => 'c']))
            ->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false)
            ->assertDontSee('Archana Career Counsellor', false);

        $this->get(route('professionals', ['q' => 'ca']))
            ->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Archana Career Counsellor', false);

        $this->get(route('professionals', ['q' => 'car']))
            ->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false);

        $this->get(route('professionals', ['q' => 'CA']))
            ->assertOk()
            ->assertSee('Career Coach Ava', false);

        $this->get(route('professionals', ['q' => 'psy']))
            ->assertOk()
            ->assertSee('Psych Therapist Bo', false)
            ->assertDontSee('Career Coach Ava', false);

        $this->get(route('professionals', ['q' => 'zzz']))
            ->assertOk()
            ->assertSee('No matching results found', false)
            ->assertDontSee('Career Coach Ava', false);
    }

    public function test_prefix_search_does_not_match_mid_name_or_specialty_only(): void
    {
        // "Coach" appears mid-name on Ava; prefix search must not match.
        $this->get(route('professionals', ['q' => 'Coach']))
            ->assertOk()
            ->assertSee('No matching results found', false)
            ->assertDontSee('Career Coach Ava', false);

        // Specialization-only match must not surface under name-prefix search.
        $this->get(route('professionals', ['q' => 'Clinical']))
            ->assertOk()
            ->assertSee('No matching results found', false)
            ->assertDontSee('Psych Therapist Bo', false);
    }

    public function test_live_search_partial_response_returns_results_fragment(): void
    {
        $response = $this->get(route('professionals', [
            'q' => 'Arch',
            'partial' => 1,
        ]), [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk()
            ->assertSee('Archana Career Counsellor', false)
            ->assertDontSee('Explore Experts', false)
            ->assertDontSee('Career Coach Ava', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_prefix_search_works_with_specialization_filter(): void
    {
        $this->get(route('professionals', [
            'category' => 'career-counsellor',
            'q' => 'a',
        ]))->assertOk()
            ->assertSee('Archana Career Counsellor', false)
            ->assertDontSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false);
    }

    public function test_specialization_filter_and_empty_state(): void
    {
        $response = $this->get(route('professionals', [
            'type' => 'experts',
            'types' => ['experts'],
            'category' => 'clinical-psychology',
        ]));

        $response->assertOk()
            ->assertSee('Psych Therapist Bo', false)
            ->assertDontSee('Mental Health Only Sam', false)
            ->assertDontSee('Career Coach Ava', false)
            ->assertDontSee('Archana Career Counsellor', false)
            ->assertSee('aria-selected="true"', false)
            ->assertSee('Clinical psychology', false)
            ->assertSee('Expert specialisations', false);

        $empty = $this->get(route('professionals', [
            'category' => 'clinical-psychology',
            'experience' => '0-2',
        ]));

        $empty->assertOk()
            ->assertSee('No matching experts', false)
            ->assertSee('View all experts', false)
            ->assertDontSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false)
            ->assertDontSee('Archana Career Counsellor', false);
    }

    public function test_specialization_filter_keeps_exact_profile_meta(): void
    {
        $clinical = $this->get(route('professionals', [
            'type' => 'experts',
            'types' => ['experts'],
            'category' => 'clinical-psychology',
        ]));

        $clinical->assertOk()
            ->assertSee('Psych Therapist Bo', false)
            ->assertDontSee('Archana Career Counsellor', false);

        $career = $this->get(route('professionals', [
            'type' => 'experts',
            'category' => 'career-coaching',
        ]));

        $career->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Archana Career Counsellor', false)
            ->assertDontSee('Psych Therapist Bo', false)
            ->assertDontSee('Mental Health Only Sam', false);

        $counsellor = $this->get(route('professionals', [
            'category' => 'career-counsellor',
        ]));

        $counsellor->assertOk()
            ->assertSee('Archana Career Counsellor', false)
            ->assertDontSee('Career Coach Ava', false);
    }

    public function test_switching_specializations_replaces_result_set(): void
    {
        $clinical = $this->get(route('professionals', ['category' => 'clinical-psychology']));
        $clinical->assertOk()
            ->assertSee('Psych Therapist Bo', false)
            ->assertDontSee('Career Coach Ava', false);

        $career = $this->get(route('professionals', ['category' => 'career-coaching']));
        $career->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false);

        $cleared = $this->get(route('professionals'));
        $cleared->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertSee('Psych Therapist Bo', false)
            ->assertSee('Career coaching', false)
            ->assertSee('Clinical psychology', false);
    }

    public function test_experience_filter_uses_exact_profile_buckets(): void
    {
        $this->get(route('professionals', ['experience' => '2-4']))
            ->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false);

        $this->get(route('professionals', ['experience' => '10+']))
            ->assertOk()
            ->assertSee('Psych Therapist Bo', false)
            ->assertDontSee('Career Coach Ava', false);

        $this->get(route('professionals', ['experience' => '3-5']))
            ->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertSee('Psych Therapist Bo', false);
    }

    public function test_price_sort_uses_effective_session_price(): void
    {
        // Bo has starting_price 1200, but a cheaper live session rate of 300.
        DB::table('rates')->insert([
            [
                'professional_id' => 2,
                'session_type' => 'single',
                'rate_per_session' => 300,
                'final_rate' => 300,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'professional_id' => 1,
                'session_type' => 'single',
                'rate_per_session' => 950,
                'final_rate' => 950,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Range strings must use the lower bound for card price + sort.
        DB::table('profiles')->where('professional_id', 6)->update([
            'starting_price' => '400-900',
        ]);

        $asc = $this->get(route('professionals', ['sort' => 'price_asc']));
        $asc->assertOk();
        $ascHtml = $asc->getContent();
        $boPos = strpos($ascHtml, 'Psych Therapist Bo');
        $avaPos = strpos($ascHtml, 'Career Coach Ava');
        $this->assertNotFalse($boPos);
        $this->assertNotFalse($avaPos);
        $this->assertLessThan($avaPos, $boPos, 'Cheapest effective session price should come first');
        $asc->assertSee('From', false)->assertSee('300', false);

        $sam = $this->get(route('professionals', [
            'category' => 'mental-health-counselling-mental-and-emotional-health',
        ]));
        $sam->assertOk()->assertSee('From', false)->assertSee('400', false);

        $desc = $this->get(route('professionals', ['sort' => 'price_desc']));
        $desc->assertOk();
        $descHtml = $desc->getContent();
        $boPosDesc = strpos($descHtml, 'Psych Therapist Bo');
        $archanaPos = strpos($descHtml, 'Archana Career Counsellor');
        $this->assertNotFalse($boPosDesc);
        $this->assertNotFalse($archanaPos);
        $this->assertLessThan($boPosDesc, $archanaPos, 'Highest priced expert should come before cheaper Bo');
    }

    public function test_service_filter_and_combined_filters_persist_in_links(): void
    {
        $response = $this->get(route('professionals', [
            'category' => 'career-coaching',
            'service' => 'qa-career-guidance',
            'experience' => '2-4',
        ]));

        $response->assertOk()
            ->assertSee('Career Coach Ava', false)
            ->assertDontSee('Psych Therapist Bo', false)
            ->assertSee('experience=2-4', false)
            ->assertSee('Clear filters', false);

        $this->get(route('professionals', [
            'category' => 'career-coaching',
            'service' => 'qa-career-guidance',
            'experience' => '10+',
        ]))->assertOk()
            ->assertSee('No matching experts', false)
            ->assertDontSee('Career Coach Ava', false);
    }
}
