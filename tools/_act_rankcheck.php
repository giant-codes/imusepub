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

foreach ([8168, 100, 6033] as $id) {
    $q = DB::table('questions')->where('id', $id)->first(['id', 'rank_score', 'hub_priority', 'published_at']);
    printf("#%d rank_score=%s hub_priority=%s pub=%s\n", $id, $q->rank_score ?? 'NULL', $q->hub_priority ?? 'NULL', $q->published_at);
}
echo 'questions with rank_score > 5000: ', DB::table('questions')->where('rank_score', '>', 5000)->count(), PHP_EOL;
echo 'max rank_score: ', DB::table('questions')->max('rank_score'), PHP_EOL;

$topicId = DB::table('topics')->where('slug', 'carding')->value('id');
$top = DB::table('questions as q')
    ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
    ->where('qt.topic_id', $topicId)->whereNull('q.hidden_at')->whereNotNull('q.published_at')
    ->orderByDesc('q.hub_priority')->orderByDesc('q.rank_score')->orderByDesc('q.created_at')
    ->limit(20)->pluck('q.id')->all();
echo 'carding hub top20 ids: ', implode(',', $top), PHP_EOL;
$newInTop = array_filter($top, fn ($i) => $i >= 8168);
echo 'activity in carding top20: ', count($newInTop), PHP_EOL;
