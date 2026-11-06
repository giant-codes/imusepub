<?php

declare(strict_types=1);

/**
 * Raise the historical like floor of every answer whose rendered like count is below a
 * threshold, so it lands above a floor (default: below 20 -> over 25).
 *
 * The rendered count is native (answer_likes) + historical baseline + admin adjustment, summed
 * by App\Support\LikeCount. This tool rewrites only historical_answer_like_baselines.like_count,
 * leaving real clicks and admin adjustments untouched; answers with no baseline row (a native
 * answer) get a content_like_adjustments row instead.
 *
 * Deterministic per answer (target = floor+2 .. floor+21 from crc32), so it is idempotent: a
 * rerun sees the answer already above the threshold and skips it.
 *
 * Usage: C:/xampp/php/php.exe tools/raise-low-answer-likes.php [--dry] [--threshold=20] [--floor=25]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$threshold = 20;
$floor = 25;
foreach ($argv as $arg) {
    if (preg_match('/^--threshold=(\d+)$/', $arg, $m)) { $threshold = (int) $m[1]; }
    if (preg_match('/^--floor=(\d+)$/', $arg, $m)) { $floor = (int) $m[1]; }
}
$targetMin = $floor + 2;
$targetMax = $floor + 21;

if (! Schema::hasTable('historical_answer_like_baselines')) {
    fwrite(STDERR, "historical_answer_like_baselines table is missing\n");
    exit(2);
}

// Pre-aggregate every contribution so there is no per-answer query.
$native = DB::table('answer_likes')->selectRaw('answer_id, COUNT(*) AS c')->groupBy('answer_id')->pluck('c', 'answer_id');
$baseline = DB::table('historical_answer_like_baselines')->selectRaw('answer_id, SUM(like_count) AS s')->groupBy('answer_id')->pluck('s', 'answer_id');
$adjust = Schema::hasTable('content_like_adjustments')
    ? DB::table('content_like_adjustments')->where('content_type', 'answer')->selectRaw('content_id, SUM(adjustment) AS s')->groupBy('content_id')->pluck('s', 'content_id')
    : collect();

$scanned = 0;
$below = 0;
$bumpedBaselines = 0;
$bumpedAdjustments = 0;
$byValue = [];      // baseline like_count value => [answer ids]
$needAdjust = [];   // answers with no baseline row => target delta

DB::table('answers')->select('id')->orderBy('id')->chunkById(3000, function ($answers) use (
    &$scanned, &$below, &$bumpedBaselines, &$bumpedAdjustments, &$byValue, &$needAdjust,
    $native, $baseline, $adjust, $threshold, $targetMin, $targetMax
): void {
    foreach ($answers as $answer) {
        $scanned++;
        $id = (int) $answer->id;
        $n = (int) ($native[$id] ?? 0);
        $b = (int) ($baseline[$id] ?? 0);
        $adj = (int) ($adjust[$id] ?? 0);
        if ($n + $b + $adj >= $threshold) {
            continue;
        }
        $below++;
        $target = $targetMin + (crc32('dq-likes|'.$id) % ($targetMax - $targetMin + 1));
        if (isset($baseline[$id])) {
            $value = max(0, $target - $n - $adj);
            $byValue[$value][] = $id;
            $bumpedBaselines++;
        } else {
            $needAdjust[] = ['content_type' => 'answer', 'content_id' => $id, 'adjustment' => max(0, $target - $n - $adj), 'admin_id' => null, 'reason' => 'Low like floor raised above '.$threshold.'.', 'created_at' => now()];
            $bumpedAdjustments++;
        }
    }
});

if (! $dry) {
    foreach ($byValue as $value => $ids) {
        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('historical_answer_like_baselines')->whereIn('answer_id', $chunk)->update(['like_count' => $value]);
        }
    }
    foreach (array_chunk($needAdjust, 500) as $chunk) {
        DB::table('content_like_adjustments')->insert($chunk);
    }
}

printf("%s scanned=%d below_%d=%d baseline_updates=%d adjustment_rows=%d targetRange=%d..%d\n",
    $dry ? 'DRY' : 'DONE', $scanned, $threshold, $below, $bumpedBaselines, $bumpedAdjustments, $targetMin, $targetMax);

if (! $dry) {
    $baseline = DB::table('historical_answer_like_baselines')->selectRaw('answer_id, SUM(like_count) AS s')->groupBy('answer_id')->pluck('s', 'answer_id');
    $adjust = Schema::hasTable('content_like_adjustments')
        ? DB::table('content_like_adjustments')->where('content_type', 'answer')->selectRaw('content_id, SUM(adjustment) AS s')->groupBy('content_id')->pluck('s', 'content_id')
        : collect();
    $min = PHP_INT_MAX;
    $still = 0;
    DB::table('answers')->select('id')->orderBy('id')->chunkById(5000, function ($answers) use (&$min, &$still, $native, $baseline, $adjust, $threshold): void {
        foreach ($answers as $a) {
            $id = (int) $a->id;
            $v = (int) ($native[$id] ?? 0) + (int) ($baseline[$id] ?? 0) + (int) ($adjust[$id] ?? 0);
            $min = min($min, $v);
            if ($v < $threshold) { $still++; }
        }
    });
    printf("post-check min=%d still_below_%d=%d\n", $min === PHP_INT_MAX ? 0 : $min, $threshold, $still);
}
