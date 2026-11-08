<?php

declare(strict_types=1);

/** Shape analysis of the heritage editorial list, plus a pair dump for reuse. */

$file = __DIR__.'/data/heritage-chunks/'.($argv[1] ?? 'h00001.txt');
$raw = ltrim((string) file_get_contents($file), "\xEF\xBB\xBF");
$rows = 0;
$hist = 0;
$refs = [];
$pairs = [];
$pairCount = [];
foreach (explode("\n", str_replace("\r\n", "\n", $raw)) as $line) {
    if (trim($line) === '') {
        continue;
    }
    $rows++;
    $f = explode(',', $line);
    $topic = $f[2] ?? '';
    $sub = $f[3] ?? '';
    if ($topic === 'Historical events and internet reactions') {
        $hist++;
        $refs[end($f)] = 1;
        continue;
    }
    $key = $topic.'|'.$sub;
    $pairCount[$key] = ($pairCount[$key] ?? 0) + 1;
    $pairs[$key] = true;
}
$dist = [];
foreach ($pairCount as $k => $n) {
    $dist[$n] = ($dist[$n] ?? 0) + 1;
}
ksort($dist);
printf("rows=%d historical=%d distinct_refs=%d distinct_pairs=%d\n", $rows, $hist, count($refs), count($pairs));
printf("pair_occurrence_histogram=%s\n", json_encode($dist));

$sorted = array_keys($pairs);
sort($sorted);
file_put_contents(__DIR__.'/data/heritage-pairs.txt', implode("\n", $sorted)."\n");
echo 'wrote pairs dump: ', count($sorted), ' pairs', PHP_EOL;
echo 'refs sample: ', implode('; ', array_slice(array_keys($refs), 0, 15)), PHP_EOL;
