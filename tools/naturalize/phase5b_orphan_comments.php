<?php

declare(strict_types=1);

/**
 * PHASE 5b (step 7c) — hide comments that belong to a hidden answer. Step 7 only walked
 * comments on answers that were still visible, so comments on the hidden-answer cohort were
 * left visible and inflated the visible mean.
 *
 * Usage: php tools/naturalize/phase5b_orphan_comments.php [--execute]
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

$n = (int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments c JOIN answers a ON a.id = c.answer_id WHERE c.hidden_at IS NULL AND a.hidden_at IS NOT NULL')->c;
$say('- visible comments on a hidden answer: '.number_format($n));

if (! $exec) {
    $say('');
    $say('DRY RUN — nothing written');
    exit(0);
}

$max = (int) DB::table('answer_comments')->max('id');
$done = 0;
for ($s = 1; $s <= $max; $s += 20000) {
    $n = DB::update(
        'UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id '
        .'SET c.hidden_at = NOW() '
        .'WHERE c.id BETWEEN ? AND ? AND c.hidden_at IS NULL AND a.hidden_at IS NOT NULL',
        [$s, $s + 19999]
    );
    $done += $n;
    if ($s % 400000 === 1) { $say('  ..'.$s.' hidden so far '.number_format($done)); }
}
$say('- hidden: '.number_format($done));

$vis = (int) DB::table('answer_comments')->whereNull('hidden_at')->count();
$ans = max(1, (int) DB::table('answers')->whereNull('hidden_at')->count());
$say('- visible comments now: '.number_format($vis).' · mean per visible answer: '.round($vis / $ans, 2));
$orphan = (int) DB::selectOne('SELECT COUNT(*) n FROM answer_comments c JOIN answer_comments p ON p.id = c.parent_id WHERE c.hidden_at IS NULL AND p.hidden_at IS NOT NULL')->n;
$say('- visible comment under a hidden parent: '.number_format($orphan));
