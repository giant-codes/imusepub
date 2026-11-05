<?php

declare(strict_types=1);

/**
 * PHASE 3d — fan L2 replies out across each answer's own L1s, weighted (not round-robin),
 * keeping the same thread, after the chosen parent, and a different author.
 *
 * Dry-run by default; pass --execute to write.
 * Usage: php tools/naturalize/phase3d_fanin.php [--execute]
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

/* ---- 1. load the L1 pool, grouped by answer, in id order (menu of candidate parents) ---- */
$say($exec ? 'EXECUTE' : 'DRY');
$say('- loading L1 pool ...');
$l1ByAnswer = [];
foreach (DB::table('answer_comments')->where('depth', 1)->orderBy('id')->get(['id', 'answer_id', 'created_at', 'user_id']) as $l) {
    $l1ByAnswer[(int) $l->answer_id][] = [(int) $l->id, (string) $l->created_at, $l->user_id === null ? null : (int) $l->user_id];
}
$l1Total = array_sum(array_map('count', $l1ByAnswer));
$say('- answers with an L1 pool: '.number_format(count($l1ByAnswer)).' · L1 rows: '.number_format($l1Total));

/* ---- 2. walk the L2s and choose a weighted parent ---- */
$say('- selecting parents ...');
$updates = [];
$unchanged = 0;
$noEligible = 0;
$children = [];
$done = 0;
DB::table('answer_comments')->where('depth', 2)->orderBy('id')->select('id', 'answer_id', 'parent_id', 'created_at', 'user_id')->chunk(20000, function ($rows) use (&$updates, &$unchanged, &$noEligible, &$children, &$done, $l1ByAnswer) {
    foreach ($rows as $c) {
        $done++;
        $pool = $l1ByAnswer[(int) $c->answer_id] ?? [];
        $best = null;
        $bestW = -1.0;
        $rank = 0;
        foreach ($pool as [$lid, $lAt, $lUser]) {
            $rank++;
            if ($lAt > $c->created_at || $lid === (int) $c->id) {
                continue;
            }
            if ($lUser !== null && $c->user_id !== null && $lUser === (int) $c->user_id) {
                continue;
            }
            // popularity decays with position (replies cluster on the first few), plus jitter
            $jitter = 0.5 + (crc32($c->id.'-'.$lid) % 1000) / 1000.0;
            $weight = (1.0 / sqrt($rank)) * $jitter;
            if ($weight > $bestW) {
                $bestW = $weight;
                $best = $lid;
            }
        }
        if ($best === null) {
            $noEligible++;
            continue;
        }
        if ($best === (int) $c->parent_id) {
            $unchanged++;
        } else {
            $updates[] = ['id' => (int) $c->id, 'pid' => $best];
        }
        $children[$best] = ($children[$best] ?? 0) + 1;
    }
});
$say('- L2 rows walked: '.number_format($done));
$say('- parent changes: '.number_format(count($updates)).' · already correct: '.number_format($unchanged).' · no eligible L1: '.number_format($noEligible));

$dist = array_values($children);
if ($dist !== []) {
    sort($dist);
    $n = count($dist);
    $say('- children per used L1 — min '.$dist[0].' p50 '.$dist[(int) floor($n / 2)].' p90 '.$dist[(int) floor($n * 0.9)].' max '.$dist[$n - 1].' over '.number_format($n).' parents');
    $say('  (distinct parents used: '.number_format(count($children)).' of '.number_format($l1Total).' -> fan-out, not a single funnel)');
}

if (! $exec) {
    $say('');
    $say('DRY RUN — nothing written');
    exit(0);
}

/* ---- 3. apply in chunks through a temp table ---- */
DB::statement('DROP TABLE IF EXISTS tmp_fanin');
DB::statement('CREATE TABLE tmp_fanin (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, pid BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB');
foreach (array_chunk($updates, 20000) as $chunk) {
    DB::table('tmp_fanin')->insert($chunk);
}
$applied = DB::update('UPDATE answer_comments c JOIN tmp_fanin f ON f.id = c.id SET c.parent_id = f.pid');
$say('- applied rows: '.number_format($applied));
DB::statement('DROP TABLE IF EXISTS tmp_fanin');

/* ---- 4. safety: order + structure invariants ---- */
$b = DB::update('UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id '
    .'SET c.created_at = LEAST(DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id * 11, 400)) MINUTE), \''.$cap.'\') '
    .'WHERE c.depth = 2 AND c.created_at < p.created_at');
$say('- re-timed (were before parent): '.$b);

foreach (DB::select('SELECT depth, COUNT(*) n FROM answer_comments GROUP BY depth ORDER BY depth') as $r) {
    $say('  shape depth='.$r->depth.' n='.number_format($r->n));
}
$bad = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.created_at < p.created_at')->n;
$mis = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.depth <> p.depth + 1')->n;
$same = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.user_id IS NOT NULL AND c.user_id = p.user_id')->n;
$cross = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.answer_id <> p.answer_id')->n;
$selfp = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments WHERE parent_id = id')->n;
$say('- before parent: '.$bad.' · depth mismatch (chains/cycles): '.$mis.' · same author: '.$same.' · cross-thread: '.$cross.' · self-parent: '.$selfp);
$say('EXECUTED');
