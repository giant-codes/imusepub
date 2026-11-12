<?php

declare(strict_types=1);

/** Prints baseline counts + max ids for the current database (used before/after a pack import). */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$scalar = static fn (string $sql): int => (int) (DB::selectOne($sql)->v ?? 0);

$payload = [
    'database' => DB::getDatabaseName(),
    'questions' => $scalar('select count(*) v from questions'),
    'questions_max_id' => $scalar('select coalesce(max(id),0) v from questions'),
    'answers' => $scalar('select count(*) v from answers'),
    'answers_max_id' => $scalar('select coalesce(max(id),0) v from answers'),
    'comments' => $scalar('select count(*) v from answer_comments'),
    'comments_max_id' => $scalar('select coalesce(max(id),0) v from answer_comments'),
    'users' => $scalar('select count(*) v from users'),
    'users_max_id' => $scalar('select coalesce(max(id),0) v from users'),
    'authors' => $scalar('select count(*) v from imported_discussion_authors'),
    'records' => $scalar('select count(*) v from discussion_import_records'),
    'units' => $scalar('select count(*) v from discussion_import_units'),
    'baselines' => $scalar('select count(*) v from historical_question_like_baselines'),
    'topics' => $scalar('select count(*) v from topics'),
];

echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
