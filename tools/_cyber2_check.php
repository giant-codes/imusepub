<?php

declare(strict_types=1);

/** Throwaway validator and reporter for the second cyber batch. Not part of the pipeline. */

$root = dirname(__DIR__);
$spec = $root.'/tools/data/cyber2-specs.txt';
$voice = require $root.'/tools/data/cyber2-voice.php';

$rows = [];
$bad = [];
foreach (file($spec) ?: [] as $i => $line) {
    $t = trim($line);
    if ($t === '' || $t[0] === '#') {
        continue;
    }
    $f = explode('|', $t);
    if (count($f) !== 4) {
        $bad[] = 'row '.($i + 1).' has '.count($f).' fields';

        continue;
    }
    $rows[] = ['slug' => $f[0], 'title' => $f[1], 'pattern' => (int) $f[2], 'angle' => $f[3]];
}
echo 'spec rows: ', count($rows), PHP_EOL;
foreach ($bad as $b) {
    echo 'FIELD ', $b, PHP_EOL;
}
$angles = array_count_values(array_column($rows, 'angle'));
$badAngles = array_filter($angles, static fn ($c) => $c !== 5);
echo 'distinct angles: ', count($angles), ' with wrong count: ', json_encode($badAngles), PHP_EOL;
$unknown = array_diff(array_keys($angles), array_keys($voice['topics']));
echo 'unknown angles: ', implode(',', $unknown), PHP_EOL;
$unused = array_diff(array_keys($voice['topics']), array_keys($angles));
echo 'unused voice pools: ', implode(',', $unused), PHP_EOL;
$patterns = array_unique(array_column($rows, 'pattern'));
sort($patterns);
echo 'patterns used: ', implode(',', $patterns), PHP_EOL;
$slugs = array_column($rows, 'slug');
$titles = array_map('strtolower', array_column($rows, 'title'));
echo 'dup slugs: ', implode(',', array_keys(array_filter(array_count_values($slugs), static fn ($c) => $c > 1))), PHP_EOL;
echo 'dup titles: ', implode(',', array_keys(array_filter(array_count_values($titles), static fn ($c) => $c > 1))), PHP_EOL;

$exSlug = [];
$exTitle = [];
foreach (glob($root.'/tools/data/*-specs.txt') as $file) {
    if (basename($file) === 'cyber2-specs.txt') {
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

$pdo = new PDO('mysql:host=127.0.0.1;dbname=u709919885_quesvi', 'u709919885_quesvi', 'Asiat@2904');
$dbTitles = [];
foreach ($pdo->query('select title from questions')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $dbTitles[strtolower(trim((string) $t))] = true;
}
$dbClash = array_filter($titles, static fn ($t) => isset($dbTitles[$t]));
echo 'db title clashes: ', count($dbClash), ' ', implode(' || ', array_slice(array_values($dbClash), 0, 5)), PHP_EOL;

// Unit report.
$files = glob($root.'/docs/darknet-discussions/unit-cyber2-*.txt') ?: [];
$likes = [];
$months = [];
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
$today = date('j F Y');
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
            $answers++;
        } elseif (preg_match('/^Asked: (.+)$/u', $line, $m)) {
            $d = date('Y-m', strtotime($m[1]));
            $months[$d] = ($months[$d] ?? 0) + 1;
            if ($m[1] === $today) {
                $months['today'] = ($months['today'] ?? 0) + 1;
            }
        } elseif (preg_match('/^@[^ ]+ — /u', $line)) {
            $replies++;
        }
    }
}
sort($likes);
echo 'unit files: ', count($files), ' answers: ', $answers, ' replies: ', $replies, PHP_EOL;
echo 'question authors: ', count($qAuthors), ' new-style: ', $newQ, PHP_EOL;
echo 'like min/max: ', ($likes[0] ?? 0), '/', (end($likes) ?: 0), ' out of range: ', $outOfRange, PHP_EOL;
ksort($months);
echo 'questions by month: ', json_encode($months), PHP_EOL;
