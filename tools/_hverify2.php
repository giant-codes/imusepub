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

$rows = [];
foreach (file($root.'/tools/data/hova-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $f = explode('|', $l);
    $rows[$f[1]] = $f[7] ?? '';
}

$qids = DB::table('questions')->whereIn('title', array_keys($rows))->get(['id', 'title', 'published_at']);

$eff = static function (string $native, string $fk, string $base, string $type, int $id): int {
    return (int) DB::table($native)->where($fk, $id)->count()
        + (int) DB::table($base)->where($fk, $id)->sum('like_count')
        + (int) DB::table('content_like_adjustments')->where(['content_type' => $type, 'content_id' => $id])->sum('adjustment');
};

$badDate = 0;
$qMin = PHP_INT_MAX;
$ids = [];
foreach ($qids as $q) {
    $ids[] = (int) $q->id;
    if (substr((string) $q->published_at, 0, 10) !== $rows[$q->title]) { $badDate++; }
    $qMin = min($qMin, $eff('question_likes', 'question_id', 'historical_question_like_baselines', 'question', (int) $q->id));
}

$aIds = DB::table('answers')->whereIn('question_id', $ids)->pluck('id')->all();
$cIds = DB::table('answer_comments')->whereIn('answer_id', $aIds)->pluck('id')->all();
$aMin = PHP_INT_MAX;
foreach ($aIds as $id) { $aMin = min($aMin, $eff('answer_likes', 'answer_id', 'historical_answer_like_baselines', 'answer', (int) $id)); }
$cMin = PHP_INT_MAX;
foreach ($cIds as $id) { $cMin = min($cMin, $eff('comment_likes', 'comment_id', 'historical_comment_like_baselines', 'comment', (int) $id)); }

printf("questions=%d dateMismatch=%d qMin=%d\nanswers=%d aMin=%d\nreplies=%d cMin=%d\n",
    count($ids), $badDate, $qMin, count($aIds), $aMin, count($cIds), $cMin);
