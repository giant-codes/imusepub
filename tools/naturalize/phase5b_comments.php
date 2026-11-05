<?php

declare(strict_types=1);

/**
 * PHASE 5b (steps 7-8) — thin comments per visible answer, re-parent orphans to the
 * grandparent, then rebuild nesting among VISIBLE comments only (so no visible comment
 * is ever left under a hidden parent).
 *
 * Usage: php tools/naturalize/phase5b_comments.php [--execute]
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
$cap = '2026-11-04 23:59:59';
$say = static function (string $l): void { echo $l, PHP_EOL; };
$rng = static fn (int $seed): float => ((crc32('cb'.$seed) % 100000) / 100000.0);
$nb = static function (int $seed, float $mean, int $cap) use ($rng): int {
    $u = [$rng($seed), $rng($seed * 7 + 1), $rng($seed * 13 + 2)];
    $lambda = max(0.05, $mean * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0) * 3 / 3);
    $p = exp(-$lambda);
    $cum = $p;
    $k = 0;
    $target = $rng($seed * 31 + 3);
    while ($cum < $target && $k < $cap) { $k++; $p *= $lambda / $k; $cum += $p; }

    return min($cap, $k);
};

$say($exec ? 'EXECUTE' : 'DRY');
$visibleAnswers = DB::table('answers')->whereNull('hidden_at')->pluck('id')->map(static fn ($v) => (int) $v)->all();
$visSet = array_fill_keys($visibleAnswers, true);
$say('- visible answers: '.number_format(count($visibleAnswers)));

/* comments on visible answers, grouped */
$byAnswer = [];
$childCount = [];
$parentOf = [];
$onVisible = 0;
foreach (DB::table('answer_comments')->whereNull('hidden_at')->orderBy('id')->select('id', 'answer_id', 'parent_id')->cursor() as $c) {
    $aid = (int) $c->answer_id;
    if (! isset($visSet[$aid])) { continue; }
    $onVisible++;
    $byAnswer[$aid][] = (int) $c->id;
    $parentOf[(int) $c->id] = $c->parent_id === null ? null : (int) $c->parent_id;
    if ($c->parent_id !== null) { $childCount[(int) $c->parent_id] = ($childCount[(int) $c->parent_id] ?? 0) + 1; }
}
$say('- visible comments on visible answers: '.number_format($onVisible));
$say('- answers with comments: '.number_format(count($byAnswer)));

/* ---------------------------------------------------------------- step 7: thin */
$hide = [];
$zeroAnswers = 0;
$keptTotal = 0;
foreach ($byAnswer as $aid => $ids) {
    // 25% of answers get zero; the rest draw NB with mean 8/0.75 so the site-wide mean lands at 8.
    $draw = $rng($aid * 17 + 5);
    $target = $draw < 0.25 ? 0 : $nb($aid, 8.0 / 0.75, 60);
    if ($target === 0) { $zeroAnswers++; }
    $target = min($target, count($ids));
    if ($target > 0) {
        $keep = [$ids[0]];
        $ranked = $ids;
        usort($ranked, static fn ($a, $b) => ($childCount[$b] ?? 0) <=> ($childCount[$a] ?? 0) ?: ($a <=> $b));
        foreach ($ranked as $cid) {
            if (count($keep) >= $target) { break; }
            if (! in_array($cid, $keep, true)) { $keep[] = $cid; }
        }
    } else {
        $keep = [];
    }
    $keepSet = array_fill_keys($keep, true);
    foreach ($ids as $cid) {
        if (! isset($keepSet[$cid])) { $hide[$cid] = 1; }
    }
    $keptTotal += count($keep);
}
$say('- step 7: keeping '.number_format($keptTotal).' comments, hiding '.number_format(count($hide)).' · answers thinned to zero comments: '.number_format($zeroAnswers));

/* ---------------------------------------------------------------- step 7b: re-parent orphans */
$reparent = 0;
foreach ($byAnswer as $aid => $ids) {
    foreach ($ids as $cid) {
        if (isset($hide[$cid])) { continue; }
        $p = $parentOf[$cid];
        $guard = 0;
        while ($p !== null && isset($hide[$p]) && $guard++ < 20) { $p = $parentOf[$p] ?? null; }
        if ($p !== $parentOf[$cid]) { $reparent++; }
    }
}
$say('- step 7b: visible comments that would be re-parented above a hidden parent: '.number_format($reparent));

/* ---------------------------------------------------------------- step 8: rebuild nesting among VISIBLE comments */
$say('');
$say('- step 8: rebuilding nesting among visible comments only ...');
$visIds = [];
foreach (DB::table('answer_comments')->whereNull('hidden_at')->orderBy('id')->select('id', 'answer_id', 'user_id')->cursor() as $c) {
    $visIds[(int) $c->id] = [(int) $c->answer_id, $c->user_id === null ? null : (int) $c->user_id];
}
if ($exec) {
    DB::statement('UPDATE answer_comments SET parent_id = NULL, depth = 0 WHERE hidden_at IS NULL');
    DB::statement('DROP TABLE IF EXISTS tmp_v5');
    DB::statement('CREATE TABLE tmp_v5 (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, answer_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL) ENGINE=InnoDB');
    foreach (array_chunk($visIds, 20000, true) as $chunk) {
        $rows = [];
        foreach ($chunk as $id => $v) { $rows[] = ['id' => $id, 'answer_id' => $v[0], 'user_id' => $v[1]]; }
        DB::table('tmp_v5')->insert($rows);
    }
    DB::statement('CREATE INDEX tmp_v5_answer ON tmp_v5 (answer_id)');
    DB::statement('CREATE INDEX tmp_v5_user ON tmp_v5 (user_id)');

    DB::statement('DROP TABLE IF EXISTS tmp_vanchor');
    DB::statement('CREATE TABLE tmp_vanchor (answer_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, aid BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB AS SELECT answer_id, MIN(id) aid FROM tmp_v5 GROUP BY answer_id');

    DB::statement('DROP TABLE IF EXISTS tmp_vl1');
    DB::statement('CREATE TABLE tmp_vl1 (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, answer_id BIGINT UNSIGNED NOT NULL, KEY k (answer_id)) ENGINE=InnoDB AS '
        .'SELECT c.id, c.answer_id FROM tmp_v5 c JOIN tmp_vanchor a ON a.answer_id = c.answer_id JOIN tmp_v5 an ON an.id = a.aid '
        .'WHERE c.id <> a.aid AND MOD(c.id, 100) < 9 AND (an.user_id IS NULL OR c.user_id IS NULL OR an.user_id <> c.user_id)');

    DB::statement('DROP TABLE IF EXISTS tmp_vl1first');
    DB::statement('CREATE TABLE tmp_vl1first (answer_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, fid BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB AS SELECT answer_id, MIN(id) fid FROM tmp_vl1 GROUP BY answer_id');

    DB::statement('DROP TABLE IF EXISTS tmp_vl2');
    DB::statement('CREATE TABLE tmp_vl2 (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB AS '
        .'SELECT c.id FROM tmp_v5 c JOIN tmp_vl1first f ON f.answer_id = c.answer_id JOIN tmp_v5 p ON p.id = f.fid '
        .'WHERE c.id > f.fid AND MOD(c.id, 100) IN (9, 10, 11) AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)');

    DB::update('UPDATE answer_comments c JOIN tmp_vl1 l ON l.id = c.id JOIN tmp_vanchor a ON a.answer_id = c.answer_id SET c.parent_id = a.aid, c.depth = 1');
    DB::update('UPDATE answer_comments c JOIN tmp_vl2 l ON l.id = c.id JOIN tmp_vl1first f ON f.answer_id = c.answer_id SET c.parent_id = f.fid, c.depth = 2');
    foreach ([1, 2] as $d) {
        DB::update(
            'UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id '
            .'SET c.created_at = GREATEST(c.created_at, LEAST(DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id * 11, 400)) MINUTE), \''.$cap.'\')) '
            .'WHERE c.depth = ? AND c.hidden_at IS NULL AND c.created_at < p.created_at',
            [$d]
        );
    }
    foreach (['tmp_v5', 'tmp_vanchor', 'tmp_vl1', 'tmp_vl1first', 'tmp_vl2'] as $t) {
        DB::statement('DROP TABLE IF EXISTS '.$t);
    }
    $say('  rebuild applied');
}

$say('');
$say($exec ? 'EXECUTE' : 'DRY RUN — nothing written');
if ($exec) {
    foreach (array_chunk(array_keys($hide), 20000) as $chunk) {
        DB::table('answer_comments')->whereIn('id', $chunk)->update(['hidden_at' => now()]);
    }
    $say('hidden comments: '.number_format(count($hide)));
    $bad = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.hidden_at IS NULL AND p.hidden_at IS NOT NULL')->n;
    $before = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.hidden_at IS NULL AND c.created_at < p.created_at')->n;
    $mis = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.hidden_at IS NULL AND c.depth <> p.depth + 1')->n;
    $say('visible comment under a hidden parent: '.$bad.' · visible before its parent: '.$before.' · depth mismatch: '.$mis);
    $vis = (int) DB::table('answer_comments')->whereNull('hidden_at')->count();
    $ans = max(1, (int) DB::table('answers')->whereNull('hidden_at')->count());
    $say('visible comments: '.number_format($vis).' · mean per visible answer: '.round($vis / $ans, 2));
}
