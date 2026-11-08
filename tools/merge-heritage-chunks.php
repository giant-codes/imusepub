<?php

declare(strict_types=1);

/**
 * Rebuilds tools/data/heritage-questions.csv from every ordered chunk in
 * tools/data/heritage-chunks (h00001.txt, h01680.txt, ...).
 *
 * Chunks are concatenated in filename order and the ids are checked to be a clean
 * 1..N run, so a missing or mistyped row is reported instead of silently shipped.
 *
 * Usage: C:/xampp/php/php.exe tools/merge-heritage-chunks.php [--check]
 */

$root = dirname(__DIR__);
$dir = $root.'/tools/data/heritage-chunks';
$csv = $root.'/tools/data/heritage-questions.csv';
$checkOnly = in_array('--check', $argv, true);

$header = 'id,suggested_discussion_date,topic,subtopic,question,historical_reference,record_type';

$files = glob($dir.'/h*.txt') ?: [];
sort($files, SORT_STRING);

$body = [];
$gaps = [];
$dupes = [];
$seen = [];
$lastId = 0;
$filesUsed = 0;

foreach ($files as $file) {
    $raw = ltrim((string) file_get_contents($file), "\xEF\xBB\xBF");
    foreach (explode("\n", str_replace("\r\n", "\n", $raw)) as $line) {
        $line = rtrim($line, "\r");
        if (trim($line) === '') {
            continue;
        }
        $id = (int) strstr($line.',', ',', true);
        if (isset($seen[$id])) {
            $dupes[] = $id.' in '.basename($file).' and '.basename($seen[$id]);
        }
        $seen[$id] = basename($file);
        if ($id !== $lastId + 1 && $id !== 1) {
            $gaps[] = basename($file).' jumped '.$lastId.' -> '.$id;
        }
        $lastId = max($lastId, $id);
        $body[$id] = $line;
    }
    $filesUsed++;
}

ksort($body, SORT_NUMERIC);
$out = $header."\n".implode("\n", $body)."\n";

printf("chunks=%d rows=%d ids=%d..%d dupes=%d gaps=%d\n",
    $filesUsed, count($body), $body === [] ? 0 : array_key_first($body), $body === [] ? 0 : array_key_last($body),
    count($dupes), count($gaps));
foreach (array_slice($dupes, 0, 10) as $d) {
    echo 'DUP ', $d, PHP_EOL;
}
foreach (array_slice($gaps, 0, 10) as $g) {
    echo 'GAP ', $g, PHP_EOL;
}

if (! $checkOnly) {
    file_put_contents($csv, $out);
    echo "wrote ", $csv, PHP_EOL;
}
