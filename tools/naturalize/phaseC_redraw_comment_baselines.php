<?php

declare(strict_types=1);

/**
 * PART C — put every comment baseline back on the 5b distribution and stop there.
 *
 * Production's comment baselines are mean 48.0 / 100% non-zero (the old reseed); the naturalised
 * corpus is mean 0.40 with 70% at zero. Comments that arrived after 5b, and the ones this phase
 * backfilled, drifted off that shape, so re-draw every comment from the 5b distribution:
 * visible comments get the draw (conditional mean calibrated so the REALISED mean is 0.40),
 * hidden comments are zero.
 *
 * Usage: php tools/naturalize/phaseC_redraw_comment_baselines.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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
$rng = static fn (int $seed, string $tag): float => ((crc32($tag.$seed) % 1000000) / 1000000.0);
$drawOne = static function (int $seed, float $pZero, float $cond, int $cap) use ($rng): int {
    if ($rng($seed, 'zcmtb') < $pZero) { return 0; }
    $u = [$rng($seed, 'acmtb'), $rng($seed, 'bcmtb'), $rng($seed, 'ccmtb')];
    $lambda = max(0.05, $cond * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0));
    $p = exp(-$lambda); $cum = $p; $k = 0; $t = $rng($seed, 'dcmtb');
    while ($cum < $t && $k < $cap) { $k++; $p *= $lambda / $k; $cum += $p; }
    return min($cap, $k);
};

$visible = DB::table('answer_comments')->whereNull('hidden_at')->orderBy('id')->pluck('id')->map(static fn ($v) => (int) $v)->all();
$say($exec ? 'EXECUTE' : 'DRY');
$say('  visible comments: '.count($visible).' · hidden: '.(int) DB::table('answer_comments')->whereNotNull('hidden_at')->count());

// calibrate BOTH: conditional mean so the realised visible mean is 0.40, and pZero so the
// realised non-zero share matches the 5b draw's ~30%.
$rate = static function (float $pZero, float $cond) use ($visible, $drawOne): array {
    $sum = 0; $nz = 0;
    foreach ($visible as $id) { $v = $drawOne($id, $pZero, $cond, 8); $sum += $v; if ($v > 0) { $nz++; } }
    return [$sum / max(1, count($visible)), 100 * $nz / max(1, count($visible))];
};
$best = null; $bestErr = PHP_FLOAT_MAX;
for ($p = 0.40; $p <= 0.80; $p += 0.01) {
    $lo = 0.2; $hi = 20.0; $cBest = null; $cErr = PHP_FLOAT_MAX;
    for ($i = 0; $i < 40; $i++) {
        $cond = ($lo + $hi) / 2;
        [$mean, $nz] = $rate($p, $cond);
        $err = abs($mean - 0.40);
        if ($err < $cErr) { $cErr = $err; $cBest = [$cond, $mean, $nz]; }
        if ($err < 0.0004) { break; }
        if ($mean < 0.40) { $lo = $cond; } else { $hi = $cond; }
    }
    // prefer the pZero whose realised non-zero share is nearest 30%
    $e = abs($cBest[2] - 30.0) + $cErr * 100;
    if ($e < $bestErr) { $bestErr = $e; $best = [$p, $cBest[0], $cBest[1], $cBest[2]]; }
}
[$pZero, $cond, $realised, $nzPct] = $best;
$say(sprintf('  calibrated pZero %.2f + conditional mean %.4f -> realised visible mean %.4f, non-zero %.1f%% (max 8)', $pZero, $cond, $realised, $nzPct));

if ($exec) {
    // hidden comments to zero
    $z = DB::update('UPDATE historical_comment_like_baselines b JOIN answer_comments c ON c.id = b.comment_id SET b.like_count = 0 WHERE c.hidden_at IS NOT NULL');
    $say('  hidden rows zeroed: '.number_format($z));
    // visible comments re-drawn
    DB::statement('DROP TABLE IF EXISTS tmp_cbl');
    DB::statement('CREATE TABLE tmp_cbl (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, v INT NOT NULL) ENGINE=InnoDB');
    $written = 0;
    foreach (array_chunk($visible, 20000) as $chunk) {
        $rows = [];
        foreach ($chunk as $id) { $rows[] = ['id' => $id, 'v' => $drawOne($id, $pZero, $cond, 8)]; }
        DB::table('tmp_cbl')->insert($rows);
        $written += count($rows);
    }
    DB::update('UPDATE historical_comment_like_baselines b JOIN tmp_cbl t ON t.id = b.comment_id SET b.like_count = t.v');
    DB::statement('DROP TABLE IF EXISTS tmp_cbl');
    $say('  visible rows written: '.number_format($written));
    $m = DB::selectOne('SELECT ROUND(AVG(b.like_count),4) m FROM historical_comment_like_baselines b JOIN answer_comments c ON c.id=b.comment_id WHERE c.hidden_at IS NULL')->m;
    $n = DB::selectOne('SELECT ROUND(AVG(like_count),4) m FROM historical_comment_like_baselines')->m;
    $say('  FINAL visible mean: '.$m.' · all-comment mean: '.$n);
}
