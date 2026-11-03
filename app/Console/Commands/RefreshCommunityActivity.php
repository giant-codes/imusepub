<?php

namespace App\Console\Commands;

use App\Services\CommunityActivityFeed;
use Illuminate\Console\Command;

/**
 * Rebuilds the community activity feed ahead of traffic.
 *
 * The feed is cached for five minutes; warming it on a schedule means no visitor ever
 * pays the query that builds it.
 *
 * Run: php artisan activity:refresh
 */
class RefreshCommunityActivity extends Command
{
    protected $signature = 'activity:refresh';

    protected $description = 'Warm the community activity feed cache';

    public function handle(CommunityActivityFeed $feed): int
    {
        $result = $feed->refresh(60);

        $this->info(sprintf('%d events across the %s window.', $result['events']->count(), $result['windowLabel']));

        return self::SUCCESS;
    }
}
