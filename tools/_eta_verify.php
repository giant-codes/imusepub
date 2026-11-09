<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$noVis = DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
    ->whereRaw('NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id = q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL)')->count();
echo 'live threads with NO visible answer: ', $noVis, PHP_EOL;

$under3 = DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
    ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL) < 3')->count();
echo 'live threads with fewer than 3 visible answers: ', $under3, PHP_EOL;

$noBase = DB::table('answers as a')->leftJoin('historical_answer_like_baselines as b', 'b.answer_id', '=', 'a.id')
    ->whereNull('a.hidden_at')->whereNull('b.answer_id')->count();
echo 'visible answers with no like baseline: ', $noBase, PHP_EOL;

$zeroAns = DB::table('historical_answer_like_baselines')->where('like_count', 0)->count();
$rng = DB::table('historical_answer_like_baselines as b')->join('answers as a', 'a.id', '=', 'b.answer_id')
    ->whereNull('a.hidden_at')->selectRaw('MIN(b.like_count) lo, MAX(b.like_count) hi, COUNT(*) n')->first();
echo 'visible answer likes: n=', $rng->n, ' range=', $rng->lo, '..', $rng->hi, ' zero-baselines=', $zeroAns, PHP_EOL;

$noRepBase = DB::table('answer_comments as c')->leftJoin('historical_comment_like_baselines as b', 'b.comment_id', '=', 'c.id')
    ->whereNull('c.hidden_at')->whereNull('b.comment_id')->count();
$crng = DB::table('historical_comment_like_baselines as b')->join('answer_comments as c', 'c.id', '=', 'b.comment_id')
    ->whereNull('c.hidden_at')->selectRaw('MIN(b.like_count) lo, MAX(b.like_count) hi, COUNT(*) n')->first();
echo 'visible replies: n=', $crng->n, ' range=', $crng->lo, '..', $crng->hi, ' no-baseline=', $noRepBase, PHP_EOL;

echo 'threads total=', DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
    ' answers total=', DB::table('answers')->count(), ' visible answers=', DB::table('answers')->whereNull('hidden_at')->count(), PHP_EOL;
