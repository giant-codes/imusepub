<?php

declare(strict_types=1);

/**
 * Shows which source batch each card in the landing feed comes from.
 *
 * The landing feed leads with the topics in config('quesvi.feed.lead_topics') and then by
 * hub_priority, so a new batch can be live, indexed and correct while still being invisible on
 * page 1. This prints the mix for a few feed seeds, which is the quick "is the new batch actually
 * surfacing?" check after an import (see docs/darknet-discussions/README.txt, LIKES AND
 * LANDING-FEED VISIBILITY).
 *
 * Batch labels come from the tools/data/*-specs.txt title lists, so the tool needs no extra state.
 *
 * Usage: php tools/check-landing-mix.php [base-url]      (default http://localhost/darkquora)
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$label = [];
foreach (glob($root.'/tools/data/*-specs.txt') as $file) {
    $name = str_replace('-specs.txt', '', basename($file));
    foreach (file($file) ?: [] as $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#') { continue; }
        $p = explode('|', $l);
        if (isset($p[1])) { $label[trim($p[1])] = $name; }
    }
}

$titleOf = [];
foreach (DB::table('questions')->select('title', 'slug')->get() as $q) {
    $titleOf[$q->slug] = $label[trim((string) $q->title)] ?? 'other';
}

$base = rtrim($argv[1] ?? 'http://localhost/darkquora', '/');
foreach (['?feed_seed=7', '?feed_seed=99', '?feed_seed=12345', '?sort=popular'] as $qs) {
    $html = '';
    for ($try = 0; $try < 3 && $html === ''; $try++) {
        $html = (string) @file_get_contents($base.'/'.$qs);
        if ($html === '') { usleep(300000); }
    }
    if ($html === '') { echo $qs, ": fetch failed\n"; continue; }

    preg_match_all('#href="(?:https?://[^"]+)?/([a-z0-9][a-z0-9-]{6,})"#', $html, $m);
    $counts = [];
    $matched = 0;
    foreach (array_unique($m[1]) as $slug) {
        if (! isset($titleOf[$slug])) { continue; }
        $matched++;
        $counts[$titleOf[$slug]] = ($counts[$titleOf[$slug]] ?? 0) + 1;
    }
    arsort($counts);
    printf("%s %s cards=%d %s\n", $base, $qs, $matched, json_encode($counts));
}
