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

foreach ([8191, 8197, 8237] as $id) {
    echo $id, ' ', DB::table('questions')->where('id', $id)->value('title'), PHP_EOL;
}

$topics = (array) config('quesvi.feed.lead_topics');
echo 'lead_topics: ', implode(',', array_slice(array_keys($topics), 0, 40)), PHP_EOL;

$case = 'CASE lt.slug';
$bindings = [];
foreach ($topics as $slug => $size) {
    $case .= ' WHEN ? THEN '.max(1, (int) $size);
    $bindings[] = $slug;
}
$case .= ' ELSE NULL END';
$rank = '(SELECT MIN('.$case.') FROM question_topics AS lqt JOIN topics AS lt ON lt.id = lqt.topic_id WHERE lqt.question_id = q.id)';
$seed = 1;

$ids = DB::table('questions as q')
    ->whereNull('q.hidden_at')->whereNotNull('q.published_at')
    ->selectRaw('q.id AS id, '.$rank.' AS lead_rank', $bindings)
    ->orderByRaw('lead_rank IS NULL ASC')
    ->orderByDesc('q.hub_priority')
    ->orderByRaw('RAND('.$seed.') * COALESCE(lead_rank, 4000) ASC')
    ->orderBy('q.id')
    ->limit(30)->pluck('id')->all();
echo 'landing seed1 top30 activity count: ', count(array_filter($ids, fn ($i) => $i >= 8168)), PHP_EOL;
echo 'ids: ', implode(',', $ids), PHP_EOL;
