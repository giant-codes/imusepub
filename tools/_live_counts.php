<?php

declare(strict_types=1);

/** Live parity + scale probe for the answer top-up. Run from the release root. */

require __DIR__.'/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo 'live_answers='.DB::table('answers')->count()."\n";
echo 'max_answer_id='.DB::table('answers')->max('id')."\n";
echo 'max_comment_id='.DB::table('answer_comments')->max('id')."\n";
echo 'authors='.DB::table('imported_discussion_authors')->where('source_scope_hash', hash('sha256', 'darknet-discussions'))->count()."\n";
$r = DB::select('SELECT COUNT(*) c FROM (SELECT q.id, (SELECT COUNT(*) FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL) vis FROM questions q WHERE q.published_at IS NOT NULL AND q.hidden_at IS NULL) t WHERE vis<5');
echo 'under5='.$r[0]->c."\n";
echo 'missing_answer_likes='.DB::table('answers as a')->leftJoin('historical_answer_like_baselines as b', 'b.answer_id', '=', 'a.id')->whereNull('b.answer_id')->count()."\n";
