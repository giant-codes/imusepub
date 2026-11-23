<?php

declare(strict_types=1);

/**
 * Generates the banking-layer discussion unit files from tools/data/banking-specs-*.php.
 *
 * Same recognised import grammar as tools/generate-bank-cluster.php (the drops/takeover/logs
 * batch), but this layer spreads instead of piling onto one ship date: every question gets a
 * unique calendar date across 2026-01-02 .. 2026-11-13, every answer lands after its question
 * and every reply lands after its answer. Accounts that joined in the brief's 2026-11-06 ..
 * 2026-11-12 window may only appear on questions dated inside that window, so nothing answers
 * before its own join date; everything earlier draws from the pre-2018 pool.
 *
 * Deterministic: the same spec produces the same thread, the same dates and the same authors,
 * and author use is capped per cluster (3 answer slots, 5 reply slots) so nobody dominates.
 *
 * Output: docs/darknet-discussions/unit-banking-<slug>.txt, importable by
 * tools/import-darknet-discussions.php.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-banking-cluster.php [cluster]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';

$handles = require __DIR__.'/data/bank-cluster-handles.php';
$old = $handles['old'];
$new = $handles['new'];
$titles = require __DIR__.'/data/banking-titles.php';

$specs = [];
foreach (glob(__DIR__.'/data/banking-specs-*.php') ?: [] as $file) {
    foreach ((require $file) as $slug => $spec) {
        $specs[$slug] = $spec;
    }
}
ksort($specs);

$clusterFilter = $argv[1] ?? null;
if ($clusterFilter === '') {
    $clusterFilter = null;
}

// Cluster -> its own hub. Every article links its hub once and three cluster siblings.
$hubs = [
    'paypal' => 'banking-wallets',
    'wallets' => 'banking-wallets',
    'cashapp' => 'banking-wallets',
    'transfers' => 'banking-wallets',
    'issuer' => 'issuer-policy',
    'mfa' => 'two-factor-mfa',
    'hardware' => 'two-factor-mfa',
    'reuse' => 'two-factor-mfa',
    'leak' => 'two-factor-mfa',
    'number' => 'two-factor-mfa',
    'statements' => 'statements',
    'brokers' => 'osint',
    'liveness' => 'kyc',
    'shells' => 'business',
    'pig' => 'off-ramps',
    'dumps' => 'dumps',
    'disputes' => 'disputes',
    'offramp' => 'off-ramps',
    'walletosint' => 'osint',
    'network' => 'fingerprint',
];
// Clusters that also point at the bank-drops money layer.
$moneyLayer = ['wallets', 'cashapp', 'transfers', 'offramp', 'pig', 'paypal'];

$clusterSlugs = [];
foreach ($specs as $slug => $spec) {
    $clusterSlugs[$spec['cluster']][] = $slug;
}

$siblingsFor = static function (string $cluster, string $slug) use ($clusterSlugs): array {
    $all = $clusterSlugs[$cluster] ?? [];
    $count = count($all);
    if ($count < 2) {
        return [];
    }
    $i = array_search($slug, $all, true);
    $want = min(3, $count - 1);
    $out = [];
    for ($step = 1; $step <= 6 && count($out) < $want; $step++) {
        $candidate = $all[($i + $step) % $count];
        if ($candidate !== $slug && ! in_array($candidate, $out, true)) {
            $out[] = $candidate;
        }
    }

    return $out;
};

$allDays = static function (string $a, string $b): array {
    $out = [];
    $d = new DateTimeImmutable($a);
    $e = new DateTimeImmutable($b);
    while ($d <= $e) {
        $out[] = $d->format('Y-m-d');
        $d = $d->modify('+1 day');
    }

    return $out;
};
$seededShuffle = static function (array $a, string $seed): array {
    mt_srand((int) hexdec(substr(hash('sha256', $seed), 0, 8)));
    for ($i = count($a) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
    }
    mt_srand();

    return $a;
};
$pickDays = static function (string $a, string $b, int $n) use ($allDays, $seededShuffle): array {
    $pick = array_slice($seededShuffle($allDays($a, $b), 'days|'.$a.'|'.$b.'|'.$n), 0, $n);
    sort($pick);

    return $pick;
};

// 20% Jan-Apr, 30% May-Aug, 50% Sep-13 Nov, with the last eight dates pinned to the new-account window.
$dateWindow = array_merge(
    $pickDays('2026-01-02', '2026-04-30', 23),
    $pickDays('2026-05-01', '2026-08-31', 35),
    $pickDays('2026-09-01', '2026-11-05', 49),
    $allDays('2026-11-06', '2026-11-13'),
);
sort($dateWindow);
$NEW_FROM = '2026-11-06';

$order = $seededShuffle(array_keys($specs), 'banking-slugs|v1');
$dateFor = [];
// Even spacing over the window, so a partial batch still spans the year and the last slug
// lands inside the new-account window.
$n = count($order);
$lastIndex = count($dateWindow) - 1;
foreach ($order as $i => $slug) {
    $idx = $n <= 1 ? $lastIndex : (int) round($i * $lastIndex / ($n - 1));
    $dateFor[$slug] = $dateWindow[$idx];
}

$label = static fn (string $iso): string => (new DateTimeImmutable($iso))->format('j F Y');
$after = static fn (string $iso, int $k): string => (new DateTimeImmutable($iso))->modify('+'.$k.' day')->format('Y-m-d');
// Nothing may land after the window closes; same-day children still order by their time stamp.
const CAP = '2026-11-13';
$clamp = static fn (string $iso): string => $iso > CAP ? CAP : $iso;

$use = [];
$oldCursor = 0;
$newCursor = 0;
$slot = 0;
$pick = static function (string $cluster, array $exclude, int $cap, bool $allowNew) use (&$use, &$oldCursor, &$newCursor, &$slot, $old, $new): string {
    for ($t = 0; $t < 8000; $t++) {
        $slot++;
        if ($allowNew && ($slot % 5) < 2) {
            $handle = $new[$newCursor % count($new)];
            $newCursor++;
        } else {
            $handle = $old[$oldCursor % count($old)];
            $oldCursor++;
        }
        if (in_array($handle, $exclude, true)) {
            continue;
        }
        if (($use[$cluster][$handle] ?? 0) >= $cap) {
            continue;
        }
        $use[$cluster][$handle] = ($use[$cluster][$handle] ?? 0) + 1;

        return $handle;
    }

    return $exclude[0] ?? 'anonfallback';
};

$counter = static fn (string $seed, int $lo, int $hi): int => $lo + (int) (hexdec(substr(hash('sha256', $seed), 0, 8)) % ($hi - $lo + 1));

$id = 40000;
$written = $questions = $answers = $replies = 0;
$oldOps = 0;

foreach ($specs as $slug => $spec) {
    $cluster = $spec['cluster'];
    if ($clusterFilter !== null && $cluster !== $clusterFilter) {
        continue;
    }
    $id++;
    $questions++;
    $qIso = $dateFor[$slug];
    $allowNew = $qIso >= $NEW_FROM;

    $op = $pick($cluster, [], 3, $allowNew);
    if (in_array($op, $old, true)) {
        $oldOps++;
    }

    // The slug is always the title lowercased, punctuation stripped and hyphenated.
    $title = $titles[$slug] ?? ($spec['title'] ?? ucwords(str_replace('-', ' ', $slug)));
    $derivedSlug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', str_replace("'", '', $title)) ?? '');
    $derivedSlug = trim(preg_replace('/-+/', '-', $derivedSlug) ?? '', '-');
    if ($derivedSlug !== $slug) {
        printf("SLUG MISMATCH %s => %s\n", $slug, $derivedSlug);
    }

    $lines = [];
    $lines[] = 'QUESTION '.$id.' — '.$title;
    $lines[] = 'H1: '.$title;
    $lines[] = 'Asked: '.$label($qIso);
    $lines[] = 'Asked by: @'.$op;
    $lines[] = 'Slug: '.$slug;
    $lines[] = 'Meta title: '.$title;
    $lines[] = 'Meta description: '.$spec['meta'];
    $lines[] = 'Focus keyword: '.$spec['kw'];
    $lines[] = 'Topics: '.implode(',', $spec['topics']);
    $lines[] = 'Tags: '.implode(', ', $spec['tags']);
    $lines[] = 'Search intent: informational';
    $lines[] = 'Schema: QAPage, FAQPage';
    $lines[] = 'Source sites: cardingpioneers.com';
    $lines[] = '';
    $lines[] = $spec['body'];

    $used = [];
    $n = 0;
    $sibs = $siblingsFor($cluster, $slug);
    $link = $sibs === [] ? '' : "\nSee also "
        .implode(', ', array_map(static fn (string $s): string => 'https://darkquora.com/'.$s, $sibs))
        .'. The rest of this cluster sits under https://darkquora.com/topics/'.($hubs[$cluster] ?? 'banking-wallets').'.';
    if (in_array($cluster, $moneyLayer, true)) {
        $link .= ' The money side sits under https://darkquora.com/topics/bank-drops.';
    }

    // Longest answer carries the link line; answers get one to ten days of spacing.
    $lastAnswer = count($spec['answers']) - 1;
    foreach ($spec['answers'] as $answerIndex => $answer) {
        $n++;
        $author = $pick($cluster, array_merge($used, [$op]), 3, $allowNew);
        $used[] = $author;
        $likes = $n === 1 ? $counter($slug.'|top', 300, 400) : $counter($slug.'|a'.$n, 57, 299);
        $aIso = $clamp($after($qIso, 1 + $counter($slug.'|d'.$n, 0, 9)));

        $lines[] = '';
        $lines[] = 'Answer '.$n.' — @'.$author.' — ▲ '.$likes.' — '.$label($aIso);
        $lines[] = $answerIndex === $lastAnswer ? $answer['t'].$link : $answer['t'];
        $answers++;

        $r = 0;
        foreach (($answer['r'] ?? []) as $reply) {
            $r++;
            $replyAuthor = $pick($cluster, [$author, $op], 5, $allowNew);
            $rIso = $clamp($after($aIso, 1 + $counter($slug.'|r'.$n.'|'.$r, 0, 5)));
            $lines[] = '@'.$replyAuthor.' — '.$reply.' — '.$label($rIso);
            $replies++;
        }
    }

    file_put_contents($outDir.'/unit-banking-'.$slug.'.txt', implode("\n", $lines)."\n");
    $written++;
    printf("%-78s %s answers=%d replies=%d\n", $slug, $qIso, $n,
        array_sum(array_map(static fn (array $a): int => count($a['r'] ?? []), $spec['answers'])));
}

printf("\nfiles=%d questions=%d answers=%d replies=%d oldOPs=%d (%.0f%%) window=%s..%s\n",
    $written, $questions, $answers, $replies, $oldOps, $questions ? 100 * $oldOps / $questions : 0,
    $dateWindow[0], end($dateWindow));

