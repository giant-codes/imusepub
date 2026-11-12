<?php

declare(strict_types=1);

/**
 * Post-import verification for the crypto pack: DB totals for the imported scope plus a
 * real HTTP read-through of the local site. Prints PASS/FAIL per check.
 */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

const SCOPE = 'darkquora-crypto-pack-v1';
$baseArg = getenv('PACK_BASE_URL') ?: (isset($argv[1]) && str_starts_with((string) $argv[1], 'http') ? (string) $argv[1] : 'http://localhost/darkquora');
define('BASE', rtrim($baseArg, '/'));

$scopeHash = hash('sha256', SCOPE);
$authorIds = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->pluck('id')->all();
$questionIds = $authorIds
    ? DB::table('questions')->whereIn('imported_author_id', $authorIds)->pluck('id')->all()
    : [];

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    $ok ? $pass++ : $fail++;
    printf("%-46s %s %s\n", $label, $ok ? 'PASS' : 'FAIL', $detail);
};

$get = static function (string $url): array {
    $ctx = stream_context_create(['http' => ['timeout' => 90, 'ignore_errors' => true]]);
    $body = (string) @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('# (\d{3}) #', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    if ($status === 0) {
        [$status, $body] = [0, (string) @file_get_contents($url, false, $ctx)];
    }

    return [$status, $body];
};

echo "== database\n";
$check('questions imported (expect 2000)', count($questionIds) === 2000, 'got '.count($questionIds));
$answers = $questionIds ? DB::table('answers')->whereIn('question_id', $questionIds)->count() : 0;
$comments = $questionIds
    ? DB::table('answer_comments')->join('answers', 'answers.id', '=', 'answer_comments.answer_id')->whereIn('answers.question_id', $questionIds)->count()
    : 0;
$check('answers present', $answers > 15000, "got {$answers}");
$check('replies present', $comments > 15000, "got {$comments}");
$baselines = DB::table('historical_question_like_baselines')->whereIn('question_id', $questionIds)->count();
$check('question like baselines', $baselines === 2000, "got {$baselines}");
$answerBaselines = $questionIds
    ? DB::table('historical_answer_like_baselines')->join('answers', 'answers.id', '=', 'historical_answer_like_baselines.answer_id')->whereIn('answers.question_id', $questionIds)->count()
    : 0;
$check('answer like baselines', $answerBaselines === $answers, "got {$answerBaselines}");
$commentBaselines = $questionIds
    ? DB::table('historical_comment_like_baselines')->join('answer_comments', 'answer_comments.id', '=', 'historical_comment_like_baselines.comment_id')->join('answers', 'answers.id', '=', 'answer_comments.answer_id')->whereIn('answers.question_id', $questionIds)->count()
    : 0;
$check('reply like baselines', $commentBaselines === $comments, "got {$commentBaselines}");
$units = DB::table('discussion_import_units')->whereIn('question_id', $questionIds)->count();
$check('provenance units', $units === 2000, "got {$units}");
$check('topic links', DB::table('question_topics')->whereIn('question_id', $questionIds)->count() > 3000);
$check('published + public', DB::table('questions')->whereIn('id', $questionIds)->where('audience', 'public')->whereNull('hidden_at')->whereNotNull('published_at')->count() === 2000);
$check('rank_score recomputed', DB::table('questions')->whereIn('id', $questionIds)->where('rank_score', '>', 0)->count() === 2000);
$check('confirmations seeded', DB::table('question_verifications')->whereIn('question_id', $questionIds)->count() > 1000);
$check('distinct authors (2000 threads)', DB::table('questions')->whereIn('id', $questionIds)->distinct()->count('user_id') > 1500);

echo "\n== http\n";
[$status, $body] = $get(BASE.'/');
$check('home page loads', $status === 200, "http {$status}");
$check('home shows crypto threads', substr_count($body, 'topics/crypto') > 8, substr_count($body, 'topics/crypto').' crypto cards');

[$status, $body] = $get(BASE.'/?sort=new');
$check('new feed loads', $status === 200, "http {$status}");
$check('new feed surfaces pack threads', substr_count($body, 'topics/crypto') > 3, substr_count($body, 'topics/crypto').' chips');

[$status, $body] = $get(BASE.'/can-police-actually-trace-stolen-bitcoin-to-a-person');
$check('flagship thread loads', $status === 200, "http {$status}");
$check('thread renders answers', substr_count($body, 'q-answer-stream-item') > 3, substr_count($body, 'q-answer-stream-item').' answers');
$check('answer like buttons render', substr_count($body, 'like-action') > 3, substr_count($body, 'like-action').' like controls');
$check('like counts are non-zero', preg_match_all('/q-like-action[^>]*>\s*<i[^>]*><\/i><span>(\d+)<\/span>/s', $body, $m) > 3 && max(array_map('intval', $m[1])) > 0, 'max shown '.max(array_map('intval', $m[1] ?: [0])));
$answerId = (int) DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
    ->whereIn('a.question_id', $questionIds)->value('c.answer_id');
[$cs, $cbody] = $get(BASE.'/answers/'.$answerId.'/comments?fragment=1');
$check('replies render on the answer', $cs === 200 && substr_count($cbody, 'q-thread-comment') > 0, 'http '.$cs.' '.substr_count($cbody, 'q-thread-comment').' replies');

[$status, $body] = $get(BASE.'/topics/crypto');
$check('topic hub loads', $status === 200, "http {$status}");
$check('topic hub lists threads', substr_count($body, 'q-title') > 5, substr_count($body, 'q-title').' titles');

[$status, $body] = $get(BASE.'/search?q='.rawurlencode('crypto scam'));
$check('search works', $status === 200 && substr_count($body, 'q-title') > 3, "http {$status}");

[$status, $body] = $get(BASE.'/what-is-a-bogus-card');
$check('pre-existing archive intact', $status === 200, "http {$status}");

$handle = DB::table('users')->where('signup_source', 'imported')->where('id', '>', 10394)->orderBy('id')->value('username');
[$status, $body] = $get(BASE.'/user/'.$handle);
$check('imported author profile loads', $status === 200, '@'.$handle." http {$status}");
$check('profile shows country flag', str_contains($body, 'country-flag'), '');
$check('profile shows a join date', (bool) preg_match('/Joined [A-Za-z0-9]/', $body));
$check('profile lists the pack threads', substr_count($body, 'q-title') > 1, substr_count($body, 'q-title').' titles');

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
