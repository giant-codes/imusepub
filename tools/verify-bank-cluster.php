<?php

declare(strict_types=1);

/** Read-only acceptance checks for the bank cluster. */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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
$ids = DB::table('questions')->whereIn('slug', $slugs)->pluck('id')->all();
$qList = implode(',', array_map('intval', $ids)) ?: '0';
$answerIds = DB::table('answers')->whereIn('question_id', $ids)->pluck('id')->all();
$aList = implode(',', array_map('intval', $answerIds)) ?: '0';
$commentIds = $answerIds === [] ? [] : DB::table('answer_comments')->whereIn('answer_id', $answerIds)->pluck('id')->all();

$check = static function (string $label, bool $ok, string $detail = ''): void {
    printf("%-44s %s %s\n", $label, $ok ? 'PASS' : 'FAIL', $detail);
};
$one = static fn (string $sql) => DB::selectOne($sql)->c ?? 0;

$check('articles present', count($ids) === count($slugs), count($ids).' of '.count($slugs));
$check('every question dated 2026-11-13', DB::table('questions')->whereIn('id', $ids)->where('published_at', 'like', '2026-11-13%')->count() === count($ids));
$corroborated = DB::table('questions')->whereIn('id', $ids)->whereNotNull('verified_at')->count();
$check('corroborated near one in four', $corroborated >= (int) (count($ids) / 5) && $corroborated <= (int) (count($ids) / 3) + 1, (string) $corroborated);

$minAnswers = (int) DB::selectOne('SELECT MIN(c) m FROM (SELECT COUNT(*) c FROM answers WHERE question_id IN ('.$qList.') GROUP BY question_id) x')->m;
$maxAnswers = (int) DB::selectOne('SELECT MAX(c) m FROM (SELECT COUNT(*) c FROM answers WHERE question_id IN ('.$qList.') GROUP BY question_id) x')->m;
$check('answers per question 9-16', $minAnswers >= 9 && $maxAnswers <= 16, $minAnswers.'-'.$maxAnswers);

$minReplies = (int) DB::selectOne('SELECT MIN(c) m FROM (SELECT COUNT(*) c FROM answer_comments WHERE answer_id IN ('.$aList.') GROUP BY answer_id) x')->m;
$check('every answer has a reply', $minReplies >= 1, 'min '.$minReplies);

$minAnsLike = (int) DB::table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->min('like_count');
$maxAnsLike = (int) DB::table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->max('like_count');
$check('answer likes 57-400', $minAnsLike >= 57 && $maxAnsLike <= 400, $minAnsLike.'-'.$maxAnsLike);

$minCmtLike = (int) DB::table('historical_comment_like_baselines')->whereIn('comment_id', $commentIds)->min('like_count');
$maxCmtLike = (int) DB::table('historical_comment_like_baselines')->whereIn('comment_id', $commentIds)->max('like_count');
$check('reply likes 57-200', $minCmtLike >= 57 && $maxCmtLike <= 200, $minCmtLike.'-'.$maxCmtLike);

$qLikes = DB::table('historical_question_like_baselines')->whereIn('question_id', $ids)->pluck('like_count');
$check('question likes 57-900 unique', $qLikes->min() >= 57 && $qLikes->max() <= 900 && $qLikes->unique()->count() === $qLikes->count(), $qLikes->min().'-'.$qLikes->max());


$check('no user answers a question twice', $one('SELECT COUNT(*) c FROM (SELECT question_id, user_id, COUNT(*) n FROM answers WHERE question_id IN ('.$qList.') GROUP BY question_id, user_id HAVING n > 1) x') === 0);

$authorIds = DB::table('questions')->whereIn('id', $ids)->pluck('user_id')->filter()
    ->merge(DB::table('answers')->whereIn('question_id', $ids)->pluck('user_id'))
    ->merge(DB::table('answer_comments')->whereIn('answer_id', $answerIds)->pluck('user_id'))->filter()->unique();
$joined = DB::table('users')->whereIn('id', $authorIds)->pluck('created_at');
$old = $joined->filter(fn ($d) => (string) $d < '2018-01-01')->count();
$new = $joined->filter(fn ($d) => (string) $d >= '2026-11-06' && (string) $d < '2026-11-13')->count();
$total = max(1, $old + $new);
$check('author mix roughly 55/45 old/new', abs($old / $total - 0.55) <= 0.06, sprintf('%d/%d = %d%% old', $old, $new, (int) round(100 * $old / $total)));

$opOld = DB::table('questions as q')->join('users as u', 'u.id', '=', 'q.user_id')->whereIn('q.id', $ids)->where('u.created_at', '<', '2018-01-01')->count();
$check('at least 40% of OPs pre-2018', $opOld >= 0.4 * count($ids), sprintf('%d of %d', $opOld, count($ids)));

$thinTags = $one('SELECT COUNT(*) c FROM (SELECT q.id FROM questions q JOIN question_topics qt ON qt.question_id = q.id WHERE q.id IN ('.$qList.') GROUP BY q.id HAVING COUNT(*) < 2 OR COUNT(*) > 4) x');
$check('every article has 2-4 topics', $thinTags === 0);
$check('every article has a 140-158 meta', DB::table('question_seo')->whereIn('question_id', $ids)->whereRaw('CHAR_LENGTH(meta_description) BETWEEN 140 AND 158')->count() === count($ids));

foreach (['bank-drops', 'bank-takeover', 'business-banking', 'statements'] as $hub) {
    $replyBack = $one('SELECT COUNT(*) c FROM question_topics qt JOIN topics t ON t.id = qt.topic_id WHERE t.slug = '.DB::getPdo()->quote($hub).' AND qt.question_id = (SELECT id FROM questions WHERE slug = '.DB::getPdo()->quote('bank-drops-bank-logs-and-bank-takeover-compared').' LIMIT 1)');
    $check('comparison tagged into /topics/'.$hub, $replyBack === 1);
}

$sitemap = (string) file_get_contents($root.'/public/sitemap-main.xml');
$missing = 0;
foreach (['bank-drops', 'bank-takeover', 'business-banking', 'statements'] as $hub) {
    if (! str_contains($sitemap, '<loc>'.config('app.url').'/topics/'.$hub.'</loc><lastmod>2026-11-13</lastmod>')) {
        $missing++;
    }
}
foreach ($slugs as $slug) {
    if (! str_contains($sitemap, '<loc>'.config('app.url').'/'.$slug.'</loc><lastmod>2026-11-13</lastmod>')) {
        $missing++;
    }
}
$check('sitemap urls with lastmod', $missing === 0, (string) $missing);
