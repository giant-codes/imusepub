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
foreach (file($root.'/tools/data/seo-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $titles[] = explode('|', $l)[1];
}
$qids = DB::table('questions')->whereIn('title', $titles)->pluck('id')->map(fn ($i): int => (int) $i)->all();

$eff = static function (string $native, string $fk, string $base, string $type, int $id): int {
    return (int) DB::table($native)->where($fk, $id)->count()
        + (int) DB::table($base)->where($fk, $id)->sum('like_count')
        + (int) DB::table('content_like_adjustments')->where(['content_type' => $type, 'content_id' => $id])->sum('adjustment');
};

$qMin = PHP_INT_MAX; $qMax = 0; $outOfBand = 0; $dMin = '9999'; $dMax = '0000';
foreach ($qids as $id) {
    $v = $eff('question_likes', 'question_id', 'historical_question_like_baselines', 'question', $id);
    $qMin = min($qMin, $v); $qMax = max($qMax, $v);
    if ($v < 284 || $v > 435) { $outOfBand++; }
    $d = substr((string) DB::table('questions')->where('id', $id)->value('published_at'), 0, 10);
    if ($d < $dMin) { $dMin = $d; }
    if ($d > $dMax) { $dMax = $d; }
}
$aIds = DB::table('answers')->whereIn('question_id', $qids)->pluck('id')->all();
$cIds = DB::table('answer_comments')->whereIn('answer_id', $aIds)->pluck('id')->all();
$aMin = PHP_INT_MAX; $cMin = PHP_INT_MAX; $aOut = 0; $cOut = 0;
foreach ($aIds as $id) { $v = $eff('answer_likes', 'answer_id', 'historical_answer_like_baselines', 'answer', (int) $id); $aMin = min($aMin, $v); if ($v < 284 || $v > 435) { $aOut++; } }
foreach ($cIds as $id) { $v = $eff('comment_likes', 'comment_id', 'historical_comment_like_baselines', 'comment', (int) $id); $cMin = min($cMin, $v); if ($v < 284 || $v > 435) { $cOut++; } }

printf("questions=%d dates=%s..%s qMin=%d qMax=%d qOut=%d\nanswers=%d aMin=%d aOut=%d\nreplies=%d cMin=%d cOut=%d\n",
    count($qids), $dMin, $dMax, $qMin, $qMax, $outOfBand, count($aIds), $aMin, $aOut, count($cIds), $cMin, $cOut);
