<?php

declare(strict_types=1);

/** Reports how many distinct questions each author touches inside a cluster. */

$root = dirname(__DIR__);
$files = glob($root.'/docs/darknet-discussions/'.($argv[1] ?? 'unit-bank-*.txt')) ?: [];
sort($files);

$byCluster = [];
foreach ($files as $file) {
    $bytes = (string) file_get_contents($file);
    $slug = '';
    $cluster = '';
    if (preg_match('/^Slug: (.+)$/m', $bytes, $m)) {
        $slug = trim($m[1]);
    }
    $cluster = preg_replace('/-.*$/', '', $slug) === 'what' ? 'x' : 'x';
    if (preg_match('/^Topics: (.+)$/m', $bytes, $t)) {
        $cluster = explode(',', $t[1])[0];
    }
    $op = '';
    if (preg_match('/^Asked by: @(.+)$/m', $bytes, $m)) {
        $op = trim($m[1]);
    }
    $roles = [];
    $lines = explode("\n", $bytes);
    $answerAuthors = [];
    foreach ($lines as $line) {
        if (preg_match('/^Answer \d+ — @(\S+) —/', $line, $m)) {
            $answerAuthors[] = $m[1];
        }
        if (preg_match('/^@(\S+) — /', $line, $m)) {
            $roles[] = $m[1];
        }
    }
    foreach (array_unique(array_merge([$op], $answerAuthors, $roles)) as $handle) {
        $byCluster[$cluster][$handle][$slug] = true;
    }
}

foreach ($byCluster as $cluster => $handles) {
    $counts = array_map('count', $handles);
    arsort($counts);
    $over3 = array_filter($counts, static fn (int $c): bool => $c > 3);
    printf("%-16s authors=%d max=%d over3=%d\n", $cluster, count($handles), max($counts), count($over3));
    if ($over3 !== []) {
        printf("   top offenders: %s\n", implode(', ', array_slice(array_keys($over3), 0, 12)));
    }
}
