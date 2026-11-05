<?php

declare(strict_types=1);

/**
 * PHASE 5b (step 8b) — after the hide pass, a visible comment may still sit under a hidden
 * parent. Walk each one up to its nearest visible ancestor (the "re-parent to the
 * grandparent" rule the brief asks for) and repair depth/ordering.
 *
 * Usage: php tools/naturalize/phase5b_orphans.php [--execute]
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

$vis = [];
foreach (DB::table('answer_comments')->whereNull('hidden_at')->select('id', 'parent_id', 'depth')->cursor() as $c) {
    $vis[(int) $c->id] = [$c->parent_id === null ? null : (int) $c->parent_id, (int) $c->depth];
}
$say('- visible comments: '.number_format(count($vis)));

$fix = [];
$toRoot = 0;
foreach ($vis as $id => [$parent, $depth]) {
    if ($parent === null || isset($vis[$parent])) { continue; }
    $p = $parent;
    $guard = 0;
    while ($p !== null && ! isset($vis[$p]) && $guard++ < 25) { $p = (int) DB::table('answer_comments')->where('id', $p)->value('parent_id') ?: null; }
    $fix[$id] = $p;
    if ($p === null) { $toRoot++; }
}
$say('- visible comments under a hidden parent: '.number_format(count($fix)).' ('.number_format($toRoot).' become roots)');

if (! $exec) {
    $say('');
    $say('DRY RUN — nothing written');
    exit(0);
}

DB::statement('DROP TABLE IF EXISTS tmp_orph');
DB::statement('CREATE TABLE tmp_orph (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, pid BIGINT UNSIGNED NULL) ENGINE=InnoDB');
foreach (array_chunk($fix, 20000, true) as $chunk) {
    $rows = [];
    foreach ($chunk as $id => $p) { $rows[] = ['id' => $id, 'pid' => $p]; }
    DB::table('tmp_orph')->insert($rows);
}
DB::update('UPDATE answer_comments c JOIN tmp_orph o ON o.id = c.id SET c.parent_id = o.pid');
DB::update('UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id SET c.depth = p.depth + 1 WHERE c.hidden_at IS NULL');
DB::update('UPDATE answer_comments SET depth = 0 WHERE hidden_at IS NULL AND parent_id IS NULL AND depth <> 0');
DB::statement('DROP TABLE IF EXISTS tmp_orph');

$bad = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.hidden_at IS NULL AND (p.hidden_at IS NOT NULL OR c.created_at < p.created_at OR c.depth <> p.depth + 1)')->n;
$vis2 = (int) DB::table('answer_comments')->whereNull('hidden_at')->count();
$nested = (int) DB::table('answer_comments')->whereNull('hidden_at')->whereNotNull('parent_id')->count();
$say('- after: visible '.number_format($vis2).' · nested '.number_format($nested).' ('.round(100 * $nested / max(1, $vis2), 1).'%)');
$say('- remaining visible-vs-hidden-parent / ordering / depth problems: '.$bad);
