<?php

declare(strict_types=1);

/** Read-only probe: like-baseline coverage for the l26 live series vs the archive. */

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

$newDates = ['3 November 2026', '4 November 2026'];
$newQids = DB::table('questions')->whereIn('historical_source_date', $newDates)->pluck('id');

echo 'new_questions=', $newQids->count(), PHP_EOL;

foreach (['historical_question_like_baselines' => 'question_id', 'historical_answer_like_baselines' => 'answer_id', 'historical_comment_like_baselines' => 'comment_id'] as $table => $col) {
    $agg = DB::table($table)->selectRaw("COUNT(*) c, MIN(like_count) mn, MAX(like_count) mx")->first();
    echo $table, ' total=', $agg->c, ' min=', $agg->mn, ' max=', $agg->mx, PHP_EOL;
}

// New answer ids and reply ids.
$newAids = DB::table('answers')->whereIn('question_id', $newQids)->pluck('id');
echo 'new_answers=', $newAids->count(), PHP_EOL;
echo 'new_answers_with_baseline=', DB::table('historical_answer_like_baselines')->whereIn('answer_id', $newAids)->count(), PHP_EOL;

$newCids = DB::table('answer_comments')->whereIn('answer_id', $newAids)->pluck('id');
echo 'new_replies=', $newCids->count(), PHP_EOL;
echo 'new_replies_with_baseline=', DB::table('historical_comment_like_baselines')->whereIn('comment_id', $newCids)->count(), PHP_EOL;

echo 'new_questions_with_baseline=', DB::table('historical_question_like_baselines')->whereIn('question_id', $newQids)->count(), PHP_EOL;

// Complaint shape of a rendered page: answers per new question, replies per answer.
$sample = $newQids->first();
if ($sample) {
    echo 'sample_qid=', $sample, ' answers=', DB::table('answers')->where('question_id', $sample)->count(),
        ' first_answer_replies=', DB::table('answer_comments')->where('answer_id', DB::table('answers')->where('question_id', $sample)->min('id'))->count(), PHP_EOL;
}
