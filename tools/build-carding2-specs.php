<?php

declare(strict_types=1);

/**
 * Builds tools/data/carding2-specs.txt from tools/data/carding2-questions.txt.
 *
 * The questions file is the authored source: one `angle|question` row per discussion, where the
 * angle is `<track>-<tone>` (track: nonvbv, bin, fullz, clone; tone: van, scam). The builder turns
 * each row into an 8 field spec row the generator reads without guessing:
 *
 *   slug|title|question|topics|product|subject|X,Y|mode
 *
 * The question body is composed here from carding flavoured lead/context/tail pools, so a thread
 * reads like somebody typed it rather than a generated stub. The slug carries the track and tone
 * (`cdx-<track>-<tone>-q<n>`), so the generator recovers both without extra columns.
 *
 * Guarantees: unique titles, unique slugs, ASCII apostrophes, and a warning when a title already
 * exists in another batch's spec file (the importer is keyed on the slugified title, so a repeat
 * would be silently skipped at import).
 *
 * Usage: C:/xampp/php/php.exe tools/build-carding2-specs.php
 */

$root = dirname(__DIR__);
$src = __DIR__.'/data/carding2-questions.txt';
$out = __DIR__.'/data/carding2-specs.txt';

$tracks = [
    'nonvbv' => ['topics' => 'non vbv,3d secure'],
    'bin' => ['topics' => 'bins,checkers'],
    'fullz' => ['topics' => 'fullz,identity'],
    'clone' => ['topics' => 'clones,emv'],
];

// product, subject, X, Y (bare nouns, matching how tools/data/carding-voice.php was authored).
$terms = [
    'nonvbv-van' => [
        ['a non vbv card', 'non vbv behaviour', 'issuer rules', 'checkout fields'],
        ['a non vbv bin', 'non vbv ranges', 'bin levels', 'decline history'],
        ['a non vbv fullz', 'non vbv sourcing', 'ticket size', 'device history'],
        ['a low friction card', 'frictionless flow', 'trust signals', 'basket size'],
        ['a 3ds exempt card', 'exemption logic', 'merchant policy', 'issuer policy'],
        ['a non vbv cc', 'non vbv grading', 'issuer region', 'acquirer rules'],
    ],
    'nonvbv-scam' => [
        ['a non vbv fullz', 'non vbv supply', 'telegram sellers', 'deposit fees'],
        ['a non vbv list', 'list resale', 'vouch threads', 'proof screenshots'],
        ['a non vbv bin', 'bin supply', 'middlemen', 'replacement batches'],
    ],
    'bin-van' => [
        ['a bin', 'bin reading', 'issuer ranges', 'card types'],
        ['a debit bin', 'debit behaviour', 'balance checks', 'daily limits'],
        ['a credit bin', 'credit tolerance', 'credit lines', 'issuer policy'],
        ['a prepaid bin', 'prepaid behaviour', 'funding caps', 'program rules'],
        ['a bin list', 'bin freshness', 'pull dates', 'source names'],
        ['a bin checker', 'bin verification', 'checker results', 'merchant tolerance'],
    ],
    'bin-scam' => [
        ['a bin list', 'bin supply', 'telegram shops', 'deposit fees'],
        ['a bin checker', 'checker resale', 'checker bots', 'batch quality'],
        ['a bin list', 'resold lists', 'vouch threads', 'duplicate files'],
    ],
    'fullz-van' => [
        ['a fullz', 'fullz grading', 'ssn lines', 'credit files'],
        ['a US fullz', 'US records', 'dob lines', 'address history'],
        ['a fresh fullz', 'record age', 'pull dates', 'source names'],
        ['a fullz with dl', 'ID matching', 'dl numbers', 'state records'],
        ['a real fullz', 'provenance', 'seller names', 'paper trails'],
        ['a business fullz', 'business records', 'ein lines', 'filing history'],
    ],
    'fullz-scam' => [
        ['a fullz', 'fullz supply', 'telegram vendors', 'deposit fees'],
        ['a US fullz batch', 'batch quality', 'dob mismatches', 'ssn lines'],
        ['a fresh fullz', 'claimed freshness', 'vouches', 'resold files'],
    ],
    'clone-van' => [
        ['a cloned card', 'clone work', 'track data', 'writer firmware'],
        ['a magstripe clone', 'stripe work', 'service codes', 'embossing'],
        ['an emv clone', 'chip work', 'arqc handling', 'atr rules'],
        ['a chip clone', 'jcop prep', 'cvv handling', 'pin capture'],
        ['a cloned debit card', 'debit clones', 'network rules', 'velocity limits'],
        ['a clone setup', 'clone gear', 'blank stock', 'firmware versions'],
    ],
    'clone-scam' => [
        ['a cloned card', 'clone supply', 'telegram vendors', 'deposit fees'],
        ['a cloneable dump', 'dump quality', 'track data', 'seller claims'],
        ['a batch of blanks', 'blank supply', 'jcop claims', 'proof photos'],
    ],
];

$leads = [
    'I have been running this small for a few months and it keeps biting me.',
    'First post here, though I have been reading the board for a while.',
    'Two people gave me opposite answers and both sounded sure of themselves.',
    'I can follow the theory, it is the order of things that keeps catching me out.',
    'Started on throwaway money so a wrong answer does not cost me much.',
    'Every write up assumes a level of experience I do not have yet.',
    'I would rather hear this from people who actually run it than from a listing.',
    'The basics are clear enough, it is the middle that gets vague.',
    'Came back to this after a bad week and decided to ask properly.',
    'Trying to stop guessing and start writing things down.',
    'It came up in a group chat and nobody could agree, so here we are.',
    'I have a rough instinct and want it confirmed or knocked down.',
];
$contexts = [
    'Not after a sales pitch, just the version people actually use.',
    'I am collecting views before drawing my own conclusion.',
    'The short answers I have had so far were all contradictions.',
    'There is a lot written about this and very little that agrees.',
    'Worth pinning down rather than arguing about the edges.',
    'Some of this is probably obvious to people here, so be blunt.',
    'I am writing notes on it, so precision helps.',
    'Stakes are small for me personally, so a wrong answer costs little.',
];
$tails = [
    'Genuine experience is worth more to me here than a summary.',
    'If you have been through it, the detail that mattered is what I am after.',
    'Happy to be corrected, especially if it saves somebody a bad week.',
    'Practical answers welcome, theory is fine too but not on its own.',
    'Concrete examples beat generalities for me.',
    'Curious whether the answer changes with volume or with budget.',
    'Also interested in the mistakes people made along the way.',
    'No rush, and thanks to anyone who takes the time.',
];
$otherTitles = [];
foreach (glob(__DIR__.'/data/*-specs.txt') ?: [] as $specFile) {
    if (basename($specFile) === 'carding2-specs.txt') {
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
$pickOf = static function (array $pool, string $key): string {
    return (string) $pool[abs(crc32($key)) % count($pool)];
};

$warnings = [];
$rows = [];
$titles = [];
$slugs = [];
$n = 0;

foreach (file($src) ?: [] as $index => $raw) {
    $line = str_replace("\r", '', $raw);
    $line = trim($line);
    if ($line === '' || $line[0] === '#') {
        continue;
    }
    $parts = explode('|', $line, 2);
    if (count($parts) !== 2) {
        $warnings[] = 'line '.($index + 1).' is not angle|question';
        continue;
    }
    [$angle, $title] = [trim($parts[0]), $normalise($parts[1])];
    if ($title === '' || preg_match('/^(nonvbv|bin|fullz|clone)-(van|scam)$/', $angle, $m) !== 1) {
        $warnings[] = 'line '.($index + 1).' has an unusable angle or title: '.$angle;
        continue;
    }
    if (isset($titles[$title])) {
        $warnings[] = 'repeated title: '.$title;
        continue;
    }
    $titles[$title] = true;

    $n++;
    $slug = 'cdx-'.$m[1].'-'.$m[2].'-q'.$n;
    $suffix = 0;
    while (isset($slugs[$slug])) {
        $slug .= chr(97 + $suffix++);
    }
    $slugs[$slug] = true;

    // Body: a lead, an optional context line and an optional tail, all carding flavoured, joined
    // to one line so the spec row stays a single row.
    $body = [$pickOf($leads, 'lead|'.$slug)];
    $context = $pickOf($contexts, 'ctx|'.$slug);
    if ($context !== $body[0]) {
        $body[] = $context;
    }
    $tail = $pickOf($tails, 'tail|'.$slug);
    if (! in_array($tail, $body, true)) {
        $body[] = $tail;
    }
    $question = str_replace('|', ' ', implode(' ', $body));

    $tuple = $terms[$angle][abs(crc32('term|'.$slug)) % count($terms[$angle])];
    $row = [$slug, $title, $question, $tracks[$m[1]]['topics'], $tuple[0], $tuple[1], $tuple[2].','.$tuple[3], 'g'];
    foreach ($row as $fieldIndex => $fieldValue) {
        if (str_contains($fieldValue, '|')) {
            $warnings[] = "field {$fieldIndex} of {$slug} contains a pipe";
        }
        if (str_contains($fieldValue, "\n")) {
            $warnings[] = "field {$fieldIndex} of {$slug} contains a newline";
        }
    }
    $rows[] = implode('|', $row);
}

foreach ($rows as $row) {
    $title = explode('|', $row, 2)[1];
    if (isset($otherTitles[$title])) {
        $warnings[] = 'already in another spec file: '.$title;
    }
}

$header = [
    '# carding2 batch (Series 13). Generated from tools/data/carding2-questions.txt by',
    '# tools/build-carding2-specs.php, do not hand edit. Row: slug|title|question|topics|product|subject|X,Y|mode.',
    '# The title is the reader question verbatim and is what the importer keys on, so it must stay unique.',
];
file_put_contents($out, implode("\n", array_merge($header, $rows))."\n");

printf("rows=%d unique_titles=%d warnings=%d -> %s\n", count($rows), count($titles), count($warnings), basename($out));
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}
