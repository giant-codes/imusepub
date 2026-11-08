<?php

declare(strict_types=1);

/**
 * Builds tools/data/heritage-specs.txt from the editorial question list in
 * tools/data/heritage-questions.csv.
 *
 * One spec line per editorial row: slug|title|question|topics|subtopic|topic,sibling|y|date.
 * The editorial title and date are preserved, duplicates are disambiguated with the topic (the way
 * the source list itself does), and every slug is checked against the live database so the importer
 * never has to skip. Topics are derived from the editorial taxonomy, lower cased to match the
 * topics already on the board.
 *
 * Usage: C:/xampp/php/php.exe tools/build-heritage-specs.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$csvFile = __DIR__.'/data/heritage-questions.csv';
$outFile = __DIR__.'/data/heritage-specs.txt';

$clean = static fn (string $t): string => str_replace(['|', '·', "\t"], ['/', '-', ' '], trim($t));

$raw = ltrim((string) file_get_contents($csvFile), "\xEF\xBB\xBF");
$rows = [];
$skipped = [];
foreach (explode("\n", str_replace("\r\n", "\n", $raw)) as $i => $line) {
    $line = rtrim($line, "\r");
    if (trim($line) === '') {
        continue;
    }
    if ($i === 0 && str_starts_with($line, 'id,')) {
        continue;
    }
    $body = preg_replace('/,Simulated editorial prompt\s*$/', '', $line) ?? $line;
    $parts = explode(',', $body, 3);
    if (count($parts) < 3 || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($parts[1]))) {
        $skipped[] = 'line '.($i + 1).' bad prefix';
        continue;
    }
    $date = trim($parts[1]);
    $rest = explode(',', $parts[2], 3);
    if (count($rest) < 3) {
        $skipped[] = 'line '.($i + 1).' has no question';
        continue;
    }
    [$topic, $subtopic, $remainder] = $rest;
    $ref = '';
    if (substr($remainder, -1) === ',') {
        $question = rtrim($remainder, ',');
    } else {
        $pos = strrpos($remainder, ',');
        $tail = $pos === false ? '' : substr($remainder, $pos + 1);
        if ($tail !== '' && strpos($tail, '?') === false) {
            $ref = $tail;
            $question = substr($remainder, 0, (int) $pos);
        } else {
            $question = $remainder;
        }
    }
    $question = trim($question);
    if (strlen($question) > 1 && $question[0] === '"' && substr($question, -1) === '"') {
        $question = trim(substr($question, 1, -1));
    }
    $question = $clean(str_replace('""', '"', $question));
    $topic = $clean($topic);
    $subtopic = $clean($subtopic);
    $ref = $clean($ref);
    if ($question === '' || $topic === '' || $subtopic === '') {
        $skipped[] = 'line '.($i + 1).' incomplete';
        continue;
    }
    if (! str_ends_with($question, '?')) {
        $question .= '?';
    }
    $rows[] = ['topic' => $topic, 'subtopic' => $subtopic, 'question' => $question, 'ref' => $ref, 'date' => $date];
}

$byTopic = [];
foreach ($rows as $row) {
    $byTopic[$row['topic']][$row['subtopic']] = true;
}
foreach ($byTopic as $topic => $set) {
    $byTopic[$topic] = array_values(array_keys($set));
}

$titleCount = [];
foreach ($rows as $row) {
    $titleCount[$row['question']] = ($titleCount[$row['question']] ?? 0) + 1;
}

$taken = [];
foreach (DB::table('questions')->select('title')->orderBy('id')->cursor() as $dbRow) {
    $slug = Str::slug((string) $dbRow->title);
    if ($slug !== '') {
        $taken[$slug] = 'db';
    }
}

$clip = static function (string $text, int $limit): string {
    if (mb_strlen($text) <= $limit) {
        return $text;
    }
    $cut = mb_substr($text, 0, $limit);
    $space = mb_strrpos($cut, ' ');

    return rtrim($space ? mb_substr($cut, 0, $space) : $cut, ' ,;:.');
};

$out = [];
$out[] = '# Heritage foundational batch. slug|title|question|topics|subtopic|topic,sibling|y|date';
$out[] = '# Built by tools/build-heritage-specs.php from tools/data/heritage-questions.csv.';
$out[] = '# Titles and dates come from the editorial list; duplicates carry the topic as context.';
$out[] = '';

$stats = ['context' => 0, 'suffix' => 0, 'clash' => 0];
$siblingIndex = [];

foreach ($rows as $row) {
    $topic = $row['topic'];
    $subtopic = $row['subtopic'];
    $topicLower = strtolower($topic);
    $subtopicLower = strtolower($subtopic);

    // The sibling slot is the next subtopic under the same topic, wrapping around.
    $list = $byTopic[$topic] ?? [$subtopic];
    $idx = $siblingIndex[$topic] ?? 0;
    $sibling = $list[$idx % count($list)];
    $siblingIndex[$topic] = $idx + 1;
    if (count($list) > 1 && strcasecmp($sibling, $subtopic) === 0) {
        $sibling = $list[($idx + 1) % count($list)];
    }
    $sibling = strtolower($sibling);

    $title = $row['question'];
    if (($titleCount[$row['question']] ?? 0) > 1 || isset($taken[Str::slug($title)])) {
        $stats['context']++;
        $title = str_ends_with($title, '?')
            ? substr($title, 0, -1).' in the context of '.$topicLower.'?'
            : $title.' in the context of '.$topicLower;
        if (isset($taken[Str::slug($title)])) {
            $stats['suffix']++;
            $title = str_ends_with($title, '?')
                ? substr($title, 0, -1).' ('.$subtopicLower.')?'
                : $title.' ('.$subtopicLower.')';
        }
    }
    $title = $clip($title, 178);
    $slug = Str::slug($title);
    // Identical (question, topic, subtopic) triples still exist in a 5,000 row list, so the last
    // fallback is a plain ordinal. This keeps every title and every slug unique.
    for ($n = 2; $slug !== '' && isset($taken[$slug]) && $n < 99; $n++) {
        $stats['clash']++;
        $title = str_ends_with($title, '?')
            ? substr($title, 0, -1).' ('.$n.')?'
            : $title.' ('.$n.')';
        $slug = Str::slug($title);
    }
    if ($slug === '') {
        $skipped[] = 'empty slug for '.$row['question'];
        continue;
    }
    $taken[$slug] = 'batch';

    $out[] = implode('|', [
        $slug, $title, $row['question'], $topicLower.','.$subtopicLower.',archive',
        $subtopicLower, $topicLower.','.$sibling, 'y', $row['date'],
    ]);
}

file_put_contents($outFile, implode("\n", $out)."\n");
printf("rows=%d specs=%d context=%d suffix=%d clash=%d skipped=%d\n",
    count($rows), count($out) - 4, $stats['context'], $stats['suffix'], $stats['clash'], count($skipped));
$years = [];
foreach ($rows as $row) {
    $years[substr($row['date'], 0, 4)] = ($years[substr($row['date'], 0, 4)] ?? 0) + 1;
}
ksort($years);
echo 'dates: ', json_encode($years), PHP_EOL;
foreach (array_slice($skipped, 0, 10) as $s) {
    echo 'SKIP ', $s, PHP_EOL;
}
