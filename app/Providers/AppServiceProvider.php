<?php

namespace App\Providers;

use App\Services\ActivityPopupPayload;
use App\Services\AdminSettings;
use App\Services\MarketplaceAdService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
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
            // Only the first event: the markup is the no-JS fallback, the rest arrives from
            // /api/activity-popup.json.
            $view->with('globalActivityPopup', app(ActivityPopupPayload::class)->build(app(AdminSettings::class), true, 1));
        });

        // Both public payloads are cheap but unauthenticated; the DB cost is already bounded,
        // this just stops a loop. Per IP, one bucket shared by the two endpoints.
        RateLimiter::for('payloads', static fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));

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
