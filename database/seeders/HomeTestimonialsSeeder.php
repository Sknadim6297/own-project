<?php

namespace Database\Seeders;

use App\Models\Testimonial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds sample home testimonials only when the table is empty.
 * Existing admin / legacy rows are left untouched.
 */
class HomeTestimonialsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('testimonials')) {
            return;
        }

        if (Testimonial::query()->exists()) {
            return;
        }

        $stories = [
            [
                'file' => 'avatar-ritika.jpg',
                'name' => 'Ritika S.',
                'role' => 'Marketing Professional',
                'description' => 'YuktiOne helped me manage my anxiety and build a healthier routine. I feel more balanced and in control.',
            ],
            [
                'file' => 'avatar-arjun.jpg',
                'name' => 'Arjun M.',
                'role' => 'Product Manager',
                'description' => 'The career counselling session gave me the clarity and confidence to switch to a role I truly enjoy.',
            ],
            [
                'file' => 'avatar-neha.jpg',
                'name' => 'Neha P.',
                'role' => 'Entrepreneur',
                'description' => 'A simple, trusted platform with great experts and practical tools. It has become my go-to for overall wellbeing.',
            ],
        ];

        $destDir = storage_path('app/public/testimonials');
        File::ensureDirectoryExists($destDir);

        foreach ($stories as $story) {
            $source = public_path('frontend/assets/img/testimonials-showcase/'.$story['file']);
            $stored = 'testimonials/'.$story['file'];
            $dest = storage_path('app/public/'.$stored);

            if (is_file($source) && ! is_file($dest)) {
                File::copy($source, $dest);
            }

            Testimonial::query()->create([
                'image' => is_file($dest) ? $stored : $story['file'],
                'name' => $story['name'],
                'role' => $story['role'],
                'description' => $story['description'],
            ]);
        }
    }
}
