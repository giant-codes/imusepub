<?php

declare(strict_types=1);

/**
 * Re-file method-looking posts out of the `tools` topic and into `method`.
 *
 * A post is "method-looking" when its title contains "carding method" (covers the generic
 * "... carding method" threads and the Carding Genie brand methods). For each match it adds
 * the `method` topic and removes the `tools` topic, so tool-only posts (checkers, proxies,
 * OTP bots, software setup) stay in `tools`.
 *
 * Idempotent: a second run moves nothing. Safe: a post keeps any other topics it already has,
 * and always ends up with at least `method`.
 *
 * Usage: C:/xampp/php/php.exe tools/refile-tools-topic.php [--dry]
 */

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

$dry = in_array('--dry', $argv, true);
$from = DB::table('topics')->where('slug', 'tools')->first(['id', 'name']);
$to = DB::table('topics')->where('slug', 'method')->first(['id', 'name']);
if (! $from || ! $to) {
    fwrite(STDERR, "Need both a 'tools' and a 'method' topic\n");
    exit(1);
}

$ids = DB::table('question_topics as qt')
    ->join('questions as q', 'q.id', '=', 'qt.question_id')
    ->where('qt.topic_id', $from->id)
    ->where('q.title', 'like', '%carding method%')
    ->select('qt.question_id')->distinct()->pluck('qt.question_id');

printf("tools=#%d (%s)  method=#%d (%s)\n", $from->id, $from->name, $to->id, $to->name);
printf("%s moving=%d from tools -> method\n", $dry ? 'DRY' : 'DONE', $ids->count());

if (! $dry && $ids->isNotEmpty()) {
    DB::transaction(function () use ($ids, $from, $to): void {
        foreach ($ids->chunk(500) as $chunk) {
            $rows = $chunk->map(static fn ($id): array => ['question_id' => (int) $id, 'topic_id' => $to->id])->all();
            DB::table('question_topics')->insertOrIgnore($rows);
            DB::table('question_topics')->where('topic_id', $from->id)->whereIn('question_id', $chunk->all())->delete();
        }
    });
}

$afterTools = DB::table('question_topics')->where('topic_id', $from->id)->count();
$afterMethod = DB::table('question_topics')->where('topic_id', $to->id)->count();
printf("after: tools=%d method=%d\n", $afterTools, $afterMethod);
