<?php

declare(strict_types=1);

// Offline verify for the activity series: answer counts, per-answer likes, dates, authors.

$dir = dirname(__DIR__).'/docs/darknet-discussions';
$files = glob($dir.'/unit-act-*.txt') ?: [];
$today = date('j F Y', strtotime('today'));
$yesterday = date('j F Y', strtotime('yesterday'));
$allowedDays = [$today, $yesterday];

$bad = 0;
$answers = 0;
$filesWithYesterday = 0;
$newAuthorHits = 0;
$totalAuthors = 0;
$minAns = PHP_INT_MAX;
$maxAns = 0;
$likeMin = PHP_INT_MAX;
$likeMax = 0;

foreach ($files as $file) {
    $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
    $ans = 0;
    $fileHasYesterday = false;
    $likeSeen = 0;
    foreach ($lines as $line) {
        if (preg_match('/^Answer\s+(\d+)\s+—\s+(@\S+)\s+—\s+▲\s+(\d+)\s+—\s+(.+)$/u', $line, $m)) {
            $ans++;
            $like = (int) $m[3];
            $likeSeen++;
            $likeMin = min($likeMin, $like);
            $likeMax = max($likeMax, $like);
            if ($like < 17 || $like > 43) {
                echo 'LIKE OUT OF RANGE ', basename($file), ': ', $line, PHP_EOL;
                $bad++;
            }
            $day = trim($m[4]);
            if ($day === $yesterday) {
                $fileHasYesterday = true;
            }
            if (! in_array($day, $allowedDays, true)) {
                echo 'DATE OUT OF WINDOW ', basename($file), ': ', $day, PHP_EOL;
                $bad++;
            }
            if (preg_match('/^@?([a-z]+)(byte|loop|mesh|gate|port|relay|spool|trace|vault|wire|knot|ridge|peak|crest|drift|forge|anvil|scale|shard|ledge|path|trail|probe|grid|flux|core|hood|stone|brook|field)[0-9]*$/i', $m[2])) {
                $newAuthorHits++;
            }
            $totalAuthors++;
        }
        if (preg_match('/^@\S+ — .+ — (\d{1,2} \w+ \d{4})$/', $line, $rm)) {
            if (! in_array(trim($rm[1]), $allowedDays, true)) {
                echo 'REPLY DATE OUT OF WINDOW ', basename($file), ': ', $rm[1], PHP_EOL;
                $bad++;
            }
        }
    }
    if ($ans < 26 || $ans > 73) {
        printf("ANSWERS OUT OF RANGE %s: %d\n", basename($file), $ans);
        $bad++;
    }
    if ($fileHasYesterday) {
        $filesWithYesterday++;
    }
    $minAns = min($minAns, $ans);
    $maxAns = max($maxAns, $ans);
    $answers += $ans;
}

printf("files=%d answers=%d minAnswers=%d maxAnswers=%d likes=%d..%d filesWithAYesterdayDate=%d newAuthorShare=%.1f%% problems=%d\n",
    count($files), $answers, $minAns, $maxAns, $likeMin, $likeMax, $filesWithYesterday,
    $totalAuthors > 0 ? 100 * $newAuthorHits / $totalAuthors : 0, $bad);
