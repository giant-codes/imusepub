<?php

namespace App\Providers;

use App\Services\ActivityPopupPayload;
use App\Services\AdminSettings;
use App\Services\MarketplaceAdService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request: the ad components register their rotation payload on it and
        // the layout reads the registry back once, at the end of the body.
        $this->app->singleton(MarketplaceAdService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer(['layouts.public', 'layouts.app', 'layouts.auth', 'layouts.admin'], function ($view): void {
            $view->with('globalActivityPopup', app(ActivityPopupPayload::class)->build(app(AdminSettings::class), false));
        });

        if (config('quesvi.isolated')) {
            Http::preventStrayRequests();
        }
        $sitePath = rtrim((string) parse_url(config('app.url'), PHP_URL_PATH), '/');
        $urlRoot = app()->runningInConsole()
            ? rtrim((string) config('app.url'), '/')
            : request()->getSchemeAndHttpHost().$sitePath;
        URL::forceRootUrl($urlRoot);
        Paginator::useBootstrapFive();
    }
}
