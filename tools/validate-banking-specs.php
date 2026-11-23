<?php

declare(strict_types=1);

/**
 * Editorial gate for the banking-layer spec files. Read-only: loads every
 * tools/data/banking-specs-*.php and checks the brief's hard rules, printing one line per slug
 * and a failure count. Non-zero exit on failure.
 *
 * Usage: C:/xampp/php/php.exe tools/validate-banking-specs.php
 */

$banned = ['delve', 'landscape', 'robust', 'leverage', 'seamless', "in today's world",
    'it is worth noting', 'furthermore', 'moreover', 'ultimately', 'testament'];

$files = glob(__DIR__.'/data/banking-specs-*.php') ?: [];
$specs = [];
foreach ($files as $file) {
    foreach ((require $file) as $slug => $spec) {
        $specs[$slug] = $spec;
    }
}

$fail = 0;
$seen = [];
$totalAnswers = 0;
$totalReplies = 0;
$lenBuckets = ['short' => 0, 'mid' => 0, 'long' => 0];

foreach ($specs as $slug => $spec) {
    $problems = [];
    $answers = $spec['answers'] ?? [];
    $n = count($answers);
    $totalAnswers += $n;
    if ($n < 9 || $n > 16) {
        $problems[] = "answers=$n (need 9-16)";
    }
    foreach ($answers as $i => $a) {
        $totalReplies += count($a['r'] ?? []);
        if (count($a['r'] ?? []) < 1) {
            $problems[] = 'answer '.($i + 1).' has no reply';
        }
        $words = str_word_count($a['t']);
        if ($words < 45) {
            $lenBuckets['short']++;
        } elseif ($words <= 180) {
            $lenBuckets['mid']++;
        } elseif ($words <= 420) {
            $lenBuckets['long']++;
        } else {
            $problems[] = 'answer '.($i + 1).' is '.$words.' words (over 420)';
        }
    }
    $meta = (string) ($spec['meta'] ?? '');
    $metaLen = mb_strlen($meta);
    if ($metaLen < 140 || $metaLen > 158) {
        $problems[] = 'meta '.$metaLen.' chars (need 140-158)';
    }
    $kw = (string) ($spec['kw'] ?? '');
    if ($kw === '' || stripos($meta, $kw) === false) {
        $problems[] = 'primary keyword missing from meta';
    }
    $firstWords = implode(' ', array_slice(preg_split('/\s+/', (string) ($answers[0]['t'] ?? '')) ?: [], 0, 60));
    if ($kw !== '' && stripos($firstWords, $kw) === false) {
        $problems[] = 'primary keyword not in first answer first 60 words';
    }
    $topics = $spec['topics'] ?? [];
    $tags = $spec['tags'] ?? [];
    if (count($topics) < 2 || count($topics) > 4) {
        $problems[] = 'topics='.count($topics).' (need 2-4)';
    }
    if (count($tags) < 2 || count($tags) > 4) {
        $problems[] = 'tags='.count($tags).' (need 2-4)';
    }
    if (isset($seen[$slug])) {
        $problems[] = 'duplicate slug';
    }
    $seen[$slug] = true;

    foreach ($answers as $i => $a) {
        $paras = explode("\n", $a['t']);
        foreach ($paras as $p) {
            if (substr_count($p, '—') > 1) {
                $problems[] = 'answer '.($i + 1).' has two em dashes in one paragraph';
            }
        }
        $low = ' '.mb_strtolower($a['t']).' ';
        foreach ($banned as $word) {
            if (str_contains($low, ' '.$word.' ')) {
                $problems[] = 'answer '.($i + 1)." uses '{$word}'";
            }
        }
    }

    printf("%s %-70s an=%d rp=%d meta=%d %s\n", $problems === [] ? 'OK  ' : 'FAIL', $slug, $n,
        array_sum(array_map(static fn (array $x): int => count($x['r'] ?? []), $answers)),
        $metaLen, $problems === [] ? '' : '| '.implode('; ', array_unique($problems)));
    $fail += $problems === [] ? 0 : 1;
}

$total = max(1, $totalAnswers);
printf("\nspecs=%d answers=%d replies=%d | lengths short=%d(%.0f%%) mid=%d(%.0f%%) long=%d(%.0f%%)\n",
    count($specs), $totalAnswers, $totalReplies,
    $lenBuckets['short'], 100 * $lenBuckets['short'] / $total,
    $lenBuckets['mid'], 100 * $lenBuckets['mid'] / $total,
    $lenBuckets['long'], 100 * $lenBuckets['long'] / $total);
printf("%d slug(s) with problems\n", $fail);
exit($fail === 0 ? 0 : 1);
