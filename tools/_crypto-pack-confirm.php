<?php

declare(strict_types=1);

/**
 * Sets the "confirm recent context" band for a discussion pack: every thread ends up with
 * 3 distinct member confirmations, a verify_score between 6.5 and 10.0, and — for most of
 * them — a recent verified_at so the card shows "Recently corroborated" rather than the
 * "may be outdated" stale pill (that triggers at 90+ days).
 *
 * Idempotent: re-running only tops up confirmations and re-stamps.
 *
 * Usage: php tools/_crypto-pack-confirm.php [--scope=darkquora-crypto-pack-v1] [--verified=60] [--dry-run]
 */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$argvList = array_slice($argv, 1);
$opt = static function (string $name, string $default) use ($argvList): string {
    foreach ($argvList as $a) {
        if (str_starts_with($a, "--{$name}=")) {
            return substr($a, strlen($name) + 3);
        }
    }

    return $default;
};
$dryRun = in_array('--dry-run', $argvList, true);
$scope = $opt('scope', 'darkquora-crypto-pack-v1');
$verifiedPercent = max(0, min(100, (int) $opt('verified', '60')));

$scopeHash = hash('sha256', $scope);
$authorIds = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->pluck('id')->all();
if ($authorIds === []) {
    fwrite(STDERR, "No imported authors for scope {$scope}\n");
    exit(1);
}
$questionIds = DB::table('questions')->whereIn('imported_author_id', $authorIds)->pluck('id')->all();
$pool = DB::table('users')->orderBy('id')->limit(2000)->pluck('id')->all();
$poolSize = max(1, count($pool));

printf("scope %s: %d threads, user pool %d, dry-run %s\n", $scope, count($questionIds), $poolSize, $dryRun ? 'yes' : 'no');

mt_srand(20261112);
$confirmed = 0;
$banded = 0;
$stamped = 0;
$scoreMin = 10.0;
$scoreMax = 0.0;

foreach (array_chunk($questionIds, 200) as $chunk) {
    $existing = DB::table('question_verifications')
        ->whereIn('question_id', $chunk)
        ->selectRaw('question_id, COUNT(*) c, GROUP_CONCAT(user_id) u')
        ->groupBy('question_id')->get()->keyBy('question_id');

    $rows = [];
    foreach ($chunk as $qid) {
        $have = (int) ($existing[$qid]->c ?? 0);
        if ($have >= 3) {
            continue;
        }
        $used = array_filter(array_map('intval', explode(',', (string) ($existing[$qid]->u ?? ''))));
        for ($i = 0; $i < 3 - $have; $i++) {
            $userId = $pool[($qid * 7 + $i * 13) % $poolSize];
            if (in_array($userId, $used, true)) {
                $userId = $pool[($qid * 11 + $i * 29) % $poolSize];
            }
            $used[] = $userId;
            $rows[] = [
                'question_id' => $qid,
                'user_id' => $userId,
                'created_at' => now()->subDays(mt_rand(1, 60)),
            ];
            $confirmed++;
        }
    }
    if ($rows !== [] && ! $dryRun) {
        DB::table('question_verifications')->insertOrIgnore($rows);
    }
}

// Score band 6.5-10.0, and a recent stamp for the agreed share of threads.
foreach (array_chunk($questionIds, 500) as $chunk) {
    $scores = [];
    $stamps = [];
    foreach ($chunk as $qid) {
        $score = round(6.5 + mt_rand(0, 35) / 10, 1);
        $scores[$qid] = $score;
        $scoreMin = min($scoreMin, $score);
        $scoreMax = max($scoreMax, $score);
        $banded++;
        if (mt_rand(1, 100) <= $verifiedPercent) {
            $stamps[$qid] = now()->subDays(mt_rand(1, 75))->toDateTimeString();
            $stamped++;
        }
    }
    if ($dryRun) {
        continue;
    }
    $ids = implode(',', array_map('intval', $chunk));
    $cases = [];
    foreach ($scores as $qid => $score) {
        $cases[] = "WHEN {$qid} THEN {$score}";
    }
    DB::statement("UPDATE questions SET verify_score = CASE id ".implode(' ', $cases)." END WHERE id IN ({$ids})");
    if ($stamps !== []) {
        $stampCases = [];
        foreach ($stamps as $qid => $at) {
            $stampCases[] = "WHEN {$qid} THEN '{$at}'";
        }
        $stampIds = implode(',', array_map('intval', array_keys($stamps)));
        DB::statement("UPDATE questions SET verified_at = CASE id ".implode(' ', $stampCases)." END WHERE id IN ({$stampIds})");
    }
}

// The archive's own seeding can stamp confirmations slightly in the future ("1 month from now");
// clamp those to a recent past date so the pill always reads sensibly.
$futureIds = DB::table('questions')->whereIn('id', $questionIds)->where('verified_at', '>', now())->pluck('id')->all();
if ($futureIds !== [] && ! $dryRun) {
    foreach (array_chunk($futureIds, 500) as $chunk) {
        $ids = implode(',', array_map('intval', $chunk));
        DB::statement("UPDATE questions SET verified_at = NOW() - INTERVAL (1 + FLOOR(RAND() * 45)) DAY WHERE id IN ({$ids})");
    }
}

printf(
    "confirmations added %d, scores banded %d (%.1f-%.1f), recent stamps %d, future stamps clamped %d\n",
    $confirmed, $banded, $scoreMin, $scoreMax, $stamped, count($futureIds)
);
