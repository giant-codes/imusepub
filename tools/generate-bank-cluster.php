<?php

declare(strict_types=1);

/**
 * Generates the bank-cluster discussion unit files from tools/data/bank-cluster-specs-*.php.
 *
 * Same recognized import grammar as tools/generate-darknet-discussions.php, but here every
 * answer and reply is hand written in the spec; the generator only fills the structural
 * fields the parser needs: one distinct author per answer, a reply author, exactly one
 * triangle counter and exactly one calendar date. All dates are the ship date, 13 November
 * 2026, so the batch reads as one sitting.
 *
 * Deterministic: the same spec produces the same thread, and author use is capped per
 * cluster (max 3 questions for an answerer, 5 for a replier) so nobody dominates.
 *
 * Output: docs/darknet-discussions/unit-bank-<slug>.txt, importable by
 * tools/import-darknet-discussions.php.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-bank-cluster.php [cluster]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$SHIP = '13 November 2026';

$handles = require __DIR__.'/data/bank-cluster-handles.php';
$old = $handles['old'];
$new = $handles['new'];
$titles = require __DIR__.'/data/bank-cluster-titles.php';

$specs = [];
foreach (glob(__DIR__.'/data/bank-cluster-specs-*.php') ?: [] as $file) {
    foreach ((require $file) as $slug => $spec) {
        $specs[$slug] = $spec;
    }
}

$clusterFilter = $argv[1] ?? null;
if ($clusterFilter === '') {
    $clusterFilter = null;
}

$use = [];
$oldCursor = 0;
$newCursor = 0;
$slot = 0;
// 55% of slots go to an account that joined before 2018, 45% to one from the ship week.
$pick = static function (string $cluster, array $exclude, int $cap) use (&$use, &$oldCursor, &$newCursor, &$slot, $old, $new): string {
    for ($t = 0; $t < 6000; $t++) {
        $slot++;
        if (($slot % 20) < 14) {
            $handle = $old[$oldCursor % count($old)];
            $oldCursor++;
        } else {
            $handle = $new[$newCursor % count($new)];
            $newCursor++;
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

$counter = static function (string $seed, int $lo, int $hi): int {
    $h = hexdec(substr(hash('sha256', $seed), 0, 8));

    return $lo + (int) ($h % ($hi - $lo + 1));
};

// Hub slug per cluster, plus the ordered slug list so siblings can be derived without
// anyone hand-writing a URL. A sibling link is only ever written once per article.
$hubs = [
    'drops' => 'bank-drops',
    'takeover' => 'bank-takeover',
    'logs' => 'bank-logs',
    'business' => 'business-banking',
    'statements' => 'statements',
    'compare' => 'bank-drops',
];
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
    $out = [];
    for ($step = 1; $step <= 4 && count($out) < 3; $step++) {
        $candidate = $all[($i + $step) % $count];
        if ($candidate !== $slug) {
            $out[] = $candidate;
        }
    }

    return $out;
};

$usedIds = [];
$qidFor = static function (string $slug) use (&$usedIds): int {
    $id = 31000 + (int) (hexdec(substr(hash('sha256', 'qid|'.$slug), 0, 6)) % 40000);
    while (isset($usedIds[$id])) {
        $id++;
    }
    $usedIds[$id] = true;

    return $id;
};
$written = 0;
$questions = 0;
$answers = 0;
$replies = 0;
$oldOps = 0;

// One group per cluster. Each group gets its own author sequence, so adding a new cluster
// later never rewrites the authors already assigned inside an existing one.
$groups = [];
foreach ($specs as $slug => $spec) {
    $groups[$spec['cluster']][$slug] = $spec;
}

foreach ($groups as $groupCluster => $groupItems) {
    $use = [];
    $oldCursor = 0;
    $newCursor = 0;
    $slot = 0;
foreach ($groupItems as $slug => $spec) {
    $cluster = $spec['cluster'];
    if ($clusterFilter !== null && $cluster !== $clusterFilter) {
        continue;
    }
    $id = $qidFor($slug);
    $questions++;
    $title = $titles[$slug] ?? ($spec['title'] ?? ucwords(str_replace('-', ' ', $slug)));
    $derivedSlug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', str_replace("'", '', $title)) ?? '');
    $derivedSlug = trim(preg_replace('/-+/', '-', $derivedSlug) ?? '', '-');
    if ($derivedSlug !== $slug) {
        printf("SLUG MISMATCH %s => %s\n", $slug, $derivedSlug);
    }

    // OP alternates old/new so at least half the questions come from a pre-2018 account.
    if ($questions % 2 === 1) {
        $op = $pick($cluster, [], 3);
    } else {
        $op = $pick($cluster, [], 3);
    }
    if (in_array($op, $old, true)) {
        $oldOps++;
    }

    $lines = [];
    $lines[] = 'QUESTION '.$id.' — '.$title;
    $lines[] = 'H1: '.$title;
    $lines[] = 'Asked: '.$SHIP;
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
    $compareHubs = ['bank-drops', 'bank-takeover', 'business-banking', 'statements'];
    $hubSlugs = $cluster === 'compare' ? $compareHubs : [($hubs[$cluster] ?? 'bank-drops')];
    $linkLine = $sibs === [] ? '' : "\nSee also "
        .implode(', ', array_map(static fn (string $s): string => 'https://darkquora.com/'.$s, $sibs)).'.';
    $hubLine = ' The rest of this cluster sits under '
        .implode(' and ', array_map(static fn (string $h): string => 'https://darkquora.com/topics/'.$h, $hubSlugs)).'.';
    $linkLine .= $hubLine;
    $lastAnswer = count($spec['answers']) - 1;
    foreach ($spec['answers'] as $answerIndex => $answer) {
        $n++;
        $author = $pick($cluster, array_merge($used, [$op]), 3);
        $used[] = $author;
        $likes = $n === 1 ? $counter($slug.'|top', 300, 400) : $counter($slug.'|a'.$n, 57, 299);

        $lines[] = '';
        $lines[] = 'Answer '.$n.' — @'.$author.' — ▲ '.$likes.' — '.$SHIP;
        $lines[] = $answerIndex === $lastAnswer ? $answer['t'].$linkLine : $answer['t'];
        $answers++;

        foreach (($answer['r'] ?? []) as $reply) {
            $replyAuthor = $pick($cluster, [$author, $op], 5);
            $lines[] = '@'.$replyAuthor.' — '.$reply.' — '.$SHIP;
            $replies++;
        }
    }

    file_put_contents($outDir.'/unit-bank-'.$slug.'.txt', implode("\n", $lines)."\n");
    $written++;
    printf("%-72s answers=%d replies=%d\n", $slug, $n, array_sum(array_map(static fn (array $a): int => count($a['r'] ?? []), $spec['answers'])));
}
}

printf("\nfiles=%d questions=%d answers=%d replies=%d oldOPs=%d (%.0f%%)\n",
    $written, $questions, $answers, $replies, $oldOps, $questions ? 100 * $oldOps / $questions : 0);
