<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$titles = [];
foreach (file($root.'/tools/data/activity-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') continue;
    $titles[] = explode('|', $l)[1];
}

$present = 0; $public = 0; $hidden = 0; $withAnswers = 0; $minA = PHP_INT_MAX; $maxA = 0;
$likeMin = PHP_INT_MAX; $likeMax = 0; $baselineRows = 0; $answerRows = 0;

foreach ($titles as $t) {
    $q = DB::table('questions')->where('title', $t)->first();
    if (! $q) { continue; }
    $present++;
    if (($q->audience ?? '') === 'public') $public++;
    if (! empty($q->hidden_at)) $hidden++;
    $a = DB::table('answers')->where('question_id', $q->id)->get(['id']);
    $n = $a->count();
    if ($n > 0) $withAnswers++;
    $minA = min($minA, $n); $maxA = max($maxA, $n);
    $ids = $a->pluck('id')->all();
    if ($ids) {
        $answerRows += count($ids);
        $bl = DB::table('historical_answer_like_baselines')->whereIn('answer_id', $ids)->get(['like_count']);
        $baselineRows += $bl->count();
        foreach ($bl as $r) { $likeMin = min($likeMin, (int) $r->like_count); $likeMax = max($likeMax, (int) $r->like_count); }
    }
}

printf("questions=%d public=%d hidden=%d withAnswers=%d minAns=%d maxAns=%d answerRows=%d baselines=%d likes=%d..%d\n",
    $present, $public, $hidden, $withAnswers, $minA === PHP_INT_MAX ? 0 : $minA, $maxA, $answerRows, $baselineRows,
    $likeMin === PHP_INT_MAX ? 0 : $likeMin, $likeMax);

$importedAuthors = DB::table('imported_discussion_authors')->count();
$newUsers = DB::table('users')->where('created_at', '>=', now()->subDays(2))->count();
echo 'imported_authors_total=', $importedAuthors, ' users_created_last_2_days=', $newUsers, PHP_EOL;
