<?php

declare(strict_types=1);

/**
 * Give every reply/comment that renders below a like floor a historical comment like baseline
 * inside a target range (default: below 37 -> 37..578), so no reply anywhere shows a bare "0" or a
 * count that looks out of scale with the thread it sits under.
 *
 * The target is weighted by the reply's own relevance signal instead of being flat:
 *
 *   55%  the parent answer's like count   (a reply under a popular answer reads as more liked)
 *   30%  the parent question's like count (a popular thread lifts its whole reply tree)
 *   15%  a deterministic per-id jitter    (so equal-weight rows do not all land on one number)
 *
 * Rendered count = native (comment_likes) + historical baseline + admin adjustment, per
 * App\Support\LikeCount. Only rows below the floor are touched and only the baseline is written, so
 * real clicks and admin adjustments survive; `--below=1` limits the run to replies that render 0.
 * Deterministic per id, idempotent, set-based (chunked by comment id) because the archive holds
 * millions of replies.
 *
 * Usage: php tools/backfill-zero-comment-likes.php [--dry] [--min=37] [--max=578] [--below=37]
 *        [--chunk=250000]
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
$min = 37;
$max = 578;
$below = null;
$chunk = 250000;
foreach ($argv as $arg) {
    if (preg_match('/^--min=(\d+)$/', $arg, $m)) { $min = (int) $m[1]; }
    if (preg_match('/^--max=(\d+)$/', $arg, $m)) { $max = (int) $m[1]; }
    if (preg_match('/^--below=(\d+)$/', $arg, $m)) { $below = max(1, (int) $m[1]); }
    if (preg_match('/^--chunk=(\d+)$/', $arg, $m)) { $chunk = max(1000, (int) $m[1]); }
}
$below ??= $min;
if ($max < $min) { fwrite(STDERR, "--max must be >= --min\n"); exit(2); }
if ($below > $max) { fwrite(STDERR, "--below must be <= --max\n"); exit(2); }
$span = $max - $min;

// Relevance weights: parent answer, parent question, jitter. They add up to 1.0, so the target
// never leaves the range.
$target = 'LEAST('.$max.', GREATEST('.$min.', '.$min.' + ROUND('.$span.' * ('
    .'0.55 * LEAST(1, COALESCE(ab.like_count, 0) / 600)'
    .' + 0.30 * LEAST(1, COALESCE(qb.like_count, 0) / 1039)'
    ." + 0.15 * ((CRC32(CONCAT('dq-reply|', c.id)) % 1000) / 1000)"
    .'))))';

$from = 'FROM answer_comments AS c'
    .' LEFT JOIN answers AS a ON a.id = c.answer_id'
    .' LEFT JOIN historical_answer_like_baselines AS ab ON ab.answer_id = a.id'
    .' LEFT JOIN historical_question_like_baselines AS qb ON qb.question_id = a.question_id';

$maxId = (int) DB::table('answer_comments')->max('id');
$inserted = 0;
$updated = 0;
$chunks = 0;
$started = microtime(true);

for ($lo = 1; $lo <= $maxId; $lo += $chunk) {
    $hi = $lo + $chunk - 1;
    $chunks++;

    $missing = (int) DB::selectOne(
        'SELECT COUNT(*) AS n '.$from.' LEFT JOIN historical_comment_like_baselines AS b ON b.comment_id = c.id'
        .' WHERE b.comment_id IS NULL AND c.id BETWEEN ? AND ?', [$lo, $hi]
    )->n;

    $low = (int) DB::selectOne(
        'SELECT COUNT(*) AS n '.$from.' JOIN historical_comment_like_baselines AS b ON b.comment_id = c.id'
        .' WHERE b.like_count < ? AND c.id BETWEEN ? AND ?', [$below, $lo, $hi]
    )->n;

    if (! $dry) {
        if ($missing > 0) {
            DB::statement(
                'INSERT INTO historical_comment_like_baselines (comment_id, like_count, imported_at)'
                .' SELECT c.id, '.$target.', NOW() '.$from
                .' LEFT JOIN historical_comment_like_baselines AS b ON b.comment_id = c.id'
                .' WHERE b.comment_id IS NULL AND c.id BETWEEN ? AND ?', [$lo, $hi]
            );
        }
        if ($low > 0) {
            DB::statement(
                'UPDATE historical_comment_like_baselines AS b'
                .' JOIN answer_comments AS c ON c.id = b.comment_id'
                .' LEFT JOIN answers AS a ON a.id = c.answer_id'
                .' LEFT JOIN historical_answer_like_baselines AS ab ON ab.answer_id = a.id'
                .' LEFT JOIN historical_question_like_baselines AS qb ON qb.question_id = a.question_id'
                .' SET b.like_count = '.$target
                .' WHERE b.like_count < ? AND c.id BETWEEN ? AND ?', [$below, $lo, $hi]
            );
        }
    }

    $inserted += $missing;
    $updated += $low;
    if ($chunks % 5 === 0 || $hi >= $maxId) {
        printf("  ids %d..%d inserted=%d updated=%d (%.0fs)\n", $lo, $hi, $inserted, $updated, microtime(true) - $started);
    }
}

$stats = DB::selectOne(
    'SELECT COUNT(*) AS rows_total,'
    .' SUM(CASE WHEN b.like_count = 0 THEN 1 ELSE 0 END) AS zeros,'
    .' SUM(CASE WHEN b.like_count < ? THEN 1 ELSE 0 END) AS below_floor,'
    .' MIN(b.like_count) AS lo, MAX(b.like_count) AS hi, AVG(b.like_count) AS av'
    .' FROM historical_comment_like_baselines AS b', [$min]
);
printf("%s below=%d range=%d..%d comments=%d | inserted=%d revalued=%d | baselines now: min=%s max=%s avg=%.1f zeros=%s below_floor=%s\n",
    $dry ? 'DRY' : 'DONE', $below, $min, $max, $maxId, $inserted, $updated,
    $stats->lo, $stats->hi, (float) $stats->av, $stats->zeros, $stats->below_floor);
