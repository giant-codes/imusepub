<?php

declare(strict_types=1);

/** Probe: coverage for the most recently imported batch (the last 544 questions). */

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

$thr = (int) DB::table('questions')->max('id') - 543;

echo 'questions_total=', DB::table('questions')->count(), PHP_EOL;
echo 'batch_titles_sample=', DB::table('questions')->where('id', '>', $thr)->orderBy('id')->limit(1)->value('title'), PHP_EOL;
echo 'batch_questions=', DB::table('questions')->where('id', '>', $thr)->count(), PHP_EOL;
echo 'batch_questions_with_baseline=', DB::table('questions as q')->join('historical_question_like_baselines as b', 'b.question_id', '=', 'q.id')->where('q.id', '>', $thr)->count(), PHP_EOL;
echo 'batch_answers=', DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')->where('q.id', '>', $thr)->count(), PHP_EOL;
echo 'batch_answers_with_baseline=', DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')->join('historical_answer_like_baselines as b', 'b.answer_id', '=', 'a.id')->where('q.id', '>', $thr)->count(), PHP_EOL;
echo 'batch_replies=', DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->join('questions as q', 'q.id', '=', 'a.question_id')->where('q.id', '>', $thr)->count(), PHP_EOL;
echo 'batch_replies_with_baseline=', DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->join('questions as q', 'q.id', '=', 'a.question_id')->join('historical_comment_like_baselines as b', 'b.comment_id', '=', 'c.id')->where('q.id', '>', $thr)->count(), PHP_EOL;
$d = DB::table('questions')->where('id', '>', $thr)->selectRaw('MIN(historical_source_date) mn, MAX(historical_source_date) mx')->first();
echo 'batch_date_range=', $d->mn, ' .. ', $d->mx, PHP_EOL;
