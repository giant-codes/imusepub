<?php

declare(strict_types=1);

/**
 * Promote the newest authored batch so it opens the landing feed for a while.
 *
 * The landing orders by hub_priority then a random draw, so a fresh batch otherwise sits deep
 * behind months of threads. This sets hub_priority for the titles listed in the newest spec files
 * only: the very newest one (carding2-specs) gets HubPriority::PRIORITY so it opens the landing
 * feed while it is current, and the other recent batches keep HubPriority::BATCH so they stay in
 * the window behind it. Idempotent, safe to rerun. Run it AFTER tools/seed-hub-priority.php, which
 * recomputes the other rows from their titles.
 *
 * Usage: C:/xampp/php/php.exe tools/promote-activity-batch.php [--dry] [--reset]
 */

require __DIR__.'/../vendor/autoload.php';

use App\Support\HubPriority;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$reset = in_array('--reset', $argv, true);

$titles = [];
foreach (['activity-specs', 'human-specs', 'hova-specs', 'seo-specs', 'cyber-specs', 'cyber2-specs', 'fullz-specs',
    'heritage-specs', 'priority-specs', 'cardinghub-specs', 'cardingsecrets-specs', 'cardingsecrets-remaining-specs',
    'carding2-specs', 'dated-batch-specs'] as $specFile) {
    foreach (file($root.'/tools/data/'.$specFile.'.txt') ?: [] as $raw) {
        $line = trim($raw);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $titles[] = explode('|', $line)[1];
    }
}

// The newest batch leads the feed on its own; everything above keeps the BATCH band behind it.
$leadTitles = [];
foreach (file($root.'/tools/data/carding3-specs.txt') ?: [] as $raw) {
    $line = trim($raw);
    if ($line === '' || $line[0] === '#') {
        continue;
    }
    $leadTitles[] = explode('|', $line)[1];
}

$level = $reset ? HubPriority::METHOD : HubPriority::BATCH;
$matched = 0;
foreach (array_chunk($titles, 200) as $chunk) {
    $ids = DB::table('questions')->whereIn('title', $chunk)->pluck('id');
    foreach ($ids as $id) {
        $matched++;
        if (! $dry) {
            DB::table('questions')->where('id', $id)->update(['hub_priority' => $level]);
        }
    }
}

$leadMatched = 0;
$leadLevel = $reset ? HubPriority::METHOD : HubPriority::PRIORITY;
foreach (array_chunk($leadTitles, 200) as $chunk) {
    $ids = DB::table('questions')->whereIn('title', $chunk)->pluck('id');
    foreach ($ids as $id) {
        $leadMatched++;
        if (! $dry) {
            DB::table('questions')->where('id', $id)->update(['hub_priority' => $leadLevel]);
        }
    }
}

printf("%s batch titles=%d matched=%d level=%d | lead titles=%d matched=%d level=%d\n",
    $dry ? 'DRY' : 'DONE', count($titles), $matched, $level, count($leadTitles), $leadMatched, $leadLevel);
