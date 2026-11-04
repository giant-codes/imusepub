<?php

declare(strict_types=1);

/**
 * PHASE 1a — final fixups: admin label, footer key + render, /about wording.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase1a_fixups2.php
 */

$root = dirname(__DIR__, 2);
$changed = 0;

$replace = static function (string $rel, string $from, string $to) use ($root, &$changed): void {
    $path = $root.'/'.$rel;
    $c = (string) file_get_contents($path);
    if (! str_contains($c, $from)) {
        echo 'MISS  '.$rel.' :: '.substr(str_replace("\n", '|', $from), 0, 70).PHP_EOL;

        return;
    }
    $n = substr_count($c, $from);
    file_put_contents($path, str_replace($from, $to, $c));
    $changed++;
    echo 'ok    '.$rel.'  ('.$n.' occurrence'.($n === 1 ? '' : 's').')'.PHP_EOL;
};

/* 1. admin content list: drop "Imported/" from the fallback label. */
$replace(
    'resources/views/admin/content/index.blade.php',
    "?? 'Imported/historical author'",
    "?? 'Historical author'"
);

/* 2. footer: the array key is internal only, so rename it and surface the count. */
$replace(
    'resources/views/layouts/_footer.blade.php',
    "'imported' =>",
    "'historical' =>"
);
$replace(
    'resources/views/layouts/_footer.blade.php',
    "<span><strong>{{ number_format(\$footerStats['members']) }}</strong> members</span></p>",
    "<span><strong>{{ number_format(\$footerStats['members']) }}</strong> members</span><span><strong>{{ number_format(\$footerStats['historical']) }}</strong> historical</span></p>"
);

/* 3. /about: swap in the approved wording. */
$replace(
    'resources/views/pages/about.blade.php',
    "<h2>The archive policy, short version</h2>\n        <p>The archive is curated, not dumped. Threads worth keeping are tidied over time — titles and dates are made consistent, near-duplicates are merged into whichever thread answers the question best, and stray handles are consolidated into the profile that owns them. Nothing is deleted for being old: an older thread simply is what it is, with its own date and its own author.</p>",
    "<h2>The archive, short version</h2>\n        <p>We keep the threads worth keeping and tidy them as we go. Titles get made consistent, dates get corrected, near-duplicates get merged into whichever thread actually answers the question, and duplicate handles get folded into one profile. Old threads don't get deleted for being old — they sit where they are, with their own date and their own author.</p>"
);

echo PHP_EOL.'files changed: '.$changed.PHP_EOL;
