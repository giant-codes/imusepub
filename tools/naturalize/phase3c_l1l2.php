<?php

declare(strict_types=1);

/**
 * PHASE 3c — rebalance nesting from L2 to L1 so L1:L2 lands near 75:25.
 * Chunked, resumable (progress markers), same thread, after parent, different author.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase3c_l1l2.php [--execute]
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

$execute = in_array('--execute', $argv, true);
$cap = '2026-11-04 23:59:59';
$say = static function (string $l): void { echo $l, PHP_EOL; };

$l1 = (int) DB::table('answer_comments')->where('depth', 1)->count();
$l2 = (int) DB::table('answer_comments')->where('depth', 2)->count();
$target = (int) round(0.25 * ($l1 + $l2));
$need = max(0, $l2 - $target);

/* how many L2 rows are actually eligible (parent is a root comment, different author) */
$eligible = (int) DB::selectOne(
    'SELECT COUNT(*) c FROM answer_comments c '
    .'JOIN tmp_ans_bounds b ON b.answer_id = c.answer_id '
    .'JOIN answer_comments p ON p.id = b.p1 '
    .'WHERE c.depth = 2 AND p.depth = 0 AND c.id <> p.id '
    .'  AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)'
)->c;
$pct = $eligible > 0 ? min(95, (int) ceil(100 * $need / $eligible)) : 0;

$say($execute ? 'EXECUTE' : 'DRY');
$say('- nesting now L1='.number_format($l1).' L2='.number_format($l2).'  target L2='.number_format($target).'  to move: '.number_format($need));
$say('- eligible L2 rows: '.number_format($eligible).'  -> using selection threshold '.$pct.'%');

if (! Schema::hasTable('tmp_ans_bounds')) {
    $say('- tmp_ans_bounds missing; rebuilding is required before this step');
}
$progFile = $root.'/reports/naturalize/.phase3b-progress.json';
$prog = is_file($progFile) ? (json_decode((string) file_get_contents($progFile), true) ?: []) : [];
$mark = static function (string $key) use ($progFile, &$prog): void {
    $prog[$key] = 1;
    file_put_contents($progFile, json_encode($prog));
};

$max = (int) DB::table('answer_comments')->max('id');
$moved = 0;
if ($execute) {
    for ($s = 1; $s <= $max; $s += 100000) {
        $key = 'l2to1'.$s;
        if (isset($prog[$key])) {
            continue;
        }
        $n = DB::update(
            'UPDATE answer_comments c '
            .'JOIN tmp_ans_bounds b ON b.answer_id = c.answer_id '
            .'JOIN answer_comments p ON p.id = b.p1 '
            .'SET c.parent_id = p.id, c.depth = 1, '
            .'    c.created_at = LEAST(DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id * 13, 400)) MINUTE), \''.$cap.'\') '
            .'WHERE c.id BETWEEN ? AND ? AND c.depth = 2 AND p.depth = 0 AND MOD(c.id * 7, 100) < '.$pct.' AND c.id <> p.id '
            .'  AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)',
            [$s, $s + 99999]
        );
        $moved += $n;
        $mark($key);
    }
}
$say('- rows moved L2 -> L1: '.number_format($moved));

/* converge: repair mislabelled depth AND ordering together until stable.
   Some rows ended up with child.depth <= parent.depth, which no single depth-ordered pass can fix. */
if ($execute) {
    for ($it = 1; $it <= 6; $it++) {
        $key = 'conv'.$it;
        if (isset($prog[$key])) {
            continue;
        }
        $affected = 0;
        for ($s = 1; $s <= $max; $s += 100000) {
            $affected += DB::update(
                'UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id '
                .'SET c.depth = p.depth + 1, '
                .'    c.created_at = GREATEST(c.created_at, LEAST(DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id * 11, 400)) MINUTE), \''.$cap.'\')) '
                .'WHERE c.id BETWEEN ? AND ? AND (c.depth <> p.depth + 1 OR c.created_at < p.created_at)',
                [$s, $s + 99999]
            );
        }
        $say('  converge pass '.$it.': '.number_format($affected).' rows');
        $mark($key);
        if ($affected === 0) {
            break;
        }
    }
}
$l1 = (int) DB::table('answer_comments')->where('depth', 1)->count();
$l2 = (int) DB::table('answer_comments')->where('depth', 2)->count();
$say('- nesting now L1='.number_format($l1).' L2='.number_format($l2).'  ratio L1:L2 = '.round(100 * $l1 / max(1, $l1 + $l2)).':'.round(100 * $l2 / max(1, $l1 + $l2)));

$bad = (int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.created_at < p.created_at')->c;
$say('- nested rows now before their parent: '.$bad);
$sameAuthor = (int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.user_id IS NOT NULL AND c.user_id = p.user_id')->c;
$say('- nested rows whose parent is the same author: '.$sameAuthor);
