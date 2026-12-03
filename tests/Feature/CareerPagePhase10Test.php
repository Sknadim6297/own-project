<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\JobApplication;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CareerPagePhase10Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('careers', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('location')->nullable();
            $table->string('job_type')->nullable();
            $table->string('department')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('career_id');
            $table->string('full_name');
            $table->string('email');
            $table->string('phone_country')->nullable();
            $table->string('phone_number');
            $table->string('compensation_expectation')->nullable();
            $table->text('why_perfect_fit')->nullable();
            $table->string('cv_resume')->nullable();
            $table->string('cover_letter_file')->nullable();
            $table->text('cover_letter_text')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }

    public function test_career_page_renders_open_roles_without_guidance_section_or_invented_offices(): void
    {
        Career::query()->create([
            'title' => 'Product Designer',
            'location' => 'Remote',
            'job_type' => 'Full-time',
            'department' => 'Product',
            'description' => 'Design YuktiOne experiences.',
            'status' => 'active',
        ]);

        $response = $this->get(route('career'));

        $response->assertOk()
            ->assertSee('Careers at YuktiOne')
            ->assertSee('Open positions')
            ->assertSee('Product Designer')
            ->assertDontSee('Career counselling')
            ->assertDontSee('Guidance, tools, and experts')
            ->assertDontSee('Career tools')
            ->assertDontSee('Career experts')
            ->assertDontSee('Mumbai')
            ->assertDontSee('Kolkata')
            ->assertDontSee('We’re country-wide')
            ->assertDontSee("We're country-wide");
    }

    public function test_inactive_roles_are_hidden_from_career_page(): void
    {
        Career::query()->create([
            'title' => 'Hidden Role',
            'status' => 'inactive',
        ]);
        Career::query()->create([
            'title' => 'Visible Role',
            'status' => 'active',
        ]);

        $this->get(route('career'))
            ->assertOk()
            ->assertSee('Visible Role')
            ->assertDontSee('Hidden Role');
    }

    public function test_job_details_page_and_application_persist(): void
    {
        Storage::fake('public');

        $career = Career::query()->create([
            'title' => 'Support Associate',
            'location' => 'India',
            'job_type' => 'Full-time',
            'status' => 'active',
            'description' => 'Help customers on YuktiOne.',
        ]);

        $this->get(route('job.details', $career->id))
            ->assertOk()
            ->assertSee('Support Associate')
            ->assertSee('Apply')
            ->assertSee('+91', false)
            ->assertDontSee('GBP/gross');

        $cv = UploadedFile::fake()->create('resume.pdf', 120, 'application/pdf');

        $this->postJson(route('job.application.store'), [
            'career_id' => $career->id,
            'full_name' => 'Phase Ten Applicant',
            'email' => 'career-phase10@example.test',
            'phone_country' => '91',
            'phone_number' => '9876543210',
            'compensation_expectation' => 'As discussed',
            'why_perfect_fit' => 'Relevant support experience.',
            'cv_resume' => $cv,
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(1, JobApplication::query()->count());
        $application = JobApplication::query()->first();
        $this->assertSame('Phase Ten Applicant', $application->full_name);
        $this->assertSame((int) $career->id, (int) $application->career_id);
        Storage::disk('public')->assertExists($application->cv_resume);
    }
}
