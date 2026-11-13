<?php

namespace App\Providers;

use App\Services\AdminSettings;
use App\Services\CommunityActivityFeed;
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
            $activityPopup = null;
            $settings = app(AdminSettings::class);
            if ($settings->enabled('activity_popup_enabled', true)) {
                $maxPerSession = max(1, min(20, (int) $settings->get('activity_popup_max_per_session', 5)));
                // The card now cycles the pool for as long as the page is open, so a wider pool
                // means more variety before an event comes round again.
                $feed = app(CommunityActivityFeed::class)->latest(60);
                if ($feed['events']->isNotEmpty()) {
                    $legacyPosition = (string) $settings->get('activity_popup_position', 'bottom-right');
                    $desktopPosition = (string) $settings->get('activity_popup_desktop_position', $legacyPosition);
                    $mobilePosition = (string) $settings->get('activity_popup_mobile_position', $legacyPosition);
                    $positions = ['top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'];
                    $activityPopup = [
                        'events' => $feed['events'],
                        'windowLabel' => $feed['windowLabel'],
                        'options' => [
                            'desktopPosition' => in_array($desktopPosition, $positions, true) ? $desktopPosition : 'bottom-right',
                            'mobilePosition' => in_array($mobilePosition, $positions, true) ? $mobilePosition : 'bottom-right',
                            'initialDelay' => max(1, min(60, (int) $settings->get('activity_popup_initial_delay', 6))),
                            'duration' => max(4, min(30, (int) $settings->get('activity_popup_display_duration', 9))),
                            'interval' => max(0, min(120, (int) $settings->get('activity_popup_interval', 1))),
                            'maxPerSession' => $maxPerSession,
                            'showMobile' => $settings->enabled('activity_popup_show_mobile', true),
                            'soundEnabled' => $settings->enabled('activity_popup_sound_enabled', true),
                            'windowLabel' => $feed['windowLabel'],
                            // Being on the thread you are already reading makes the toast noise.
                            'skipCurrentPage' => $settings->enabled('activity_popup_skip_current_page', true),
                        ],
                    ];
                }
            }

            $view->with('globalActivityPopup', $activityPopup);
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
