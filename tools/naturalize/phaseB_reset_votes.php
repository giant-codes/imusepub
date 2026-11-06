<?php

declare(strict_types=1);

/**
 * PART B (item 3) — reset the imported rows' like baselines to the corpus draws:
 * answers mean 2.2 with 55% zero, questions mean 1.15. Comment baselines follow the corpus
 * comment draw for surviving comments and are zeroed for hidden ones. Imported rows only.
 *
 * The conditional mean is calibrated by search so the REALISED mean hits the target.
 *
 * Usage: php tools/naturalize/phaseB_reset_votes.php [--execute]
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
$A0 = 155914; $A1 = 156247;
$Q = '7158,7185,7186,7187,7188,7189,7190,7191,7192,7193,7194,7195,7196,7197,7198,7199,7200,7201,7202';

$rng = static fn (int $seed, string $tag): float => ((crc32($tag.$seed) % 1000000) / 1000000.0);
$drawOne = static function (int $seed, float $pZero, float $cond, int $cap, string $tag) use ($rng): int {
    if ($rng($seed, 'z'.$tag) < $pZero) { return 0; }
    $u = [$rng($seed, 'a'.$tag), $rng($seed, 'b'.$tag), $rng($seed, 'c'.$tag)];
    $lambda = max(0.05, $cond * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0));
    $p = exp(-$lambda); $cum = $p; $k = 0; $t = $rng($seed, 'd'.$tag);
    while ($cum < $t && $k < $cap) { $k++; $p *= $lambda / $k; $cum += $p; }
    return min($cap, $k);
};

/** calibrate the conditional mean so the realised mean lands on $target */
$calibrate = static function (array $ids, float $pZero, float $target, int $cap, string $tag) use ($drawOne): array {
    $lo = 0.2; $hi = 60.0; $best = null; $bestErr = PHP_FLOAT_MAX;
    for ($i = 0; $i < 60; $i++) {
        $cond = ($lo + $hi) / 2;
        $vals = array_map(static fn ($id) => $drawOne((int) $id, $pZero, $cond, $cap, $tag), $ids);
        $mean = array_sum($vals) / max(1, count($vals));
        $err = abs($mean - $target);
        if ($err < $bestErr) { $bestErr = $err; $best = [$cond, $vals, $mean]; }
        if ($err / max(0.01, $target) < 0.01) { break; }
        if ($mean < $target) { $lo = $cond; } else { $hi = $cond; }
    }
    return $best;
};

$say($exec ? 'EXECUTE' : 'DRY');
$plan = [
    ['answers', 'historical_answer_like_baselines', 'answer_id', DB::table('answers')->whereBetween('id', [$A0, $A1])->pluck('id')->all(), 0.55, 2.2, 45, 'ans'],
    ['questions', 'historical_question_like_baselines', 'question_id', DB::table('questions')->whereRaw('id IN ('.$Q.')')->pluck('id')->all(), 0.50, 1.15, 40, 'qst'],
];
$results = [];
foreach ($plan as [$t, $bl, $fk, $ids, $pz, $target, $cap, $tag]) {
    [$cond, $vals, $mean] = $calibrate($ids, $pz, $target, $cap, $tag);
    $zeros = count(array_filter($vals, static fn ($v) => $v === 0));
    $results[$t] = [$bl, $fk, $ids, $vals];
    $say(sprintf('  %-10s %4d rows · pZero %.0f%% · cond mean %.2f · realised mean %.3f · zero %.0f%% · max %d',
        $t, count($ids), $pz * 100, $cond, $mean, 100 * $zeros / max(1, count($ids)), max($vals)));
}

if ($exec) {
    foreach ($results as $t => [$bl, $fk, $ids, $vals]) {
        DB::table($bl)->whereIn($fk, $ids)->delete();
        $freeRecords = DB::table('discussion_import_records')
            ->whereNotIn('id', DB::table('historical_answer_like_baselines')->select('answer_import_record_id'))
            ->orderBy('id')->limit(count($ids))->get(['id', 'source_record_key'])->all();
        $say('  '.$t.': free discussion_import_records rows: '.count($freeRecords).' (id + source_record_key are both FK + unique)');
        $ri = 0;
        $rows = [];
        foreach ($ids as $i => $id) {
            $row = [$fk => (int) $id, 'like_count' => $vals[$i]];
            if ($t === 'answers') {
                // these two are NOT NULL with no default, and insertOrIgnore hid that silently
                $row['answer_import_record_id'] = (int) ($freeRecords[$ri]->id ?? 0);
                $row['source_record_key'] = (string) ($freeRecords[$ri]->source_record_key ?? hash('sha256', 'phaseB:'.$id));
                $ri++;
            }
            $rows[] = $row;
        }
        foreach (array_chunk($rows, 2000) as $chunk) { DB::table($bl)->insert($chunk); }
    }
    // comments: draw for the survivors, zero the hidden ones
    $vis = DB::table('answer_comments')->whereBetween('answer_id', [$A0, $A1])->whereNull('hidden_at')->pluck('id')->all();
    DB::table('historical_comment_like_baselines')->whereBetween('comment_id', [4694092, 4704174])->delete();
    $rows = [];
    foreach (DB::table('answer_comments')->whereBetween('answer_id', [$A0, $A1])->orderBy('id')->select('id', 'hidden_at')->get() as $c) {
        $rows[] = ['comment_id' => (int) $c->id, 'like_count' => $c->hidden_at !== null ? 0 : $drawOne((int) $c->id, 0.70, 10.0, 8, 'cmt')];
    }
    foreach (array_chunk($rows, 2000) as $chunk) { DB::table('historical_comment_like_baselines')->insert($chunk); }
    $say('  comment baselines written: '.count($rows).' (visible '.count($vis).' drawn, rest zeroed)');
}
