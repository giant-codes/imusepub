<?php

declare(strict_types=1);

/**
 * Splits the working tools/data/heritage-questions.csv into ordered chunk files so the
 * editorial list can be extended in small, independently written pieces.
 *
 * Header is dropped; body lines go to tools/data/heritage-chunks/h00001.txt.
 * Run once, then tools/merge-heritage-chunks.php rebuilds the csv from all chunks.
 *
 * Usage: C:/xampp/php/php.exe tools/split-heritage-csv.php
 */

$root = dirname(__DIR__);
$csv = $root.'/tools/data/heritage-questions.csv';
$dir = $root.'/tools/data/heritage-chunks';
if (! is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$raw = ltrim((string) file_get_contents($csv), "\xEF\xBB\xBF");
$raw = str_replace("\r\n", "\n", $raw);
$lines = explode("\n", $raw);
$body = [];
foreach ($lines as $i => $line) {
    if ($i === 0 && str_starts_with($line, 'id,')) {
        continue;
    }
    if (trim($line) === '') {
        continue;
    }
    $body[] = rtrim($line, "\r");
}

file_put_contents($dir.'/h00001.txt', implode("\n", $body)."\n");
printf("split: %d body lines -> h00001.txt\n", count($body));
