<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Experts category system:
 * - expert_categories (admin-managed hubs)
 * - services.is_bookable + services.expert_category_id
 * - profiles.expert_category_id + profiles.consultation_service_id
 * - expert_mapping_reviews (unresolved professional mappings)
 *
 * Does not drop columns/tables. Safe to roll back by dropping only what this adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('expert_categories')) {
            Schema::create('expert_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('tone', 32)->nullable();
                $table->string('icon', 64)->nullable();
                $table->string('icon_path')->nullable();
                $table->unsignedInteger('display_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('show_on_customer')->default(true);
                $table->boolean('hide_when_empty')->default(true);
                $table->json('tools_slugs')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('expert_categories') && ! Schema::hasColumn('expert_categories', 'hide_when_empty')) {
            Schema::table('expert_categories', function (Blueprint $table) {
                $table->boolean('hide_when_empty')->default(true)->after('show_on_customer');
            });
        }

        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'is_bookable')) {
                $table->boolean('is_bookable')->default(false)->after('show_in_explore_tools');
            }
            if (! Schema::hasColumn('services', 'expert_category_id')) {
                $table->foreignId('expert_category_id')
                    ->nullable()
                    ->after('is_bookable')
                    ->constrained('expert_categories')
                    ->nullOnDelete();
            }
        });

        Schema::table('profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('profiles', 'expert_category_id')) {
                $table->foreignId('expert_category_id')
                    ->nullable()
                    ->after('specialization')
                    ->constrained('expert_categories')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('profiles', 'consultation_service_id')) {
                $table->foreignId('consultation_service_id')
                    ->nullable()
                    ->after('expert_category_id')
                    ->constrained('services')
                    ->nullOnDelete();
            }
        });

        if (! Schema::hasTable('expert_mapping_reviews')) {
            Schema::create('expert_mapping_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('professional_id')->constrained('professionals')->cascadeOnDelete();
                $table->string('status', 32)->default('pending'); // pending|resolved|skipped
                $table->string('existing_specialization')->nullable();
                $table->unsignedBigInteger('existing_service_id')->nullable();
                $table->unsignedBigInteger('proposed_category_id')->nullable();
                $table->unsignedBigInteger('proposed_service_id')->nullable();
                $table->string('evidence', 500)->nullable();
                $table->string('conflict_reason', 500)->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestamps();
                $table->unique('professional_id');
            });
        }

        $this->seedCategoriesAndLinks();
    }

    public function down(): void
    {
        if (Schema::hasTable('expert_mapping_reviews')) {
            Schema::drop('expert_mapping_reviews');
        }

        Schema::table('profiles', function (Blueprint $table) {
            if (Schema::hasColumn('profiles', 'consultation_service_id')) {
                $table->dropConstrainedForeignId('consultation_service_id');
            }
            if (Schema::hasColumn('profiles', 'expert_category_id')) {
                $table->dropConstrainedForeignId('expert_category_id');
            }
        });

        Schema::table('services', function (Blueprint $table) {
            if (Schema::hasColumn('services', 'expert_category_id')) {
                $table->dropConstrainedForeignId('expert_category_id');
            }
            if (Schema::hasColumn('services', 'is_bookable')) {
                $table->dropColumn('is_bookable');
            }
        });

        Schema::dropIfExists('expert_categories');
    }

    private function seedCategoriesAndLinks(): void
    {
        if (DB::table('expert_categories')->exists()) {
            return;
        }

        $now = now();
        $categories = [
            ['slug' => 'mental-health', 'name' => 'Mental Health', 'tone' => 'mint', 'icon' => 'lotus', 'order' => 1, 'tools' => ['mental-wellness']],
            ['slug' => 'astrology-tarot', 'name' => 'Astrology & Tarot', 'tone' => 'lavender', 'icon' => 'moon', 'order' => 2, 'tools' => ['astrology', 'tarot']],
            ['slug' => 'relationships', 'name' => 'Relationships', 'tone' => 'blush', 'icon' => 'heart', 'order' => 3, 'tools' => []],
            ['slug' => 'career-business', 'name' => 'Career & Business', 'tone' => 'lilac', 'icon' => 'chart', 'order' => 4, 'tools' => ['career-counselling', 'business-consulting']],
            ['slug' => 'money-finance', 'name' => 'Money & Finance', 'tone' => 'cream', 'icon' => 'coins', 'order' => 5, 'tools' => ['tax-matters', 'investments']],
            ['slug' => 'health-wellness', 'name' => 'Health & Wellness', 'tone' => 'mint', 'icon' => 'leaf', 'order' => 6, 'tools' => []],
            ['slug' => 'parenting', 'name' => 'Parenting', 'tone' => 'blush', 'icon' => 'family', 'order' => 7, 'tools' => []],
            ['slug' => 'lifestyle', 'name' => 'Lifestyle', 'tone' => 'sage', 'icon' => 'cup', 'order' => 8, 'tools' => []],
            ['slug' => 'spirituality', 'name' => 'Spirituality', 'tone' => 'lavender', 'icon' => 'spark', 'order' => 9, 'tools' => []],
            ['slug' => 'creativity', 'name' => 'Creativity', 'tone' => 'blue', 'icon' => 'bulb', 'order' => 10, 'tools' => []],
            ['slug' => 'nutrition-fitness', 'name' => 'Nutrition & Fitness', 'tone' => 'mint', 'icon' => 'fitness', 'order' => 11, 'tools' => ['nutrition', 'fitness']],
        ];

        $ids = [];
        foreach ($categories as $category) {
            $ids[$category['slug']] = DB::table('expert_categories')->insertGetId([
                'name' => $category['name'],
                'slug' => $category['slug'],
                'tone' => $category['tone'],
                'icon' => $category['icon'],
                'icon_path' => null,
                'display_order' => $category['order'],
                'is_active' => true,
                'show_on_customer' => true,
                'tools_slugs' => json_encode($category['tools']),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Historical ID map used at first deploy. These IDs matched one local catalogue
        // and must not be treated as production service identities. Repair is handled
        // by experts:repair-service-semantics (name/slug), not by re-running this map.
        $serviceMap = [
            6 => 'mental-health',       // Psychologists (inactive catalogue; historical links kept)
            10 => 'astrology-tarot',    // Astrologers (+ Tarot/Palm/Vastu sub-services)
            3 => 'career-business',     // Career Counsellor
            4 => 'career-business',     // Business Counsellor
            5 => 'money-finance',       // Estate and Will Planners
            20 => 'money-finance',      // Accounting and tax experts
            7 => 'lifestyle',           // Image Consultant
            12 => 'lifestyle',          // Influencers
            11 => 'creativity',         // Interior Designers
            8 => 'nutrition-fitness',   // Nutritionists
            9 => 'nutrition-fitness',   // Physical Trainers
        ];

        foreach ($serviceMap as $serviceId => $slug) {
            if (! isset($ids[$slug])) {
                continue;
            }
            if (! DB::table('services')->where('id', $serviceId)->exists()) {
                continue;
            }
            DB::table('services')->where('id', $serviceId)->update([
                'is_bookable' => true,
                'expert_category_id' => $ids[$slug],
                'updated_at' => $now,
            ]);
        }
    }
};
