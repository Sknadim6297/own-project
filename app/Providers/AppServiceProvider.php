<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\AllEvent;
use App\Models\Blog;
use App\Models\BlogPost;
use App\Models\EventDetail;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Profile;
use App\Models\User;
use App\Services\GlobalSearchService;
use App\Services\Meetings\GoogleCalendarClient;
use App\Services\Meetings\GoogleCalendarMeetProvider;
use App\Services\Meetings\JitsiMeetingLinkProvider;
use App\Services\Meetings\MeetingLinkGenerator;
use App\Services\Meetings\MeetingLinkProviderResolver;
use App\Services\TarotDraft;
use App\Support\BrandHeading;
use App\Support\Experts\ExpertEligibility;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One TarotDraft per request so Cache-backed API mode and nested draw/interpretation
        // services share the same instance (website session mode unchanged).
        $this->app->singleton(TarotDraft::class);
        $this->app->singleton(ExpertEligibility::class);
        $this->app->singleton(MeetingLinkGenerator::class);
        $this->app->singleton(GoogleCalendarClient::class);
        $this->app->singleton(JitsiMeetingLinkProvider::class);
        $this->app->singleton(GoogleCalendarMeetProvider::class);
        $this->app->singleton(MeetingLinkProviderResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Refuse an unsafe production debug posture (including stale config:cache).
        if ($this->app->environment('production') && config('app.debug') === true) {
            throw new \RuntimeException(
                'Unsafe configuration: APP_DEBUG must be false when APP_ENV is production. Clear config cache after correcting .env (php artisan config:clear).'
            );
        }

        Paginator::defaultView('pagination.yuktione');
        Paginator::defaultSimpleView('pagination.yuktione');

        // Configure morph map for polymorphic relationships
        Relation::morphMap([
            'admin' => Admin::class,
            'professional' => Professional::class,
            'user' => User::class,
            'customer' => User::class, // Add customer as alias for User
        ]);

        // Home-style two-tone headings: @ykTwoTone('Daily Mood Check')
        Blade::directive('ykTwoTone', function ($expression) {
            return "<?php echo \\App\\Support\\BrandHeading::twoTone({$expression}); ?>";
        });

        $forgetSearchIndex = static fn () => GlobalSearchService::forgetIndex();
        foreach ([
            Professional::class,
            Profile::class,
            ProfessionalService::class,
            AllEvent::class,
            EventDetail::class,
            Blog::class,
            BlogPost::class,
            ExpertMappingReview::class,
        ] as $model) {
            $model::saved($forgetSearchIndex);
            $model::deleted($forgetSearchIndex);
        }
    }
}