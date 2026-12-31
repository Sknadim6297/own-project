<?php

namespace App\Providers;

use App\Support\EmailBranding;
use App\Support\Tools\ToolsCatalogReturn;
use App\View\Composers\SidebarComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class ViewServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        View::composer('admin.sections.sidebar', SidebarComposer::class);

        View::composer(['emails.*', 'emails.*.*', 'emails.*.*.*'], function ($view) {
            if (! $view->offsetExists('brand')) {
                $view->with(EmailBranding::layoutVariables());
            }
        });

        View::composer('*', function ($view) {
            if (! request()->routeIs('tools.*')) {
                return;
            }
            if ($view->offsetExists('toolsCatalogBackUrl')) {
                return;
            }
            $view->with('toolsCatalogBackUrl', ToolsCatalogReturn::backHref(request()));
        });
    }
}
