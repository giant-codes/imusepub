<?php

declare(strict_types=1);

/**
 * Re-stamps a batch so parent -> answer -> reply strictly increases in time. The importer gives
 * every row a wall clock derived from its seed, and when a whole thread lands on one calendar
 * day (the last question in a window, with every child clamped to the same date) that clock can
 * wrap and put a child "before" its parent. This sets the question at 06:00 and gives each
 * answer and reply a monotonic time on its own date.
 *
 * Usage: C:/xampp/php/php.exe tools/fix-banking-order.php [min_question_id] [slug_like]
 *
 * On the server: php tools/fix-banking-order.php <first_new_id> '%'
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$min = (int) ($argv[1] ?? 22499);
$like = $argv[2] ?? '%';
if ($like === '') {
    $like = '%';
}

$questions = DB::table('questions')->where('id', '>=', $min)->where('slug', 'like', $like)->orderBy('id')->get(['id', 'created_at']);
$fixed = 0;

foreach ($questions as $q) {
    $qDate = substr((string) $q->created_at, 0, 10);
    $qTime = strtotime($qDate.' 06:00:00');
    DB::table('questions')->where('id', $q->id)->update([
        'created_at' => date('Y-m-d H:i:s', $qTime),
        'published_at' => date('Y-m-d H:i:s', $qTime),
    ]);

    $lastAnswerTime = $qTime;
    foreach (DB::table('answers')->where('question_id', $q->id)->orderBy('id')->pluck('id') as $aid) {
        $aDate = substr((string) DB::table('answers')->where('id', $aid)->value('created_at'), 0, 10);
        $aTime = max(strtotime($aDate.' 07:00:00'), $lastAnswerTime + 300);
        DB::table('answers')->where('id', $aid)->update([
            'created_at' => date('Y-m-d H:i:s', $aTime),
            'published_at' => date('Y-m-d H:i:s', $aTime),
        ]);
        $lastAnswerTime = $aTime;

        $rTime = $aTime;
        foreach (DB::table('answer_comments')->where('answer_id', $aid)->orderBy('id')->pluck('id') as $cid) {
            $cDate = substr((string) DB::table('answer_comments')->where('id', $cid)->value('created_at'), 0, 10);
            $rTime = max(strtotime($cDate.' 07:30:00'), $rTime + 60);
            DB::table('answer_comments')->where('id', $cid)->update(['created_at' => date('Y-m-d H:i:s', $rTime)]);
        }
        $lastAnswerTime = max($lastAnswerTime, $rTime);
        $fixed++;
    }
}

printf("re-stamped %d answer(s) across %d question(s)\n", $fixed, count($questions));
