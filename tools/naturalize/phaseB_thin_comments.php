<?php

declare(strict_types=1);

/**
 * PART B (item 2) — thin the comments under the 334 imported answers to the corpus distribution
 * (NB mean 8, 26% of answers left with zero, cap 60), then re-nest what survives. Imported rows
 * only; the rest of the corpus is untouched.
 *
 * Usage: php tools/naturalize/phaseB_thin_comments.php [--execute]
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

$rng = static fn (int $seed, string $tag): float => ((crc32($tag.$seed) % 1000000) / 1000000.0);
$nb = static function (int $seed, float $pZero, float $cond, int $cap, string $tag) use ($rng): int {
    if ($rng($seed, 'z'.$tag) < $pZero) { return 0; }
    $u = [$rng($seed, 'a'.$tag), $rng($seed, 'b'.$tag), $rng($seed, 'c'.$tag)];
    $lambda = max(0.05, $cond * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0));
    $p = exp(-$lambda); $cum = $p; $k = 0; $t = $rng($seed, 'd'.$tag);
    while ($cum < $t && $k < $cap) { $k++; $p *= $lambda / $k; $cum += $p; }
    return min($cap, $k);
};

$before = (int) DB::table('answer_comments')->whereBetween('answer_id', [$A0, $A1])->whereNull('hidden_at')->count();
$say($exec ? 'EXECUTE' : 'DRY');
$say('  imported answers: '.(int) DB::table('answers')->whereBetween('id', [$A0, $A1])->count()
    .' · visible comments on them: '.$before.' (mean '.round($before / 334, 2).')');

// children counts, so a parent that already has replies is kept in preference
$childCount = [];
foreach (DB::table('answer_comments')->whereBetween('answer_id', [$A0, $A1])->whereNull('hidden_at')->whereNotNull('parent_id')->pluck('parent_id') as $p) {
    $childCount[(int) $p] = ($childCount[(int) $p] ?? 0) + 1;
}

$hide = [];
$kept = 0;
$zeroAnswers = 0;
foreach (DB::table('answers')->whereBetween('id', [$A0, $A1])->orderBy('id')->pluck('id') as $aid) {
    $aid = (int) $aid;
    $ids = DB::table('answer_comments')->where('answer_id', $aid)->whereNull('hidden_at')->orderBy('id')->pluck('id')->map(static fn ($v) => (int) $v)->all();
    if ($ids === []) { continue; }
    // 26% of answers left with zero, conditional mean tuned so the realised mean lands on 8.0
    $target = min($nb($aid, 0.23, 10.85, 60, 'c'), count($ids));
    if ($target === 0) { $zeroAnswers++; }
    $keep = $target > 0 ? [$ids[0]] : [];
    $ranked = $ids;
    usort($ranked, static fn ($a, $b) => ($childCount[$b] ?? 0) <=> ($childCount[$a] ?? 0) ?: ($a <=> $b));
    foreach ($ranked as $cid) {
        if (count($keep) >= $target) { break; }
        if (! in_array($cid, $keep, true)) { $keep[] = $cid; }
    }
    $keepSet = array_fill_keys($keep, true);
    foreach ($ids as $cid) { if (! isset($keepSet[$cid])) { $hide[$cid] = 1; } }
    $kept += count($keep);
}
$say('  would keep '.$kept.' · hide '.count($hide).' · answers left with zero comments: '.$zeroAnswers);

if ($exec) {
    foreach (array_chunk(array_keys($hide), 2000) as $chunk) {
        DB::table('answer_comments')->whereIn('id', $chunk)->update(['hidden_at' => now()]);
    }
    // re-nest what survives: anchor = first visible comment of the answer, L1 ~9%, L2 ~3%
    DB::statement('UPDATE answer_comments SET parent_id = NULL, depth = 0 WHERE answer_id BETWEEN '.$A0.' AND '.$A1.' AND hidden_at IS NULL');
    DB::statement('DROP TABLE IF EXISTS b2_anchor');
    DB::statement('CREATE TABLE b2_anchor (answer_id BIGINT UNSIGNED PRIMARY KEY, aid BIGINT UNSIGNED) ENGINE=InnoDB AS SELECT answer_id, MIN(id) aid FROM answer_comments WHERE answer_id BETWEEN '.$A0.' AND '.$A1.' AND hidden_at IS NULL GROUP BY answer_id');
    DB::statement('UPDATE answer_comments c JOIN b2_anchor a ON a.answer_id = c.answer_id JOIN answer_comments an ON an.id = a.aid SET c.parent_id = a.aid, c.depth = 1 WHERE c.answer_id BETWEEN '.$A0.' AND '.$A1.' AND c.hidden_at IS NULL AND MOD(c.id,100) < 9 AND c.id <> a.aid AND (an.user_id IS NULL OR c.user_id IS NULL OR an.user_id <> c.user_id)');
    DB::statement('DROP TABLE IF EXISTS b2_l1');
    DB::statement('CREATE TABLE b2_l1 (answer_id BIGINT UNSIGNED PRIMARY KEY, fid BIGINT UNSIGNED) ENGINE=InnoDB AS SELECT answer_id, MIN(id) fid FROM answer_comments WHERE answer_id BETWEEN '.$A0.' AND '.$A1.' AND hidden_at IS NULL AND depth = 1 GROUP BY answer_id');
    DB::statement('UPDATE answer_comments c JOIN b2_l1 f ON f.answer_id = c.answer_id JOIN answer_comments p ON p.id = f.fid SET c.parent_id = f.fid, c.depth = 2 WHERE c.answer_id BETWEEN '.$A0.' AND '.$A1.' AND c.hidden_at IS NULL AND c.depth = 0 AND MOD(c.id,100) IN (9,10,11) AND c.id > f.fid AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)');
    DB::statement('UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id SET c.created_at = GREATEST(c.created_at, DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id,400)) MINUTE)) WHERE c.answer_id BETWEEN '.$A0.' AND '.$A1.' AND c.hidden_at IS NULL AND c.created_at < p.created_at');
    DB::statement('UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id SET c.created_at = GREATEST(c.created_at, DATE_ADD(a.created_at, INTERVAL (20 + MOD(c.id,400)) MINUTE)) WHERE c.answer_id BETWEEN '.$A0.' AND '.$A1.' AND c.hidden_at IS NULL AND c.parent_id IS NULL AND c.created_at <= a.created_at');
    DB::statement('DROP TABLE IF EXISTS b2_anchor');
    DB::statement('DROP TABLE IF EXISTS b2_l1');
    $after = (int) DB::table('answer_comments')->whereBetween('answer_id', [$A0, $A1])->whereNull('hidden_at')->count();
    foreach (DB::select('SELECT depth, COUNT(*) n FROM answer_comments WHERE answer_id BETWEEN '.$A0.' AND '.$A1.' AND hidden_at IS NULL GROUP BY depth ORDER BY depth') as $r) {
        $say('  surviving comment depth '.$r->depth.': '.$r->n);
    }
    $say('  visible comments on imported answers now: '.$after.' (mean '.round($after / 334, 2).')');
    $say('  imported answers with zero comments: '.(int) DB::selectOne('SELECT COUNT(*) c FROM answers a WHERE a.id BETWEEN '.$A0.' AND '.$A1.' AND NOT EXISTS (SELECT 1 FROM answer_comments x WHERE x.answer_id=a.id AND x.hidden_at IS NULL)')->c);
    $say('  visible comment under a hidden parent: '.(int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments x JOIN answer_comments p ON p.id = x.parent_id WHERE x.answer_id BETWEEN '.$A0.' AND '.$A1.' AND x.hidden_at IS NULL AND p.hidden_at IS NOT NULL')->c);
}

