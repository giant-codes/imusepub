<?php

declare(strict_types=1);

/** Throwaway validator and reporter for the cyber batch. Not part of the pipeline. */

$root = dirname(__DIR__);
$spec = $root.'/tools/data/cyber-specs.txt';

$rows = [];
$bad = [];
foreach (file($spec) ?: [] as $i => $line) {
    $t = trim($line);
    if ($t === '' || $t[0] === '#') {
        continue;
    }
    $f = explode('|', $t);
    if (count($f) !== 6) {
        $bad[] = 'row '.($i + 1).' has '.count($f).' fields';

        continue;
    }
    $rows[] = ['slug' => $f[0], 'title' => $f[1], 'topics' => $f[3], 'angle' => $f[4]];
}
echo 'spec rows: ', count($rows), PHP_EOL;
foreach ($bad as $b) {
    echo 'FIELD ', $b, PHP_EOL;
}
$angles = array_count_values(array_column($rows, 'angle'));
ksort($angles);
echo 'angles: ', json_encode($angles), PHP_EOL;
$slugs = array_column($rows, 'slug');
$titles = array_map('strtolower', array_column($rows, 'title'));
echo 'dup slugs: ', implode(',', array_keys(array_filter(array_count_values($slugs), static fn ($c) => $c > 1))), PHP_EOL;
echo 'dup titles: ', implode(',', array_keys(array_filter(array_count_values($titles), static fn ($c) => $c > 1))), PHP_EOL;

// Collisions against every other spec file.
$exSlug = [];
$exTitle = [];
foreach (glob($root.'/tools/data/*-specs.txt') as $file) {
    if (basename($file) === 'cyber-specs.txt') {
        continue;
    }
    foreach (file($file) ?: [] as $line) {
        $t = trim($line);
        if ($t === '' || $t[0] === '#') {
            continue;
        }
        $f = explode('|', $t);
        if (isset($f[0])) {
            $exSlug[$f[0]] = basename($file);
        }
        if (isset($f[1])) {
            $exTitle[strtolower($f[1])] = basename($file);
        }
    }
}
foreach ($slugs as $s) {
    if (isset($exSlug[$s])) {
        echo 'SLUG CLASH ', $s, ' in ', $exSlug[$s], PHP_EOL;
    }
}
foreach ($titles as $t) {
    if (isset($exTitle[$t])) {
        echo 'TITLE CLASH ', $t, ' in ', $exTitle[$t], PHP_EOL;
    }
}

// Collisions against the live local database (the importer keys on the title slug).
$pdo = new PDO('mysql:host=127.0.0.1;dbname=u709919885_quesvi', 'u709919885_quesvi', 'Asiat@2904');
$dbTitles = [];
foreach ($pdo->query('select title from questions')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $dbTitles[strtolower(trim((string) $t))] = true;
}
$dbClash = 0;
foreach ($titles as $t) {
    if (isset($dbTitles[$t])) {
        echo 'DB TITLE CLASH ', $t, PHP_EOL;
        $dbClash++;
    }
}
echo 'db title clashes: ', $dbClash, PHP_EOL;

// Report over the generated units.
$files = glob($root.'/docs/darknet-discussions/unit-cyber-*.txt') ?: [];
$likes = [];
$years = [];
$qAuthors = [];
$newPrefixes = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra',
    'quartz', 'talon', 'vega', 'lyra', 'orion', 'pyx', 'hazel', 'jasper', 'maple', 'nimbus', 'summit',
    'willow', 'yarrow', 'zephyr', 'basalt', 'cinder', 'fjord', 'glacier', 'harbor', 'iris', 'juniper',
    'kelp', 'lagoon', 'moss', 'opal', 'petrel', 'quay', 'reef', 'thistle', 'umbra', 'verdant', 'wisp',
    'xenon', 'yonder', 'zircon', 'aether', 'birch', 'clover', 'eclipse', 'gale'];
$answers = 0;
$replies = 0;
$newQ = 0;
$outOfRange = 0;
foreach ($files as $file) {
    foreach (file($file) ?: [] as $line) {
        $line = rtrim($line, "\r\n");
        if (str_starts_with($line, 'Asked by: ')) {
            $a = substr($line, 10);
            $qAuthors[$a] = true;
            foreach ($newPrefixes as $p) {
                if (str_starts_with($a, $p)) {
                    $newQ++;
                    break;
                }
            }
        } elseif (preg_match('/^Answer \d+ — @[^ ]+ — ▲ (\d+) — (.+)$/u', $line, $m)) {
            $like = (int) $m[1];
            $likes[] = $like;
            if ($like < 168 || $like > 2947) {
                $outOfRange++;
            }
            $years[substr($m[2], -4)] = ($years[substr($m[2], -4)] ?? 0) + 1;
            $answers++;
        } elseif (preg_match('/^@[^ ]+ — /u', $line)) {
            $replies++;
        }
    }
}
sort($likes);
echo 'unit files: ', count($files), ' answers: ', $answers, ' replies: ', $replies, PHP_EOL;
echo 'question authors: ', count($qAuthors), ' new-style: ', $newQ, PHP_EOL;
echo 'like min/max: ', ($likes[0] ?? 0), '/', (end($likes) ?: 0), ' out of range: ', $outOfRange, PHP_EOL;
ksort($years);
echo 'answers by year: ', json_encode($years), PHP_EOL;
