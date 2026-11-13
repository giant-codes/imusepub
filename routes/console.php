<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Regenerate the static sitemaps daily. The index is only a snapshot: content drifts from
// the moment it is written, so the run is locked (withoutOverlapping uses the cache lock)
// and pinned to one server.
Schedule::command('sitemap:generate --strict')
    ->dailyAt('03:40')
    ->withoutOverlapping(180)
    ->onOneServer();

// Warm the community activity feed so the homepage toast never waits on the query.
Schedule::command('activity:refresh')->everyFiveMinutes()->withoutOverlapping();

// Remind a member when an admin reply has stayed unread for an hour, so the
// admin-mediated conversation still feels like a live conversation.
Schedule::command('messages:remind --minutes=60')->everyTenMinutes()->withoutOverlapping();
