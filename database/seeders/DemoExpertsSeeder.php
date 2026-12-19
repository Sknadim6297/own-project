<?php

namespace Database\Seeders;

use App\Models\Availability;
use App\Models\AvailabilitySlot;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Profile;
use App\Models\Rate;
use App\Models\Service;
use App\Support\Experts\ExpertConsultationCatalogue;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fictional QA experts for the local database only.
 * Not registered from DatabaseSeeder. Refuses to run when APP_ENV=production.
 *
 *   php artisan db:seed --class=DemoExpertsSeeder
 *   DEMO_EXPERTS_CLEANUP=1 php artisan db:seed --class=DemoExpertsSeeder
 */
class DemoExpertsSeeder extends Seeder
{
    public const EMAIL_DOMAIN = 'yuktione.demo';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoExpertsSeeder is blocked when APP_ENV=production.');

            return;
        }

        if (filter_var(env('DEMO_EXPERTS_CLEANUP'), FILTER_VALIDATE_BOOLEAN)) {
            $removed = $this->cleanup();
            $this->command?->info("Removed {$removed} demo experts.");

            return;
        }

        $services = Service::query()->whereIn('slug', array_keys($this->catalogue()))->get()->keyBy('slug');
        $missing = array_diff(array_keys($this->catalogue()), $services->keys()->all());
        if ($missing !== []) {
            $this->command?->error('Missing category services: '.implode(', ', $missing));

            return;
        }

        $catalogue = app(ExpertConsultationCatalogue::class);
        $hubLinks = $services
            ->filter(fn (Service $service) => $catalogue->classifyService($service)['role'] !== 'consultation_offering')
            ->keys()
            ->all();
        if ($hubLinks !== []) {
            $this->command?->error('Demo experts cannot be linked to Explore Tools hubs: '.implode(', ', $hubLinks).'. Map each demo expert to a consultation offering before seeding.');

            return;
        }

        $created = 0;
        foreach ($this->experts() as $expert) {
            $this->upsertExpert($expert, $services[$expert['category']]);
            $created++;
        }

        $this->command?->info("Demo experts ready: {$created}. Emails end with @".self::EMAIL_DOMAIN.'.');
    }

    public function cleanup(): int
    {
        $rows = Professional::query()
            ->where('email', 'like', '%@'.self::EMAIL_DOMAIN)
            ->get();

        foreach ($rows as $professional) {
            $photo = $professional->profile?->photo;
            $this->clearChildren($professional->id);
            $professional->profile()?->delete();
            $professional->delete();
            if (is_string($photo) && $photo !== '' && str_starts_with($photo, 'demo-experts/')) {
                Storage::disk('public')->delete($photo);
            }
        }

        return $rows->count();
    }

    /**
     * @param  array<string, mixed>  $expert
     */
    private function upsertExpert(array $expert, Service $service): void
    {
        $professional = Professional::query()->firstOrNew(['email' => $expert['email']]);
        if (! $professional->exists) {
            $professional->password = Hash::make(Str::random(40));
        }
        $professional->fill([
            'name' => $expert['name'].' (Demo)',
            'status' => 'accepted',
            'active' => true,
        ]);
        $professional->save();

        $this->clearChildren($professional->id);

        $photo = $this->avatar($expert['code'], $expert['initials'], $expert['color']);

        Profile::query()->updateOrCreate(
            ['professional_id' => $professional->id],
            [
                'specialization' => $expert['specialization'].' — demo profile',
                'experience' => $expert['experience'],
                'starting_price' => $expert['fee'],
                'education' => 'Sample text only. Not a real qualification. '.$expert['qualification'],
                'bio' => 'DEMO PROFILE for YuktiOne QA. This person is fictional. Listed credentials, fees and availability are sample data, not a genuine professional listing. '.$expert['bio'].' Languages (sample): '.$expert['languages'].'. Consultation mode (sample): online video.',
                'photo' => $photo,
                'comments' => 'demo-expert',
            ]
        );

        $offering = ProfessionalService::query()->create([
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'duration' => $expert['duration'],
            'description' => 'Demo '.$service->name.' consultation. Fictional offering for QA booking tests.',
            'features' => json_encode([
                'Demo only',
                'Consultation mode: online video',
                'Duration: '.$expert['duration'].' minutes',
                'Fee: INR '.$expert['fee'],
            ]),
            'tags' => $expert['specialization'],
        ]);

        $rate = new Rate([
            'professional_id' => $professional->id,
            'professional_service_id' => $offering->id,
            'session_type' => 'Single session',
            'num_sessions' => 1,
            'rate_per_session' => $expert['fee'],
            'final_rate' => $expert['fee'],
            'sub_service_id' => null,
        ]);
        if (Schema::hasColumn('rates', 'duration')) {
            $rate->duration = (string) $expert['duration'];
        }
        $rate->save();

        $this->writeAvailability($professional->id, $expert['duration'], $expert['schedule']);
    }

    private function clearChildren(int $professionalId): void
    {
        $availabilityIds = Availability::query()->where('professional_id', $professionalId)->pluck('id');
        if ($availabilityIds->isNotEmpty()) {
            AvailabilitySlot::query()->whereIn('availability_id', $availabilityIds)->delete();
            Availability::query()->whereIn('id', $availabilityIds)->delete();
        }
        Rate::query()->where('professional_id', $professionalId)->delete();
        ProfessionalService::query()->where('professional_id', $professionalId)->delete();
    }

    /**
     * @param  array{days: list<string>, windows: list<array{0: string, 1: string}>}  $schedule
     */
    private function writeAvailability(int $professionalId, int $duration, array $schedule): void
    {
        $today = Carbon::now('Asia/Kolkata')->startOfDay();
        $until = $today->copy()->addDays(29);
        $cursor = $today->copy()->startOfMonth();

        while ($cursor->lte($until)) {
            $availability = Availability::query()->create([
                'professional_id' => $professionalId,
                'month' => $cursor->format('Y-m'),
                'session_duration' => $duration,
                'weekdays' => $schedule['days'],
                'sub_service_id' => null,
            ]);

            foreach ($schedule['days'] as $day) {
                foreach ($schedule['windows'] as [$open, $close]) {
                    $start = Carbon::createFromFormat('H:i', $open);
                    $end = Carbon::createFromFormat('H:i', $close);
                    while ($start->copy()->addMinutes($duration)->lte($end)) {
                        $slotEnd = $start->copy()->addMinutes($duration);
                        AvailabilitySlot::query()->create([
                            'availability_id' => $availability->id,
                            'weekday' => $day,
                            'start_time' => $start->format('H:i:s'),
                            'end_time' => $slotEnd->format('H:i:s'),
                        ]);
                        $start = $slotEnd;
                    }
                }
            }

            $cursor->addMonth();
        }
    }

    private function avatar(string $code, string $initials, array $color): string
    {
        $path = 'demo-experts/'.$code.'.png';
        if (! function_exists('imagecreatetruecolor')) {
            return $path;
        }

        $image = imagecreatetruecolor(480, 480);
        $background = imagecolorallocate($image, $color[0], $color[1], $color[2]);
        imagefilledrectangle($image, 0, 0, 480, 480, $background);
        $ink = imagecolorallocate($image, 255, 248, 252);
        $font = 'C:\\Windows\\Fonts\\arial.ttf';
        if (is_file($font) && function_exists('imagettftext')) {
            $box = imagettfbbox(92, 0, $font, $initials);
            $width = abs($box[2] - $box[0]);
            $x = (int) ((480 - $width) / 2);
            imagettftext($image, 92, 0, $x, 280, $ink, $font, $initials);
            imagettftext($image, 18, 0, 150, 360, $ink, $font, 'DEMO');
        } else {
            imagestring($image, 5, 210, 220, $initials, $ink);
        }

        ob_start();
        imagepng($image);
        $binary = ob_get_clean();
        imagedestroy($image);
        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    /** @return array<string, string> */
    private function catalogue(): array
    {
        return [
            'mental-wellness' => 'Mental Wellness',
            'career-counselling' => 'Career Counselling',
            'nutrition' => 'Nutrition',
            'fitness' => 'Fitness',
            'astrology' => 'Astrology',
            'tarot' => 'Tarot',
            'business-consulting' => 'Business Consulting',
            'tax-matters' => 'Tax Matters',
            'investments' => 'Investments',
        ];
    }

    /** @return list<array<string, mixed>> */
    private function experts(): array
    {
        $schedules = [
            ['days' => ['mon', 'tue', 'wed', 'thu', 'fri'], 'windows' => [['09:00', '12:00']]],
            ['days' => ['mon', 'tue', 'wed', 'thu', 'fri'], 'windows' => [['14:00', '17:00']]],
            ['days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'], 'windows' => [['18:00', '21:00']]],
            ['days' => ['sat', 'sun'], 'windows' => [['09:00', '12:00']]],
            ['days' => ['mon', 'tue', 'wed', 'thu', 'fri'], 'windows' => [['09:00', '12:00'], ['18:00', '21:00']]],
            ['days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'], 'windows' => [['14:00', '17:00']]],
        ];
        $durations = [30, 45, 60, 15];
        $fees = [499, 699, 899, 1199, 1499, 299];
        $experience = ['2-4', '4-6', '6-8', '8-10', '10+', '0-2'];

        $people = [
            ['Ananya Deshmukh', 'mental-wellness', 'Mental wellness guide', 'Sample MA Psychology text', 'Hindi, English', 'Fictional listener for mood and stress check-ins.'],
            ['Rohan Iyer', 'mental-wellness', 'Mental wellness guide', 'Sample counselling diploma text', 'English, Tamil', 'Fictional support for everyday worry.'],
            ['Meera Kulkarni', 'mental-wellness', 'Mental wellness guide', 'Sample wellbeing certificate text', 'Marathi, Hindi, English', 'Fictional calm-practice conversations.'],
            ['Arjun Menon', 'career-counselling', 'Career conversation partner', 'Sample career-coaching note', 'Malayalam, English', 'Fictional role and study-path discussions.'],
            ['Kavya Nair', 'career-counselling', 'Career conversation partner', 'Sample workshop-facilitator note', 'English, Hindi', 'Fictional interview-practice chats.'],
            ['Vikram Sethi', 'nutrition', 'Nutrition conversation partner', 'Sample dietetics classroom note', 'Hindi, Punjabi, English', 'Fictional meal-planning discussions.'],
            ['Neha Bansal', 'nutrition', 'Nutrition conversation partner', 'Sample food-science note', 'Hindi, English', 'Fictional everyday eating questions.'],
            ['Aditya Rao', 'fitness', 'Fitness conversation partner', 'Sample trainer-course note', 'Telugu, English', 'Fictional movement and routine chats.'],
            ['Pooja Chatterjee', 'fitness', 'Fitness conversation partner', 'Sample group-class note', 'Bengali, Hindi, English', 'Fictional home-workout discussions.'],
            ['Siddharth Jain', 'astrology', 'Astrology reflection partner', 'Sample chart-reading note', 'Hindi, English', 'Fictional reflective star conversations. Not a prediction service.'],
            ['Lakshmi Reddy', 'astrology', 'Astrology reflection partner', 'Sample astronomy-club note', 'Telugu, English', 'Fictional symbolic sky discussions.'],
            ['Farhan Qureshi', 'tarot', 'Tarot reflection partner', 'Sample card-study note', 'Urdu, Hindi, English', 'Fictional card reflection. Not fortune telling.'],
            ['Ishita Kapoor', 'tarot', 'Tarot reflection partner', 'Sample symbolism note', 'Hindi, English', 'Fictional question-and-card practice.'],
            ['Nikhil Joshi', 'business-consulting', 'Business conversation partner', 'Sample case-study note', 'Marathi, Hindi, English', 'Fictional small-business question practice.'],
            ['Sana Sheikh', 'business-consulting', 'Business conversation partner', 'Sample operations note', 'Hindi, English', 'Fictional planning conversations.'],
            ['Harsh Vardhan', 'tax-matters', 'Tax conversation partner', 'Sample tax-classroom note', 'Hindi, English', 'Fictional form-and-deadline explanations. Not tax advice.'],
            ['Divya Pillai', 'tax-matters', 'Tax conversation partner', 'Sample accounts note', 'Malayalam, English', 'Fictional paperwork walkthroughs. Not tax advice.'],
            ['Kabir Malhotra', 'investments', 'Money conversation partner', 'Sample finance-classroom note', 'Hindi, English', 'Fictional savings questions. Not investment advice.'],
            ['Anjali Ghosh', 'investments', 'Money conversation partner', 'Sample budgeting note', 'Bengali, English', 'Fictional goal-planning chats. Not investment advice.'],
            ['Rahul Srinivasan', 'investments', 'Money conversation partner', 'Sample markets-classroom note', 'Tamil, English', 'Fictional terminology explanations. Not investment advice.'],
        ];

        $rows = [];
        foreach ($people as $index => $person) {
            $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $parts = explode(' ', $person[0]);
            $rows[] = [
                'code' => 'demo-expert-'.$number,
                'email' => 'demo.expert.'.$number.'@'.self::EMAIL_DOMAIN,
                'name' => $person[0],
                'initials' => strtoupper($parts[0][0].$parts[1][0]),
                'category' => $person[1],
                'specialization' => $person[2],
                'qualification' => $person[3],
                'languages' => $person[4],
                'bio' => $person[5],
                'duration' => $durations[$index % count($durations)],
                'fee' => $fees[$index % count($fees)],
                'experience' => $experience[$index % count($experience)],
                'schedule' => $schedules[$index % count($schedules)],
                'color' => $this->palette()[$index],
            ];
        }

        return $rows;
    }

    /** @return list<array{0: int, 1: int, 2: int}> */
    private function palette(): array
    {
        return [
            [92, 45, 80], [120, 62, 96], [70, 78, 120], [46, 96, 92], [140, 72, 58],
            [88, 70, 130], [56, 90, 70], [130, 86, 40], [64, 72, 110], [150, 64, 90],
            [40, 88, 110], [110, 58, 70], [78, 96, 48], [96, 64, 120], [60, 70, 96],
            [128, 78, 64], [52, 84, 100], [100, 52, 88], [72, 88, 64], [84, 60, 108],
        ];
    }
}
