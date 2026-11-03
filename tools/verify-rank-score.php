<?php

use App\Support\RankScore;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

// Three known threads, each with at least one published answer.
$targets = DB::table('answers as a')
    ->join('questions as q', 'q.id', '=', 'a.question_id')
    ->whereNull('a.hidden_at')->whereNull('q.hidden_at')
    ->whereIn('q.id', function ($sub) {
        $sub->select('qt.question_id')->from('question_topics as qt')
            ->join('topics as t', 't.id', '=', 'qt.topic_id')->where('t.slug', 'method');
    })
    ->groupBy('q.id', 'q.title')
    ->orderByDesc(DB::raw('COUNT(*)'))
    ->limit(3)
    ->get(['q.id', 'q.title']);
$picker = DB::table('answers')->whereNull('hidden_at')->orderBy('id');

$score = fn (int $id): int => (int) DB::table('questions')->where('id', $id)->value('rank_score');

foreach ($targets as $q) {
    $answerId = (int) DB::table('answers')->where('question_id', $q->id)->whereNull('hidden_at')->orderBy('id')->value('id');
    $before = $score((int) $q->id);

    // --- create a real reply, then run the same hook the approval path runs ---
    $commentId = (int) DB::table('answer_comments')->insertGetId([
        'answer_id' => $answerId, 'user_id' => null, 'parent_id' => null, 'depth' => 0,
        'body' => 'rank-score fixture', 'created_at' => now(),
    ]);
    RankScore::forComment($commentId);
    $afterInsert = $score((int) $q->id);

    // --- delete it, run the hook again ---
    DB::table('answer_comments')->where('id', $commentId)->delete();
    RankScore::forAnswer($answerId);
    $afterDelete = $score((int) $q->id);

    printf(
        "q%-6d %-46s  before=%-6d afterReply=%-6d (+%d) afterDelete=%-6d  %s\n",
        $q->id,
        mb_substr($q->title, 0, 44),
        $before,
        $afterInsert,
        $afterInsert - $before,
        $afterDelete,
        ($afterInsert === $before + 3 && $afterDelete === $before) ? 'PASS' : 'FAIL',
    );

    DB::table('answer_comments')->where('id', $commentId)->delete();
}

echo "\nfixture rows removed; comment count now ".DB::table('answer_comments')->count()."\n";
