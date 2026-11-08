<?php

declare(strict_types=1);

/**
 * Give every question that renders below a like floor a historical like baseline inside a target
 * range (default: below 427 -> 427..1037), so no card anywhere on the site shows a bare "0" or a
 * count that looks out of scale with the rest of the archive.
 *
 * Rendered count = native (question_likes) + historical baseline + admin adjustment, per
 * App\Support\LikeCount. Only rows whose rendered count is below the floor are touched, so a
 * question already inside the range keeps its value and a member's real click is never
 * overwritten: the baseline is set to `target - native - adjustment` so the card lands exactly on
 * the target. `--below=1` limits the run to questions that currently render exactly 0.
 *
 * Deterministic per id (crc32), idempotent, memory-safe (chunked reads, batched writes).
 *
 * Usage: php tools/backfill-zero-question-likes.php [--dry] [--min=427] [--max=1037] [--below=427]
 */

require __DIR__.'/../vendor/autoload.php';

use App\Support\LikeCount;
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
$min = 427;
$max = 1037;
foreach ($argv as $arg) {
    if (preg_match('/^--min=(\d+)$/', $arg, $m)) { $min = (int) $m[1]; }
    if (preg_match('/^--max=(\d+)$/', $arg, $m)) { $max = (int) $m[1]; }
}
$below = $min;
foreach ($argv as $arg) {
    if (preg_match('/^--below=(\d+)$/', $arg, $m)) { $below = max(1, (int) $m[1]); }
}
if ($max < $min) { fwrite(STDERR, "--max must be >= --min\n"); exit(2); }
if ($below > $max) { fwrite(STDERR, "--below must be <= --max\n"); exit(2); }
$span = $max - $min + 1;

$expr = 'COALESCE('.LikeCount::questionExpr('q').', 0)';

$scanned = 0;
$zero = 0;
$inserts = [];
$byValue = [];

$flush = static function () use (&$inserts, &$byValue, $dry): void {
    if ($dry) { return; }
    foreach ($byValue as $value => $ids) {
        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('historical_question_like_baselines')->whereIn('question_id', $chunk)->update(['like_count' => $value]);
        }
    }
    if ($inserts !== []) {
        foreach (array_chunk($inserts, 1000) as $chunk) {
            DB::table('historical_question_like_baselines')->insert($chunk);
        }
    }
    $inserts = [];
    $byValue = [];
};

DB::table('questions as q')->select('q.id')->whereRaw($expr.' < '.$below)->orderBy('q.id')->chunkById(1000, function ($rows) use (
    &$scanned, &$zero, &$inserts, &$byValue, &$flush, $expr, $min, $span, $below, $dry
): void {
    $ids = array_map(static fn ($r): int => (int) $r->id, $rows->all());
    $natives = DB::table('question_likes')->whereIn('question_id', $ids)->selectRaw('question_id, COUNT(*) AS c')->groupBy('question_id')->pluck('c', 'question_id');
    $bases = DB::table('historical_question_like_baselines')->whereIn('question_id', $ids)->pluck('like_count', 'question_id');
    $adjusts = DB::table('content_like_adjustments')->where('content_type', 'question')->whereIn('content_id', $ids)->selectRaw('content_id, SUM(adjustment) AS s')->groupBy('content_id')->pluck('s', 'content_id');

    foreach ($ids as $id) {
        $scanned++;
        $native = (int) ($natives[$id] ?? 0);
        $base = (int) ($bases[$id] ?? 0);
        $adjust = (int) ($adjusts[$id] ?? 0);
        if ($native + $base + $adjust >= $below) { continue; }
        $zero++;
        $target = $min + (crc32('dq-qvote|'.$id) % $span);
        if (isset($bases[$id])) {
            $byValue[$target][] = $id;
        } else {
            $inserts[] = ['question_id' => $id, 'like_count' => $target, 'imported_at' => now()];
        }
    }

    $big = false;
    foreach ($byValue as $idsForValue) { if (count($idsForValue) >= 3000) { $big = true; break; } }
    if ($big || count($inserts) >= 1000) { $flush(); }
}, 'q.id', 'id');
$flush();

$after = DB::table('questions as q')->selectRaw('MIN('.$expr.') AS lo, MAX('.$expr.') AS hi, SUM(CASE WHEN '.$expr.' = 0 THEN 1 ELSE 0 END) AS zeros')->first();
printf("%s below=%d range=%d..%d raised=%d scanned=%d | rendered after: min=%s max=%s zeros=%s\n",
    $dry ? 'DRY' : 'DONE', $below, $min, $max, $zero, $scanned, $after->lo ?? 'n/a', $after->hi ?? 'n/a', $after->zeros ?? 'n/a');
