<?php

declare(strict_types=1);

/**
 * PHASE 3c (rebuild) — deterministically rebuild comment nesting so:
 *   - every nested row's parent is strictly higher (no chains longer than 2, no cycles)
 *   - L1 : L2 lands near 75:25
 *   - parent is in the same thread, earlier, and (where possible) a different author
 * Chunked / idempotent. Usage: php tools/naturalize/phase3c_rebuild.php [--execute]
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

$say($exec ? 'EXECUTE' : 'DRY');
if (! $exec) {
    $say('- would rebuild nesting: anchors, L1 (~9% of comments), L2 (~3%), depth + ordering');
    exit(0);
}

/* 1 · reset every comment to a root */
$say('- resetting parent_id/depth ...');
DB::statement('UPDATE answer_comments SET parent_id = NULL, depth = 0');

/* 2 · anchor = first comment of every answer (the natural sub-thread opener) */
DB::statement('DROP TABLE IF EXISTS tmp_anchor');
DB::statement('CREATE TABLE tmp_anchor (answer_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, aid BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB AS SELECT answer_id, MIN(id) aid FROM answer_comments GROUP BY answer_id');
$say('- anchors: '.DB::table('tmp_anchor')->count());

/* 3 · L1 = ~9% of comments (never the anchor), parented to the anchor, different author */
DB::statement('DROP TABLE IF EXISTS tmp_l1');
DB::statement(
    'CREATE TABLE tmp_l1 (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, answer_id BIGINT UNSIGNED NOT NULL, KEY (answer_id)) ENGINE=InnoDB AS '
    .'SELECT c.id, c.answer_id FROM answer_comments c JOIN tmp_anchor a ON a.answer_id = c.answer_id JOIN answer_comments an ON an.id = a.aid '
    .'WHERE c.id <> a.aid AND MOD(c.id, 100) < 9 AND (an.user_id IS NULL OR c.user_id IS NULL OR an.user_id <> c.user_id)'
);
$say('- L1 rows: '.DB::table('tmp_l1')->count());

/* 4 · first L1 per answer = the pool that L2 replies to */
DB::statement('DROP TABLE IF EXISTS tmp_l1first');
DB::statement('CREATE TABLE tmp_l1first (answer_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, fid BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB AS SELECT answer_id, MIN(id) fid FROM tmp_l1 GROUP BY answer_id');
$say('- answers with an L1 pool: '.DB::table('tmp_l1first')->count());

/* 5 · L2 = ~3% of comments, parented to the answer\'s first L1, different author */
DB::statement('DROP TABLE IF EXISTS tmp_l2');
DB::statement(
    'CREATE TABLE tmp_l2 (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB AS '
    .'SELECT c.id FROM answer_comments c JOIN tmp_l1first f ON f.answer_id = c.answer_id JOIN answer_comments p ON p.id = f.fid '
    .'WHERE c.id > f.fid AND MOD(c.id, 100) IN (9, 10, 11) AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)'
);
$say('- L2 rows: '.DB::table('tmp_l2')->count());

/* 6 · apply parents + depth */
$say('- applying parents ...');
DB::update('UPDATE answer_comments c JOIN tmp_l1 l ON l.id = c.id JOIN tmp_anchor a ON a.answer_id = c.answer_id SET c.parent_id = a.aid, c.depth = 1');
DB::update('UPDATE answer_comments c JOIN tmp_l2 l ON l.id = c.id JOIN tmp_l1first f ON f.answer_id = c.answer_id SET c.parent_id = f.fid, c.depth = 2');

/* 7 · ordering: L1 after its anchor, then L2 after its L1 parent */
foreach ([1, 2] as $d) {
    $n = DB::update(
        'UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id '
        .'SET c.created_at = GREATEST(c.created_at, LEAST(DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id * 11, 400)) MINUTE), \''.$cap.'\')) '
        .'WHERE c.depth = ? AND c.created_at < p.created_at',
        [$d]
    );
    $say('- re-timed depth '.$d.': '.$n);
}

/* 8 · verify */
foreach (DB::select('SELECT depth, COUNT(*) n FROM answer_comments GROUP BY depth ORDER BY depth') as $r) {
    $say('  shape depth='.$r->depth.' n='.number_format($r->n));
}
$bad = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.created_at < p.created_at')->n;
$mis = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.depth <> p.depth + 1')->n;
$self = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments WHERE parent_id = id')->n;
$same = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.user_id IS NOT NULL AND c.user_id = p.user_id')->n;
$say('- before parent: '.$bad.' · depth mismatch: '.$mis.' · self-parent: '.$self.' · same author: '.$same);

foreach (['tmp_anchor', 'tmp_l1', 'tmp_l1first', 'tmp_l2'] as $t) {
    DB::statement('DROP TABLE IF EXISTS '.$t);
}
