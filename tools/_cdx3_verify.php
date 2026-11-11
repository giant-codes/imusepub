<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Support\LikeCount;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$titles = [];
foreach (file(__DIR__.'/data/carding3-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $titles[] = explode('|', $l)[1];
}
$ids = DB::table('questions')->whereIn('title', $titles)->pluck('id')->all();
echo 'cdx3 questions: ', count($ids), PHP_EOL;
if ($ids === []) { exit; }

$qExpr = LikeCount::questionExpr('q');
$q = DB::table('questions as q')->whereIn('q.id', $ids)
    ->selectRaw('MIN('.$qExpr.') lo, MAX('.$qExpr.') hi, SUM(CASE WHEN '.$qExpr.' = 0 THEN 1 ELSE 0 END) zeros,
        SUM(q.slug IS NULL) null_slug, MIN(q.verify_score) vlo, MAX(q.verify_score) vhi,
        COUNT(DISTINCT DATE(q.created_at)) days, MIN(DATE(q.created_at)) day')->first();
echo 'question rendered likes: min=', $q->lo, ' max=', $q->hi, ' zeros=', $q->zeros, PHP_EOL;
echo 'null slugs=', $q->null_slug, ' verify_score ', $q->vlo, '..', $q->vhi, ' dates=', $q->days, ' (', $q->day, ')', PHP_EOL;

$ansIds = DB::table('answers')->whereIn('question_id', $ids)->pluck('id')->all();
echo 'answers: n=', count($ansIds), PHP_EOL;
$ab = DB::table('historical_answer_like_baselines')->whereIn('answer_id', $ansIds)
    ->selectRaw('COUNT(*) n, MIN(like_count) lo, MAX(like_count) hi, SUM(like_count = 0) zeros')->first();
echo 'answer likes (baseline): n=', $ab->n, ' range=', $ab->lo, '..', $ab->hi, ' zeros=', $ab->zeros, PHP_EOL;

$c = DB::table('answer_comments as c')->whereIn('c.answer_id', $ansIds)->count();
echo 'replies: n=', $c, PHP_EOL;
$cb = DB::table('historical_comment_like_baselines as b')->join('answer_comments as c', 'c.id', '=', 'b.comment_id')
    ->whereIn('c.answer_id', $ansIds)
    ->selectRaw('COUNT(*) n, MIN(b.like_count) lo, MAX(b.like_count) hi, SUM(b.like_count = 0) zeros')->first();
echo 'reply likes (baseline): n=', $cb->n, ' range=', $cb->lo, '..', $cb->hi, ' zeros=', $cb->zeros, PHP_EOL;

$hp = DB::table('questions')->whereIn('id', $ids)->selectRaw('hub_priority hp, COUNT(*) n')->groupBy('hub_priority')->pluck('n', 'hp');
echo 'hub_priority: ', json_encode($hp), PHP_EOL;
