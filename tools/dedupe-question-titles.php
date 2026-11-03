<?php
/**
 * Merge duplicate-titled threads.
 *
 * Same title means the same question asked twice (in this corpus the pairs are byte-identical
 * in body and answers). Winner is the higher `rank_score`, so the thread with more engagement
 * keeps the URL. The loser's answers (and therefore their replies) are moved across, then the
 * loser is hidden and given a `question_seo.canonical_url` pointing at the winner, which is
 * what makes `show()` answer a permanent 301 instead of the 410 tombstone it serves for an
 * ordinary hidden thread.
 *
 * Usage: php tools/dedupe-question-titles.php [--apply]
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\RankScore;
use Illuminate\Support\Facades\DB;

$apply = in_array('--apply', $argv, true);

$titles = DB::table('questions')->select('title')
    ->groupBy('title')->havingRaw('COUNT(*) > 1')->orderBy('title')->pluck('title');

echo 'duplicate titles: '.count($titles).PHP_EOL;
if ($titles->isEmpty()) { exit(0); }

$schemaHasCanonical = true;
$columns = array_column(DB::select('SHOW COLUMNS FROM `question_seo`'), 'Field');
$schemaHasCanonical = in_array('canonical_url', $columns, true);

$moved = 0;
$hidden = 0;

foreach ($titles as $title) {
    $rows = DB::table('questions')->where('title', $title)
        ->select('id', 'slug', 'rank_score', 'hidden_at')
        ->orderByDesc('rank_score')->orderByDesc('id')->get();

    $winner = $rows->first();
    echo PHP_EOL.'TITLE: '.$title.PHP_EOL;
    echo '  winner id='.$winner->id.' (rank_score '.$winner->rank_score.')'.PHP_EOL;

    foreach ($rows->skip(1) as $loser) {
        $answers = DB::table('answers')->where('question_id', $loser->id)->count();
        $replies = (int) DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
            ->where('a.question_id', $loser->id)->count();

        echo '  loser  id='.$loser->id.' (rank_score '.$loser->rank_score.')'
            .' -> move answers='.$answers.' replies='.$replies
            .' then hide + 301 to winner'.PHP_EOL;

        if (! $apply) { continue; }

        DB::table('answers')->where('question_id', $loser->id)->update(['question_id' => $winner->id]);

        if ($schemaHasCanonical) {
            $winnerUrl = app(App\Services\ContentAccess::class)->questionUrl(
                DB::table('questions')->where('id', $winner->id)->first()
            );
            $exists = DB::table('question_seo')->where('question_id', $loser->id)->exists();
            if ($exists) {
                DB::table('question_seo')->where('question_id', $loser->id)->update(['canonical_url' => $winnerUrl]);
            } else {
                DB::table('question_seo')->insert(['question_id' => $loser->id, 'canonical_url' => $winnerUrl]);
            }
        }

        DB::table('questions')->where('id', $loser->id)->update(['hidden_at' => now()]);
        RankScore::recompute((int) $winner->id);
        RankScore::recompute((int) $loser->id);

        $moved += $answers;
        $hidden++;
    }

    if ($apply) {
        RankScore::recompute((int) $winner->id);
        $after = DB::table('questions')->where('id', $winner->id)->value('rank_score');
        echo '  winner rank_score now '.$after.PHP_EOL;
    }
}

echo PHP_EOL.($apply ? 'APPLIED' : 'DRY RUN').': answers moved='.$moved.' threads hidden='.$hidden.PHP_EOL;
