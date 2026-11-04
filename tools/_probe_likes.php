<?php

declare(strict_types=1);

/** Read-only probe: like-baseline coverage for the live 2026 series vs the archive. */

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

$dates = ['3 November 2026', '4 November 2026'];

echo 'new_questions=', DB::table('questions')->whereIn('historical_source_date', $dates)->count(), PHP_EOL;
echo 'new_questions_with_baseline=', DB::table('questions as q')
    ->join('historical_question_like_baselines as b', 'b.question_id', '=', 'q.id')
    ->whereIn('q.historical_source_date', $dates)->count(), PHP_EOL;

foreach (['historical_question_like_baselines' => 'question_id', 'historical_answer_like_baselines' => 'answer_id', 'historical_comment_like_baselines' => 'comment_id'] as $table => $col) {
    $agg = DB::table($table)->selectRaw('COUNT(*) c, MIN(like_count) mn, MAX(like_count) mx')->first();
    echo $table, ' total=', $agg->c, ' min=', $agg->mn, ' max=', $agg->mx, PHP_EOL;
}

echo 'new_answers=', DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')
    ->whereIn('q.historical_source_date', $dates)->count(), PHP_EOL;
echo 'new_answers_with_baseline=', DB::table('answers as a')
    ->join('questions as q', 'q.id', '=', 'a.question_id')
    ->join('historical_answer_like_baselines as b', 'b.answer_id', '=', 'a.id')
    ->whereIn('q.historical_source_date', $dates)->count(), PHP_EOL;

echo 'new_replies=', DB::table('answer_comments as c')
    ->join('answers as a', 'a.id', '=', 'c.answer_id')
    ->join('questions as q', 'q.id', '=', 'a.question_id')
    ->whereIn('q.historical_source_date', $dates)->count(), PHP_EOL;
echo 'new_replies_with_baseline=', DB::table('answer_comments as c')
    ->join('answers as a', 'a.id', '=', 'c.answer_id')
    ->join('questions as q', 'q.id', '=', 'a.question_id')
    ->join('historical_comment_like_baselines as b', 'b.comment_id', '=', 'c.id')
    ->whereIn('q.historical_source_date', $dates)->count(), PHP_EOL;
