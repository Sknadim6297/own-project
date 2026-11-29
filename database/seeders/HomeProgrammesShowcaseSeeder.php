<?php

namespace Database\Seeders;

use App\Models\AllEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Upserts the home Programmes showcase cards into all_events (approved + homepage).
 */
class HomeProgrammesShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('all_events')) {
            return;
        }

        $programmes = [
            [
                'heading' => 'Manage Anxiety & Build Calm',
                'mini_heading' => '4 Lessons',
                'short_description' => 'Structured guidance to ease anxiety and build calmer daily habits.',
                'file' => 'programme-calm.jpg',
                'date' => now()->addWeeks(2)->toDateString(),
            ],
            [
                'heading' => 'Career Clarity & Next Steps',
                'mini_heading' => '6 Lessons',
                'short_description' => 'Practical learning to map your strengths and plan confident next steps.',
                'file' => 'programme-career.jpg',
                'date' => now()->addWeeks(3)->toDateString(),
            ],
            [
                'heading' => 'Healthy Habits, Lasting Change',
                'mini_heading' => '5 Lessons',
                'short_description' => 'Long-term transformation through simple, sustainable health habits.',
                'file' => 'programme-habits.jpg',
                'date' => now()->addWeeks(4)->toDateString(),
            ],
        ];

        $destDir = storage_path('app/public/allevents');
        File::ensureDirectoryExists($destDir);

        foreach ($programmes as $programme) {
            $source = public_path('frontend/assets/img/programmes/'.$programme['file']);
            $stored = 'allevents/'.$programme['file'];
            $dest = storage_path('app/public/'.$stored);

            if (is_file($source) && ! is_file($dest)) {
                File::copy($source, $dest);
            }

            AllEvent::query()->updateOrCreate(
                ['heading' => $programme['heading']],
                [
                    'mini_heading' => $programme['mini_heading'],
                    'short_description' => $programme['short_description'],
                    'card_image' => is_file($dest) ? $stored : null,
                    'date' => $programme['date'],
                    'time' => '10:00:00',
                    'starting_fees' => 0,
                    'status' => 'approved',
                    'show_on_homepage' => true,
                    'created_by_type' => 'admin',
                    'professional_id' => null,
                ]
            );
        }
    }
}
