<?php

declare(strict_types=1);

/**
 * Raise the historical like floor of any question, answer or reply whose rendered like count is
 * below a threshold, so it lands above a floor (default: below 20 -> over 25).
 *
 * Rendered count = native (*_likes) + historical baseline + admin adjustment, per App\Support\
 * LikeCount. This tool only rewrites historical_*_like_baselines.like_count; real clicks and
 * admin adjustments are untouched. An owner with no baseline row (a native post) gets one
 * inserted — except answers, whose baseline table has FKs, where a content_like_adjustments row
 * is used instead.
 *
 * Deterministic per id (target = floor+2 .. floor+21 from crc32), so it is idempotent.
 * Memory-safe: owners are read in chunks and writes are batched by target value.
 *
 * Usage: php tools/raise-low-likes.php [--type=question|answer|comment|all] [--dry]
 *        [--threshold=20] [--floor=25]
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
$type = 'all';
foreach ($argv as $arg) {
    if (preg_match('/^--threshold=(\d+)$/', $arg, $m)) { $threshold = (int) $m[1]; }
    if (preg_match('/^--floor=(\d+)$/', $arg, $m)) { $floor = (int) $m[1]; }
    if (preg_match('/^--type=([a-z]+)$/', $arg, $m)) { $type = $m[1]; }
}
$targetMin = $floor + 2;
$targetMax = $floor + 21;

$types = [
    'question' => ['owners' => 'questions', 'fk' => 'question_id', 'native' => 'question_likes', 'baseline' => 'historical_question_like_baselines', 'adjust' => 'question', 'baselineFk' => false],
    'answer' => ['owners' => 'answers', 'fk' => 'answer_id', 'native' => 'answer_likes', 'baseline' => 'historical_answer_like_baselines', 'adjust' => 'answer', 'baselineFk' => true],
    'comment' => ['owners' => 'answer_comments', 'fk' => 'comment_id', 'native' => 'comment_likes', 'baseline' => 'historical_comment_like_baselines', 'adjust' => 'comment', 'baselineFk' => false],
];
if ($type !== 'all') {
    if (! isset($types[$type])) { fwrite(STDERR, "Unknown --type=$type\n"); exit(2); }
    $types = [$type => $types[$type]];
}

$hasAdjust = Schema::hasTable('content_like_adjustments');

foreach ($types as $name => $cfg) {
    $scanned = 0; $below = 0; $upd = 0; $ins = 0;
    $byValue = [];   // baseline like_count => [ids]
    $baseInserts = [];
    $adjInserts = [];

    $flush = function () use (&$byValue, &$baseInserts, &$adjInserts, &$upd, &$ins, $cfg, $dry): void {
        if ($dry) { return; }
        foreach ($byValue as $value => $ids) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                DB::table($cfg['baseline'])->whereIn($cfg['fk'], $chunk)->update(['like_count' => $value]);
            }
        }
        if ($baseInserts !== []) { DB::table($cfg['baseline'])->insert($baseInserts); }
        if ($adjInserts !== [] && $hasAdjust) { DB::table('content_like_adjustments')->insert($adjInserts); }
        $upd += array_sum(array_map('count', $byValue));
        $ins += count($baseInserts) + count($adjInserts);
        $byValue = []; $baseInserts = []; $adjInserts = [];
    };

    DB::table($cfg['owners'])->select('id')->orderBy('id')->chunkById(1000, function ($owners) use (
        &$scanned, &$below, &$byValue, &$baseInserts, &$adjInserts, &$flush, $cfg, $threshold, $targetMin, $targetMax, $hasAdjust, $dry
    ): void {
        $ids = array_map(fn ($o): int => (int) $o->id, $owners->all());
        $natives = DB::table($cfg['native'])->whereIn($cfg['fk'], $ids)->selectRaw($cfg['fk'].', COUNT(*) AS c')->groupBy($cfg['fk'])->pluck('c', $cfg['fk']);
        $bases = DB::table($cfg['baseline'])->whereIn($cfg['fk'], $ids)->pluck('like_count', $cfg['fk']);
        $adjusts = ($hasAdjust)
            ? DB::table('content_like_adjustments')->where('content_type', $cfg['adjust'])->whereIn('content_id', $ids)->selectRaw('content_id, SUM(adjustment) AS s')->groupBy('content_id')->pluck('s', 'content_id')
            : collect();

        foreach ($ids as $id) {
            $scanned++;
            $n = (int) ($natives[$id] ?? 0);
            $b = (int) ($bases[$id] ?? 0);
            $adj = (int) ($adjusts[$id] ?? 0);
            if ($n + $b + $adj >= $threshold) { continue; }
            $below++;
            $target = $targetMin + (crc32('dq-likes|'.$id) % ($targetMax - $targetMin + 1));
            $value = max(0, $target - $n - $adj);
            if (isset($bases[$id])) {
                $byValue[$value][] = $id;
            } elseif ($cfg['baselineFk']) {
                $adjInserts[] = ['content_type' => $cfg['adjust'], 'content_id' => $id, 'adjustment' => $value, 'admin_id' => null, 'reason' => 'Low like floor raised above '.$threshold.'.', 'created_at' => now()];
            } else {
                $baseInserts[] = [$cfg['fk'] => $id, 'like_count' => $value, 'imported_at' => now()];
            }
        }

        $big = false;
        foreach ($byValue as $idsForValue) { if (count($idsForValue) >= 3000) { $big = true; break; } }
        if ($big || count($baseInserts) >= 1000 || count($adjInserts) >= 1000) { $flush(); }
    });
    $flush();

    printf("%-9s scanned=%d below=%d baseline_updates=%d inserts=%d\n", $name, $scanned, $below, $upd, $ins);
}
