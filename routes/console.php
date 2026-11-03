<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Regenerate the static sitemaps hourly. Needs the scheduler running
// (`php artisan schedule:work`, or a cron entry running `schedule:run`).
Schedule::command('seo:sitemaps')->hourly()->withoutOverlapping();

// Warm the community activity feed so the homepage toast never waits on the query.
Schedule::command('activity:refresh')->everyFiveMinutes()->withoutOverlapping();

// Remind a member when an admin reply has stayed unread for an hour, so the
// admin-mediated conversation still feels like a live conversation.
Schedule::command('messages:remind --minutes=60')->everyTenMinutes()->withoutOverlapping();
