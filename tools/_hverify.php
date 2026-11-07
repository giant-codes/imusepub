<?php

declare(strict_types=1);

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

$titles = [];
foreach (file($root.'/tools/data/human-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $titles[] = explode('|', $l)[1];
}
$qids = DB::table('questions')->whereIn('title', $titles)->pluck('id')->map(fn ($i): int => (int) $i)->all();

$eff = static function (string $native, string $fk, string $base, string $aj, string $type, int $id): int {
    return (int) DB::table($native)->where($fk, $id)->count()
        + (int) DB::table($base)->where($fk, $id)->sum('like_count')
        + (int) DB::table('content_like_adjustments')->where(['content_type' => $type, 'content_id' => $id])->sum('adjustment');
};

$qMin = PHP_INT_MAX;
$qDates = [];
foreach ($qids as $id) {
    $qMin = min($qMin, $eff('question_likes', 'question_id', 'historical_question_like_baselines', 'adj', 'question', $id));
    $qDates[substr((string) DB::table('questions')->where('id', $id)->value('published_at'), 0, 10)] = true;
}

$aIds = DB::table('answers')->whereIn('question_id', $qids)->pluck('id')->all();
$aMin = PHP_INT_MAX;
$aMax = 0;
foreach ($aIds as $id) {
    $v = $eff('answer_likes', 'answer_id', 'historical_answer_like_baselines', 'adj', 'answer', $id);
    $aMin = min($aMin, $v);
    $aMax = max($aMax, $v);
}

$cIds = DB::table('answer_comments')->whereIn('answer_id', $aIds)->pluck('id')->all();
$cMin = PHP_INT_MAX;
$cMax = 0;
foreach ($cIds as $id) {
    $v = $eff('comment_likes', 'comment_id', 'historical_comment_like_baselines', 'adj', 'comment', $id);
    $cMin = min($cMin, $v);
    $cMax = max($cMax, $v);
}

printf("questions=%d qMin=%d qDates=%s\nanswers=%d aMin=%d aMax=%d\nreplies=%d cMin=%d cMax=%d\n",
    count($qids), $qMin, implode(',', array_keys($qDates)), count($aIds), $aMin, $aMax, count($cIds), $cMin, $cMax);
