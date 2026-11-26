<?php

namespace App\Providers;

use App\Services\ActivityPopupPayload;
use App\Services\AdminSettings;
use App\Services\MarketplaceAdService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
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
        PreventRequestsDuringMaintenance::except('_tick/status');

        // §1.2: every absolute URL must be https in production. Gated so a copy can opt in
        // via APP_FORCE_HTTPS when it is asserting production-shaped output.
        if ($this->app->environment('production') || env('APP_FORCE_HTTPS', false)) {
            URL::forceScheme('https');
        }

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
        // The public origin comes from config('app.url'), not the request host: a copy served
        // on localhost must still emit production URLs, or every asset and canonical points
        // somewhere the crawler cannot reach.
        $urlRoot = rtrim((string) config('app.url'), '/');
        URL::forceRootUrl($urlRoot);

        // The paginator resolves its path from the request, so on a copy it emits
        // http://localhost/...?page=N. Re-root it and strip the local mount prefix.
        Paginator::currentPathResolver(function (): string {
            $base = rtrim((string) config('app.url'), '/');
            $path = '/'.ltrim((string) request()->path(), '/');
            foreach (['/imusepub', '/darkquora', '/giantpips'] as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    $path = substr($path, strlen($prefix));

                    break;
                }
            }

            return $base.'/'.ltrim($path, '/');
        });
        Paginator::useBootstrapFive();
    }
}
