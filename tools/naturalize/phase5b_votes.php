<?php

declare(strict_types=1);

/**
 * PHASE 5b (step 9) — rewrite the like baselines to realistic shapes and empty the
 * adjustment table. Only `historical_*_like_baselines.like_count` is written; native
 * *_likes rows and the adjustment table stay the same tables.
 *
 * answers mean 2.2 (55% zero, tail to 45) · questions mean 1.2 · comments mean 0.4
 *
 * Usage: php tools/naturalize/phase5b_votes.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

/** zero-inflated value: $pZero chance of 0, otherwise NB-ish with the given conditional mean */
$draw = static function (int $seed, float $pZero, float $condMean, int $cap, string $tag) use ($rng): int {
    if ($rng($seed, 'z'.$tag) < $pZero) {
        return 0;
    }
    $u = [$rng($seed, 'a'.$tag), $rng($seed, 'b'.$tag), $rng($seed, 'c'.$tag)];
    $lambda = max(0.05, $condMean * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0));
    $p = exp(-$lambda);
    $cum = $p;
    $k = 0;
    $target = $rng($seed, 'd'.$tag);
    while ($cum < $target && $k < $cap) { $k++; $p *= $lambda / $k; $cum += $p; }

    return min($cap, $k);
};

$say($exec ? 'EXECUTE' : 'DRY');

$specs = [
    ['answers', 'historical_answer_like_baselines', 'answer_id', 'ans', 0.55, 2.2 / 0.45, 45],
    ['questions', 'historical_question_like_baselines', 'question_id', 'qst', 0.50, 1.2 / 0.50, 40],
    ['answer_comments', 'historical_comment_like_baselines', 'comment_id', 'cmt', 0.70, 0.4 / 0.30, 8],
];

$say($exec ? 'EXECUTE' : 'DRY');
foreach ($specs as [$table, $baseline, $fk, $tag, $pZero, $cond, $cap]) {
    $say('- '.$table.': zero '.round($pZero * 100).'% · conditional mean '.round($cond, 2).' · cap '.$cap);
}
$say('- adjustments to delete: '.DB::table('content_like_adjustments')->count());

if (! $exec) {
    $say('');
    $say('DRY RUN — nothing written');
    exit(0);
}

foreach ($specs as [$table, $baseline, $fk, $tag, $pZero, $cond, $cap]) {
    $tmp = 'tmp_bl_'.$tag;
    $total = (int) DB::table($table)->count();
    $have = Schema::hasTable($tmp) ? (int) DB::table($tmp)->count() : 0;

    if ($have !== $total) {
        $say('- '.$table.': staging values ('.$have.'/'.$total.' present) ...');
        DB::statement('DROP TABLE IF EXISTS '.$tmp);
        DB::statement('CREATE TABLE '.$tmp.' (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, v INT NOT NULL) ENGINE=InnoDB');
        DB::table($table)->orderBy('id')->select('id', 'hidden_at')->chunkById(25000, function ($rows) use ($tmp, $draw, $pZero, $cond, $cap, $tag) {
            $out = [];
            foreach ($rows as $r) {
                $out[] = ['id' => (int) $r->id, 'v' => $r->hidden_at !== null ? 0 : $draw((int) $r->id, $pZero, $cond, $cap, $tag)];
            }
            DB::table($tmp)->insert($out);
        }, 'id', 'id');
    } else {
        $say('- '.$table.': values already staged ('.$have.')');
    }

    $maxB = (int) DB::table($baseline)->max('id');
    for ($s = 1; $s <= $maxB + 50000; $s += 50000) {
        DB::update('UPDATE '.$baseline.' b JOIN '.$tmp.' t ON t.id = b.'.$fk.' SET b.like_count = t.v WHERE b.id BETWEEN ? AND ?', [$s, $s + 49999]);
    }

    $sum = (int) DB::table($baseline)->sum('like_count');
    $nonzero = (int) DB::table($baseline)->where('like_count', '>', 0)->count();
    $visSum = (int) DB::selectOne('SELECT COALESCE(SUM(b.like_count),0) s FROM '.$baseline.' b JOIN '.$table.' p ON p.id = b.'.$fk.' WHERE p.hidden_at IS NULL')->s;
    $visN = max(1, (int) DB::table($table)->whereNull('hidden_at')->count());
    $say('- '.$table.': '.number_format($total).' rows · visible mean '.round($visSum / $visN, 2).' · all-row mean '.round($sum / max(1, $total), 2).' · non-zero '.number_format($nonzero).' ('.round(100 * $nonzero / max(1, $total), 1).'%) · max '.(int) DB::table($baseline)->max('like_count'));
    DB::statement('DROP TABLE IF EXISTS '.$tmp);
}
$deleted = DB::table('content_like_adjustments')->delete();
$say('- adjustments deleted: '.number_format($deleted));
$say('EXECUTED');
