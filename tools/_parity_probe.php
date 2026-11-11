<?php
declare(strict_types=1);
// Local <-> production data parity probe. Prints one line per metric so the two
// outputs can be diffed directly. Works on Windows (XAMPP) and on the Hostinger box.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$_ENV['APP_CONFIG_CACHE'] = $root.'/bootstrap/cache/config.php';
$_SERVER['APP_CONFIG_CACHE'] = $root.'/bootstrap/cache/config.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tables = ['questions','answers','answer_comments','users','question_likes','answer_likes','comment_likes',
    'historical_question_like_baselines','historical_answer_like_baselines','historical_comment_like_baselines',
    'topics','question_topics','imported_discussion_authors'];

echo 'DB: ', DB::connection()->getDatabaseName(), PHP_EOL;
echo 'HOST: ', gethostname(), PHP_EOL;

foreach ($tables as $t) {
    try {
        printf("%-40s %d\n", $t.':', DB::table($t)->count());
    } catch (\Throwable $e) {
        printf("%-40s MISSING\n", $t.':');
    }
}

// Per-batch counts, resolved through the specs files (fresh + legacy names).
$specFiles = glob(__DIR__.'/data/*-specs.txt') ?: [];
foreach ($specFiles as $sf) {
    $titles = [];
    foreach (file($sf) ?: [] as $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#') { continue; }
        $p = explode('|', $l);
        if (isset($p[1]) && $p[1] !== '') { $titles[] = $p[1]; }
    }
    if ($titles === []) { continue; }
    $n = 0;
    foreach (array_chunk($titles, 400) as $chunk) {
        $n += DB::table('questions')->whereIn('title', $chunk)->count();
    }
    printf("spec %-28s rows=%-5d matched=%d\n", basename($sf), count($titles), $n);
}

$q = DB::table('questions')->selectRaw('MIN(created_at) mn, MAX(created_at) mx')->first();
echo 'questions created_at range: ', $q->mn, ' .. ', $q->mx, PHP_EOL;

$dim = DB::table('questions')->selectRaw('DATE(created_at) d, COUNT(*) n')->groupBy('d')->orderByDesc('n')->limit(12)->get();
foreach ($dim as $r) { printf("  date %s = %d\n", $r->d, $r->n); }
