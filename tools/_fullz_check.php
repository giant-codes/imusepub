<?php

declare(strict_types=1);

/** Throwaway validator for tools/data/fullz-specs.txt. Not part of the pipeline. */

$root = dirname(__DIR__);
$own = $root.'/tools/data/fullz-specs.txt';
$rows = [];
$bad = [];
foreach (file($own) ?: [] as $i => $line) {
    $line = rtrim($line, "\r\n");
    $t = trim($line);
    if ($t === '' || $t[0] === '#') {
        continue;
    }
    $f = explode('|', $t);
    if (count($f) !== 7) {
        $bad[] = 'row '.($i + 1).' has '.count($f).' fields';

        continue;
    }
    $rows[] = ['line' => $i + 1, 'slug' => $f[0], 'title' => $f[1], 'topics' => $f[3], 'mode' => $f[6]];
}
echo 'rows: ', count($rows), PHP_EOL;
foreach ($bad as $b) {
    echo 'FIELD ', $b, PHP_EOL;
}

$slugs = array_column($rows, 'slug');
$titles = array_map('strtolower', array_column($rows, 'title'));
$modeBad = array_filter($rows, static fn ($r) => $r['mode'] !== 'g');
echo 'non-g rows: ', count($modeBad), PHP_EOL;
$dupSlug = array_keys(array_filter(array_count_values($slugs), static fn ($c) => $c > 1));
$dupTitle = array_keys(array_filter(array_count_values($titles), static fn ($c) => $c > 1));
echo 'dup slugs in file: ', implode(', ', $dupSlug), PHP_EOL;
echo 'dup titles in file: ', implode(', ', $dupTitle), PHP_EOL;

// Existing slugs and titles across every other spec file.
$existingSlug = [];
$existingTitle = [];
foreach (glob($root.'/tools/data/*-specs.txt') as $file) {
    if (basename($file) === 'fullz-specs.txt') {
        continue;
    }
    foreach (file($file) ?: [] as $line) {
        $t = trim($line);
        if ($t === '' || $t[0] === '#') {
            continue;
        }
        $f = explode('|', $t);
        if (isset($f[0])) {
            $existingSlug[$f[0]] = basename($file);
        }
        if (isset($f[1])) {
            $existingTitle[strtolower($f[1])] = basename($file);
        }
    }
}
$slugClash = array_values(array_intersect_key($existingSlug, array_flip($slugs)));
$titleClash = array_values(array_intersect_key($existingTitle, array_flip($titles)));
echo 'slug clashes: ', count($slugClash), ' ', implode(', ', array_slice($slugClash, 0, 20)), PHP_EOL;
echo 'title clashes: ', count($titleClash), ' ', implode(' || ', array_slice($titleClash, 0, 20)), PHP_EOL;
foreach ($slugs as $s) {
    if (isset($existingSlug[$s])) {
        echo 'CLASH slug ', $s, ' in ', $existingSlug[$s], PHP_EOL;
    }
}
foreach ($titles as $t) {
    if (isset($existingTitle[$t])) {
        echo 'CLASH title ', $t, ' in ', $existingTitle[$t], PHP_EOL;
    }
}

// Title length and question presence sanity.
$long = array_filter($rows, static fn ($r) => mb_strlen($r['title']) > 95);
echo 'long titles: ', count($long), PHP_EOL;
