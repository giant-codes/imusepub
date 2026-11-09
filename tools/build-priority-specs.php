<?php

declare(strict_types=1);

/**
 * Builds tools/data/priority-specs.txt from tools/data/priority-questions.txt.
 *
 * The questions file is the authored source: one `angle|question` row per discussion. The angle
 * selects the subtopic voice pool in tools/data/cyber2-voice.php, and the slug carries it
 * (prio-<angle>-q<row>) so the generator can recover it without a third column.
 *
 * Guarantees: unique titles, unique slugs, ASCII apostrophes, and warnings for an unknown angle,
 * a repeated title, or a title that already exists in another batch's spec file (the importer is
 * keyed on the slugified title, so a repeat would be silently skipped at import).
 *
 * Usage: C:/xampp/php/php.exe tools/build-priority-specs.php
 */

$root = dirname(__DIR__);
$src = __DIR__.'/data/priority-questions.txt';
$out = __DIR__.'/data/priority-specs.txt';
$voice = require __DIR__.'/data/cyber2-voice.php';
$angles = array_keys($voice['topics']);

$otherTitles = [];
foreach (glob(__DIR__.'/data/*-specs.txt') ?: [] as $specFile) {
    if (basename($specFile) === 'priority-specs.txt') {
        continue;
    }
    foreach (file($specFile) ?: [] as $raw) {
        $line = trim($raw);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $otherTitles[trim(explode('|', $line, 2)[1] ?? '')] = true;
    }
}

$normalise = static function (string $title): string {
    $title = str_replace(["\u{2019}", "\u{2018}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}", "\u{2026}"],
        ["'", "'", '"', '"', '-', '-', '...'], $title);

    return trim(preg_replace('/\s+/u', ' ', $title) ?? $title);
};

$warnings = [];
$rows = [];
$titles = [];
$slugs = [];
$n = 0;

foreach (file($src) ?: [] as $index => $raw) {
    $line = str_replace("\r", '', $raw);
    if ($index === 0) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
    }
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    $parts = explode('|', $line, 2);
    if (count($parts) !== 2) {
        $warnings[] = 'line '.($index + 1).' is not angle|question';
        continue;
    }
    [$angle, $title] = [trim($parts[0]), $normalise($parts[1])];
    if ($angle === '' || $title === '') {
        $warnings[] = 'line '.($index + 1).' is empty on one side of the pipe';
        continue;
    }
    if (! in_array($angle, $angles, true)) {
        $warnings[] = 'line '.($index + 1).": unknown angle {$angle}";
        continue;
    }
    if (isset($titles[$title])) {
        $warnings[] = 'repeated title: '.$title;
        continue;
    }
    $titles[$title] = true;

    $n++;
    $slug = 'prio-'.$angle.'-q'.$n;
    $suffix = 0;
    while (isset($slugs[$slug])) {
        $slug .= chr(97 + $suffix++);
    }
    $slugs[$slug] = true;
    $rows[] = $slug.'|'.$title;
}

// Titles already used by an earlier batch: the importer keys on the slugified title, so report
// them rather than letting an import skip the row.
foreach ($rows as $row) {
    $title = explode('|', $row, 2)[1];
    if (isset($otherTitles[$title])) {
        $warnings[] = 'already in another spec file: '.$title;
    }
}

$header = [
    '# Priority-month batch. Generated from tools/data/priority-questions.txt by',
    '# tools/build-priority-specs.php, do not hand edit. slug|title (the title is the reader',
    '# question verbatim and is what the importer keys on, so it must stay unique).',
];
file_put_contents($out, implode("\n", array_merge($header, $rows))."\n");

printf("rows=%d unique_titles=%d warnings=%d -> %s\n", count($rows), count($titles), count($warnings), basename($out));
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}
