<?php

declare(strict_types=1);

/** Live/server diagnostics for the iMusePub discussion publish. Run from the release root. */

require __DIR__.'/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo 'app_env='.config('app.env')."\n";
echo 'app_url='.config('app.url')."\n";
echo 'db='.DB::connection()->getDatabaseName()."\n";
echo 'psy='.(class_exists('Psy\\Shell') ? 'yes' : 'no')."\n";

$tables = ['questions', 'answers', 'answer_comments', 'topics', 'question_topics',
    'imported_discussion_authors', 'discussion_import_batches', 'discussion_import_files',
    'discussion_import_batch_files', 'discussion_import_units', 'discussion_import_records',
    'historical_answer_like_baselines', 'historical_comment_like_baselines',
    'historical_question_like_baselines', 'content_like_adjustments'];
foreach ($tables as $table) {
    echo $table.'='.(Schema::hasTable($table) ? 'yes' : 'no')."\n";
}

echo 'questions='.DB::table('questions')->count()."\n";
echo 'max_question_id='.DB::table('questions')->max('id')."\n";
echo 'usa_fullz_titles='.DB::table('questions')->where('title', 'like', '%USA Fullz%')->count()."\n";
echo 'max_import_author_id='.DB::table('imported_discussion_authors')->max('id')."\n";
