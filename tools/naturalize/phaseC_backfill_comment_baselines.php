<?php

declare(strict_types=1);

/**
 * PART C — close the last gap: comments that exist locally but have no row in
 * historical_comment_like_baselines. Backfills with the corpus draw (70% zero, cond mean 1.33,
 * cap 8) and 0 for hidden comments, matching how the rest of the table was seeded.
 *
 * Usage: php tools/naturalize/phaseC_backfill_comment_baselines.php [--execute]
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
$draw = static function (int $seed) use ($rng): int {
    if ($rng($seed, 'zcmt') < 0.70) { return 0; }
    $u = [$rng($seed, 'acmt'), $rng($seed, 'bcmt'), $rng($seed, 'ccmt')];
    $lambda = max(0.05, 1.33 * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0));
    $p = exp(-$lambda); $cum = $p; $k = 0; $t = $rng($seed, 'dcmt');
    while ($cum < $t && $k < 8) { $k++; $p *= $lambda / $k; $cum += $p; }
    return min(8, $k);
};

$missing = (int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments x WHERE NOT EXISTS (SELECT 1 FROM historical_comment_like_baselines b WHERE b.comment_id = x.id)')->c;
$say($exec ? 'EXECUTE' : 'DRY');
$say('  comments without a baseline row: '.$missing.' (visible: '.(int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments x WHERE x.hidden_at IS NULL AND NOT EXISTS (SELECT 1 FROM historical_comment_like_baselines b WHERE b.comment_id = x.id)')->c.')');

if ($exec) {
    $written = 0;
    DB::table('answer_comments as x')->whereNotExists(fn ($s) => $s->selectRaw('1')->from('historical_comment_like_baselines as b')->whereColumn('b.comment_id', 'x.id'))
        ->select('x.id', 'x.hidden_at')->orderBy('x.id')->chunkById(5000, function ($rows) use ($draw, &$written): void {
            $out = [];
            foreach ($rows as $r) {
                $out[] = ['comment_id' => (int) $r->id, 'like_count' => $r->hidden_at !== null ? 0 : $draw((int) $r->id)];
            }
            DB::table('historical_comment_like_baselines')->insert($out);
            $written += count($out);
        }, 'x.id', 'id');
    $say('  rows written: '.$written);
    $say('  remaining without a baseline: '.(int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments x WHERE NOT EXISTS (SELECT 1 FROM historical_comment_like_baselines b WHERE b.comment_id = x.id)')->c);
    $say('  baseline rows now: '.(int) DB::table('historical_comment_like_baselines')->count());
}
