<?php

declare(strict_types=1);

/**
 * Removes the bank-cluster threads and their import bookkeeping so a changed unit file can be
 * re-imported from scratch. The importer skips a unit once its slug is recorded, so a content
 * or author change needs this first. Idempotent and scoped to the slugs in the titles map.
 *
 * Usage: C:/xampp/php/php.exe tools/reset-bank-cluster.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$titles = require __DIR__.'/data/bank-cluster-titles.php';
$slugs = array_keys($titles);
$questionIds = DB::table('questions')->whereIn('slug', $slugs)->pluck('id')->all();
if ($questionIds === []) {
    echo "nothing to reset\n";
    exit(0);
}
$qList = implode(',', array_map('intval', $questionIds));

$answerIds = DB::table('answers')->whereIn('question_id', $questionIds)->pluck('id')->all();
$commentIds = $answerIds === [] ? [] : DB::table('answer_comments')->whereIn('answer_id', $answerIds)->pluck('id')->all();
$aList = implode(',', array_map('intval', $answerIds)) ?: '0';
$cList = implode(',', array_map('intval', $commentIds)) ?: '0';

DB::table('historical_comment_like_baselines')->whereIn('comment_id', $commentIds)->delete();
DB::table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->delete();
DB::table('historical_question_like_baselines')->whereIn('question_id', $questionIds)->delete();
DB::table('question_seo')->whereIn('question_id', $questionIds)->delete();
DB::table('question_topics')->whereIn('question_id', $questionIds)->delete();
DB::table('discussion_import_records')->where('record_type', 'question')->whereIn('target_id', $questionIds)->delete();
if ($answerIds !== []) {
    DB::table('discussion_import_records')->where('record_type', 'answer')->whereIn('target_id', $answerIds)->delete();
}
if ($commentIds !== []) {
    DB::table('discussion_import_records')->where('record_type', 'reply')->whereIn('target_id', $commentIds)->delete();
}
foreach ($slugs as $slug) {
    DB::table('discussion_import_units')->where('source_unit_key', hash('sha256', 'darkquora-slug|'.Str::slug($slug)))->delete();
}
DB::table('answer_comments')->whereIn('answer_id', $answerIds)->delete();
DB::table('answers')->whereIn('question_id', $questionIds)->delete();
DB::table('questions')->whereIn('id', $questionIds)->delete();

printf("reset: questions=%d answers=%d replies=%d\n", count($questionIds), count($answerIds), count($commentIds));
