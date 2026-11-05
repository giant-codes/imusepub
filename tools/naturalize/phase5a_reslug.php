<?php

declare(strict_types=1);

/**
 * PHASE 5a (E) — re-derive the 17 slugs whose titles Phase 4b changed, recording the old
 * slug in `question_slug_redirects` so the retired URL 301s instead of 404ing.
 *
 * Dry-run by default; pass --execute to write.
 * Usage: php tools/naturalize/phase5a_reslug.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$exec = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };

/* The 17 threads whose titles Phase 4b stripped. */
$ids = [64, 80, 962, 1008, 1070, 1169, 1436, 6033, 6035, 6042, 7004, 7044, 7216, 7224, 7291, 7303, 7924];

$say($exec ? 'EXECUTE' : 'DRY');
$say(str_repeat('=', 88));

$rows = DB::table('questions')->whereIn('id', $ids)->orderBy('id')->get(['id', 'title', 'slug']);

/* reserve existing slugs so two rewrites cannot land on the same one */
$reserved = [];
foreach (DB::table('questions')->whereNotIn('id', $ids)->pluck('slug') as $s) {
    $reserved[(string) $s] = true;
}
foreach (DB::table('question_slug_redirects')->pluck('slug') as $s) {
    $reserved[(string) $s] = true;
}

$planned = [];
$unchanged = 0;
foreach ($rows as $q) {
    $candidate = Str::slug((string) $q->title);
    if ($candidate === '') {
        $candidate = 'thread-'.$q->id;
    }
    $base = $candidate;
    $n = 2;
    while (isset($reserved[$candidate]) || isset($planned[$candidate])) {
        $candidate = $base.'-'.$n;
        $n++;
    }
    $planned[$candidate] = (int) $q->id;
    if ($candidate === (string) $q->slug) {
        $unchanged++;
    }
    $say('| '.$q->id.' | '.$q->slug.' | -> | '.$candidate.' |');
}
$say('');
$say('planned rewrites: '.count($planned).' · already matching: '.$unchanged);

/* how many old slugs would need a redirect row (skip when old == new) */
$redirects = [];
foreach ($rows as $q) {
    $new = array_search((int) $q->id, $planned, true);
    if ($new !== false && $new !== (string) $q->slug) {
        $redirects[(string) $q->slug] = (int) $q->id;
    }
}
$say('redirect rows to write: '.count($redirects));

/* collision audit against the live slug space */
$clash = array_intersect(array_keys($redirects), DB::table('questions')->pluck('slug')->all());
$say('old slugs that are still a live slug elsewhere (must stay resolvable): '.count($clash));

if (! $exec) {
    $say('');
    $say('DRY RUN — nothing written');
    exit(0);
}

DB::transaction(function () use ($planned, $redirects) {
    foreach ($planned as $slug => $id) {
        DB::table('questions')->where('id', $id)->update(['slug' => $slug]);
    }
    foreach ($redirects as $old => $id) {
        DB::table('question_slug_redirects')->updateOrInsert(['slug' => $old], ['question_id' => $id, 'created_at' => now()]);
    }
});
$say('');
$say('written: '.count($planned).' slugs · '.count($redirects).' redirect rows');
$say('EXECUTED');
