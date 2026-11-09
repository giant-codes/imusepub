<?php

declare(strict_types=1);

/** Ad hoc guard: every priority unit is dated today, on questions, answers and replies, and every
 *  answer like sits inside 58..620. Run after tools/generate-priority-discussions.php. */

$today = date('j F Y');
$files = glob(__DIR__.'/../docs/darknet-discussions/unit-priority-*.txt') ?: [];
$badDate = $badLike = $zeroLikes = 0;
$asked = $answers = $replies = 0;
$answeredBy = [];

foreach ($files as $file) {
    foreach (file($file) ?: [] as $line) {
        $line = rtrim($line, "\n");
        if (str_starts_with($line, 'Asked: ')) {
            $asked++;
            if (substr($line, 7) !== $today) { $badDate++; }
        } elseif (preg_match('/^Answer \d+ — @([^ ]+) — ▲ (\d+) — (.+)$/u', $line, $m)) {
            $answers++;
            $like = (int) $m[2];
            $answeredBy[$m[1]] = true;
            if ($like < 58 || $like > 620) { $badLike++; }
            if ($m[3] !== $today) { $badDate++; }
        } elseif (preg_match('/^@([^ ]+) — .+ — (.+)$/u', $line, $m)) {
            $replies++;
            if ($m[2] !== $today) { $badDate++; }
        } elseif (! str_starts_with($line, 'QUESTION') && $line !== '') {
            // body or metadata, nothing to check
        }
    }
}

printf("files=%d asked=%d answers=%d replies=%d worst_date=%d bad_answer_like=%d distinct_answer_authors=%d\n",
    count($files), $asked, $answers, $replies, $badDate, $badLike, count($answeredBy));
