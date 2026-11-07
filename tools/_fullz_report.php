<?php

declare(strict_types=1);

/** Throwaway report for the generated unit-fullz-*.txt batch. */

$dir = dirname(__DIR__).'/docs/darknet-discussions';
$newPrefixes = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra',
    'quartz', 'talon', 'vega', 'lyra', 'orion', 'pyx', 'hazel', 'jasper', 'maple', 'nimbus', 'summit',
    'willow', 'yarrow', 'zephyr', 'basalt', 'cinder', 'fjord', 'glacier', 'harbor', 'iris', 'juniper',
    'kelp', 'lagoon', 'moss', 'opal', 'petrel', 'quay', 'reef', 'thistle', 'umbra', 'verdant', 'wisp',
    'xenon', 'yonder', 'zircon', 'aether', 'birch', 'clover', 'eclipse', 'gale'];

$files = glob($dir.'/unit-fullz-*.txt') ?: [];
$qAuthors = [];
$newQ = 0;
$likes = [];
$dates = [];
$answers = 0;
$replies = 0;
$empty = 0;
foreach ($files as $file) {
    $lines = file($file) ?: [];
    foreach ($lines as $line) {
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
        } elseif (preg_match('/^Answer \d+ — @([^ ]+) — ▲ (\d+) — (.+)$/u', $line, $m)) {
            $likes[] = (int) $m[2];
            $dates[$m[3]] = true;
            $answers++;
        } elseif (preg_match('/^@[^ ]+ — /u', $line)) {
            $replies++;
        }
        if (trim($line) === '') {
            $empty++;
        }
    }
}
sort($likes);
echo 'files: ', count($files), PHP_EOL;
echo 'answers: ', $answers, ' avg per file: ', count($files) ? round($answers / count($files), 1) : 0, PHP_EOL;
echo 'replies: ', $replies, PHP_EOL;
echo 'distinct question authors: ', count($qAuthors), ' of which new-style handles: ', $newQ, PHP_EOL;
echo 'answer like min/max: ', ($likes[0] ?? 0), '/', (end($likes) ?: 0), PHP_EOL;
echo 'distinct answer dates: ', count($dates), ' first: ', array_key_first($dates), ' last: ', array_key_last($dates), PHP_EOL;
$years = [];
foreach (array_keys($dates) as $d) {
    $years[substr($d, -4)] = true;
}
echo 'years seen: ', implode(', ', array_keys($years)), PHP_EOL;
