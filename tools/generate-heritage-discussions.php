<?php

declare(strict_types=1);

/**
 * Generates the "heritage" foundational discussion batch from tools/data/heritage-specs.txt.
 *
 * One discussion per spec line, dated on the spec date at day precision. The threads are built
 * to be era neutral on purpose: the question carries the date and the answers explain reasoning
 * rather than tool versions, so a thread dated 2003 still reads correctly decades later.
 * Titles and dates come straight from the editorial list, so a regeneration reproduces the same
 * archive, and a thread that is already imported is skipped by the importer.
 *
 * Output: docs/darknet-discussions/unit-heritage-<slug>.txt
 * Usage:  C:/xampp/php/php.exe tools/generate-heritage-discussions.php [limit]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$voice = require __DIR__.'/data/heritage-voice.php';
$specFile = __DIR__.'/data/heritage-specs.txt';
$limit = isset($argv[1]) ? (int) $argv[1] : 0;

$lines = [];
foreach (file($specFile) ?: [] as $raw) {
    $raw = trim($raw);
    if ($raw === '' || $raw[0] === '#') {
        continue;
    }
    $lines[] = $raw;
}
if ($limit > 0) {
    $lines = array_slice($lines, 0, $limit);
}

mt_srand(20032003);
$pick = static fn (array $pool): string => (string) $pool[mt_rand(0, count($pool) - 1)];
$shuffle = static function (array $items): array {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }

    return $items;
};
$stamp = static fn (int $ts): string => date('j F Y', $ts);
$wordTrim = static function (string $text, int $limit): string {
    $text = trim($text);
    if (mb_strlen($text) <= $limit) {
        return $text;
    }
    $cut = mb_substr($text, 0, $limit);
    $space = mb_strrpos($cut, ' ');

    return rtrim($space ? mb_substr($cut, 0, $space) : $cut, ' ,;:.');
};

// Believable handles, built once and shared by the whole series so the same voices recur the way
// regulars do on a long lived board.
$head = ['ghost', 'dark', 'cold', 'sock', 'drop', 'card', 'pixel', 'byte', 'hash', 'null', 'prime', 'proxy',
    'node', 'cache', 'shadow', 'signal', 'vector', 'matrix', 'optic', 'delta', 'atlas', 'orbit', 'cipher',
    'token', 'ledger', 'packet', 'kernel', 'daemon', 'shell', 'root', 'stack', 'thread', 'socket', 'buffer',
    'blind', 'swift', 'lucky', 'deep', 'wild', 'silver', 'copper', 'crimson', 'amber', 'grey', 'north',
    'south', 'urban', 'wired', 'fuzzy', 'clean', 'idle', 'fast', 'fresh', 'bold', 'quiet', 'wise', 'sharp',
    'drift', 'echo', 'lunar', 'solar', 'rust', 'glitch', 'vinyl', 'cobalt', 'onyx', 'sable', 'modem', 'serial',
    'floppy', 'beige', 'terminal', 'console', 'tower', 'router', 'binary', 'octet', 'hexdump', 'syntax'];
$tailWord = ['line', 'king', 'lord', 'hunter', 'wolf', 'fox', 'hawk', 'raven', 'bear', 'bull', 'shark', 'owl',
    'byte', 'code', 'dev', 'ops', 'man', 'kid', 'pro', 'ninja', 'pilot', 'rider', 'walker', 'keeper', 'trader',
    'broker', 'porter', 'courier', 'agent', 'boss', 'jr', 'x', 'z', 'one', 'two', 'nine'];
$regHandles = [];
foreach ($head as $h) {
    foreach ($tailWord as $t) {
        $regHandles[] = $h.$t;
    }
}
$regHandles = $shuffle(array_values(array_unique($regHandles)));
foreach ($regHandles as $i => $h) {
    if ($i % 3 !== 0) {
        $regHandles[$i] = $h.mt_rand(10, 99);
    }
}
$regHandles = array_values(array_unique($regHandles));

// Minted handles, reserved for the recent end of the archive so their first post looks like a
// recent join rather than a twenty year old one.
$freshA = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra', 'quartz',
    'talon', 'vega', 'lyra', 'orion', 'hazel', 'jasper', 'maple', 'nimbus', 'summit', 'willow', 'yarrow',
    'zephyr', 'basalt', 'cinder', 'fjord', 'glacier', 'harbor', 'iris', 'juniper', 'kelp', 'lagoon', 'moss',
    'opal', 'petrel', 'quay', 'reef', 'thistle', 'umbra', 'verdant', 'wisp', 'xenon', 'yonder', 'zircon',
    'aether', 'birch', 'clover', 'eclipse', 'gale', 'hollow'];
$freshB = ['byte', 'loop', 'mesh', 'gate', 'port', 'relay', 'spool', 'trace', 'vault', 'wire', 'knot', 'ridge',
    'peak', 'crest', 'drift', 'forge', 'anvil', 'scale', 'shard', 'ledge', 'path', 'trail', 'probe', 'grid',
    'flux', 'core', 'stone', 'brook', 'field', 'mill'];
$freshHandles = [];
foreach ($freshA as $a) {
    foreach ($freshB as $b) {
        $freshHandles[] = $a.$b;
    }
}
$freshHandles = $shuffle(array_values(array_unique($freshHandles)));
$anonHandles = ['anon', 'anonymous', 'nobody', 'whoami', 'nullptr', 'redacted', 'incognito', 'void', 'masked',
    'no_one', 'nothere', 'hidden', 'stranger', 'unnamed', 'alias', 'lurker', 'guest', 'quiet_one',
    'deleteduser', 'seen_nothing', 'offgrid', 'null_user'];

$sites = ['cardexmarket.shop', 'cardinglegend.is', 'cardingpioneers.com', 'thepickupdiary.com'];
$periods = ['a week', 'two weeks', 'a month', 'ten days', 'three weeks', 'a fortnight', 'a year'];
$countries = ['the US', 'the UK', 'Canada', 'Australia', 'Germany', 'France', 'Japan', 'Brazil', 'India',
    'the Netherlands'];
$amounts = ['$20', '$40', '$75', '$120', '$200', '$350'];
$replyKinds = ['agree', 'agree', 'agree', 'add', 'add', 'add', 'ask', 'ask', 'ask', 'experience', 'experience',
    'correct', 'warn', 'story', 'meta', 'meta', 'short', 'short', 'short', 'shop'];
$works = [
    'Yes, that is what I meant, thanks for clarifying.',
    'Fair correction, I will adjust my notes.',
    'Good question, and the answer is the boring step you skipped.',
    'That matches my own log, thanks for adding it.',
    'Not quite what I meant, but you are right on the ordering.',
    'Agreed, and the date caveat belongs on top of it.',
    'I tested that part twice and it held both times.',
    'The other variable matters more than the one you changed.',
];

$totals = ['files' => 0, 'answers' => 0, 'replies' => 0];
$warnings = [];
$seenSlug = [];

foreach ($lines as $specIndex => $spec) {
    $field = explode('|', $spec);
    $specDate = null;
    if (count($field) === 8 && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $field[7]))) {
        $specDate = trim((string) $field[7]);
        $field = array_slice($field, 0, 7);
    }
    if (count($field) === 7) {
        $field = array_merge(array_slice($field, 0, 5), [$field[4]], explode(',', $field[5], 2), [$field[6]]);
    }
    if (count($field) !== 9) {
        $warnings[] = 'spec row '.($specIndex + 1).' has '.count($field).' fields';
        continue;
    }
    [$slug, $title, $question, $topics, $product, $subject, $termX, $termY] = $field;
    if ($slug === '' || $title === '' || $question === '') {
        $warnings[] = 'spec '.$slug.' is incomplete';
        continue;
    }
    if (isset($seenSlug[$slug])) {
        $warnings[] = 'duplicate slug '.$slug;
    }
    $seenSlug[$slug] = true;

    // The editorial date is the spine of the thread. A row without one still gets a stable date.
    $qTs = $specDate !== null ? (int) strtotime($specDate.' 09:00') : 0;
    if ($qTs === 0) {
        $qTs = (int) strtotime('2003-03-01 09:00') + (crc32('dq-heritage|'.$slug) % (22 * 365)) * 86400;
    }
    $year = (int) date('Y', $qTs);
    $recent = $year >= 2020;

    mt_srand(crc32($slug));
    $tags = implode(', ', array_values(array_unique(array_filter(array_map('trim',
        explode(',', $topics.', the reasoning, archive'))))));
    $slots = ['{P}' => $product, '{T}' => $subject, '{X}' => $termX, '{Y}' => $termY, '{YEAR}' => (string) $year];
    $slotsForLine = static function () use ($periods, $countries, $amounts): array {
        return ['{DAYS}' => $periods[mt_rand(0, count($periods) - 1)],
            '{CTRY}' => $countries[mt_rand(0, count($countries) - 1)],
            '{AMT}' => $amounts[mt_rand(0, count($amounts) - 1)]];
    };
    $fill = static function (string $template, string $shop, array $extra = []) use ($slots): string {
        $out = strtr($template, $extra + $slots + ['{SHOP}' => $shop]);
        $out = preg_replace('/\s{2,}/', ' ', $out) ?? $out;
        $out = trim(str_replace([' ,', ' .'], [',', '.'], $out));
        // Sentence case, so a lower case subject never follows a full stop.
        $out = preg_replace_callback('/(^|[.!?]\s+)(\p{Ll})/u',
            static fn (array $m): string => $m[1].mb_strtoupper($m[2], 'UTF-8'), $out) ?? $out;
        // The importer reserves QUESTION and Answer <n> as boundary openers.
        if (preg_match('/^(?:QUESTION\b|Answer[ \t]+[0-9]+\b)/i', $out) === 1) {
            $out = mb_strtolower(mb_substr($out, 0, 1), 'UTF-8').mb_substr($out, 1);
        }

        return $out;
    };

    $used = [];
    $pickAuthor = static function () use (&$used, $regHandles, $freshHandles, $anonHandles, $recent): string {
        for ($try = 0; $try < 60; $try++) {
            $roll = mt_rand(0, 99);
            // Minted handles only appear on recent threads, so their first post reads as a recent join.
            if ($recent && $roll < 42) {
                $name = $freshHandles[mt_rand(0, count($freshHandles) - 1)];
            } elseif ($roll > 96) {
                $name = $anonHandles[mt_rand(0, count($anonHandles) - 1)];
            } else {
                $name = $regHandles[mt_rand(0, count($regHandles) - 1)];
            }
            if (! isset($used[$name])) {
                $used[$name] = true;

                return $name;
            }
        }

        return $regHandles[mt_rand(0, count($regHandles) - 1)];
    };

    $shop = 'https://'.(mt_rand(0, 1) === 1 ? $sites[mt_rand(0, 3)] : $voice['shops'][mt_rand(0, count($voice['shops']) - 1)]).'';

    $out = [];
    $out[] = 'QUESTION '.(400000 + $specIndex).' — '.rtrim($title, '?');
    $out[] = 'H1: '.$title;
    $out[] = 'Asked: '.$stamp($qTs);
    $out[] = 'Asked by: @'.$pickAuthor();
    $out[] = 'Slug: '.$slug;
    $out[] = 'Meta title: '.$title;
    $out[] = 'Meta description: '.$wordTrim($question, 158);
    $out[] = 'Focus keyword: '.str_replace('-', ' ', $slug);
    $out[] = 'Topics: '.$topics;
    $out[] = 'Tags: '.$tags;
    $out[] = 'Search intent: informational';
    $out[] = 'Schema: QAPage, FAQPage';
    $out[] = 'Source sites: '.$sites[mt_rand(0, count($sites) - 1)];
    $out[] = '';
    $out[] = $question;
    $out[] = '';
    $out[] = 'Asked in '.date('F Y', $qTs).'. Answering for the people who find this later, so the reasoning matters more than the tooling of the day.';
    $out[] = '';

    $answerCount = mt_rand(10, 16);
    $angleKeys = array_keys($voice['angles']);
    $reserved = ['define', 'closing', 'shop'];
    $middle = $shuffle(array_values(array_diff($angleKeys, $reserved)));
    $need = max($answerCount - 2, 1);
    $middlePool = $middle;
    while (count($middlePool) < $need) {
        $middlePool = array_merge($middlePool, $shuffle(array_values(array_diff($angleKeys, $reserved))));
    }
    $plan = array_merge(['define'], array_slice($middlePool, 0, $need));
    if (mt_rand(0, 99) < 70) {
        $plan[] = 'shop';
    }
    $plan[] = 'closing';

    // Older threads have had longer to gather likes, which is how any real board looks.
    $ageYears = max(0, (int) floor((time() - $qTs) / 31536000));
    $likeBase = min(180, 9 * $ageYears);

    // Answers land over the following weeks and replies trail each answer.
    $planCount = count($plan);
    $spanDays = mt_rand(9, 25);
    $repliesWritten = 0;
    foreach ($plan as $answerIndex => $angle) {
        $aug = 'https://'.$sites[mt_rand(0, 3)].'';
        $frac = $planCount > 1 ? $answerIndex / ($planCount - 1) : 0.0;
        $dayOff = (int) round($frac * $spanDays) + ($answerIndex > 1 && mt_rand(0, 99) < 30 ? 1 : 0);
        $aTs = $qTs + $dayOff * 86400;
        $author = $pickAuthor();

        $target = $answerIndex === 0 ? mt_rand(5, 7) : mt_rand(3, 6);
        $bodyLines = [];
        $addLine = static function (string $line) use (&$bodyLines): void {
            if ($line !== '' && ! in_array($line, $bodyLines, true)) {
                $bodyLines[] = $line;
            }
        };
        if ($answerIndex === 0) {
            $definitions = $shuffle($voice['angles']['define']);
            $addLine($fill($definitions[0], $shop, $slotsForLine()));
            $addLine($fill($definitions[1] ?? $definitions[0], $shop, $slotsForLine()));
        } else {
            $addLine($fill($voice['angles'][$angle][mt_rand(0, count($voice['angles'][$angle]) - 1)], $shop, $slotsForLine()));
        }
        $addLine($fill($voice['support'][mt_rand(0, count($voice['support']) - 1)], $shop, $slotsForLine()));
        $addLine($fill(mt_rand(0, 1) === 1
            ? $voice['caveat'][mt_rand(0, count($voice['caveat']) - 1)]
            : $voice['tip'][mt_rand(0, count($voice['tip']) - 1)], $shop, $slotsForLine()));
        for ($try = 0; $try < 30 && count($bodyLines) < $target; $try++) {
            $addLine($fill(mt_rand(0, 1) === 1
                ? $voice['support'][mt_rand(0, count($voice['support']) - 1)]
                : $voice['tip'][mt_rand(0, count($voice['tip']) - 1)], $shop, $slotsForLine()));
        }

        $out[] = 'Answer '.($answerIndex + 1).' — @'.$author.' — ▲ '.(mt_rand(11, 71) + $likeBase).' — '.$stamp($aTs);
        foreach ($bodyLines as $bodyLine) {
            $out[] = $bodyLine;
        }
        $out[] = '';

        $replyCount = mt_rand(10, 16);
        $rTs = $aTs;
        $threadSeen = [$author => true];
        for ($r = 0; $r < $replyCount; $r++) {
            $kind = $replyKinds[mt_rand(0, count($replyKinds) - 1)];
            if (mt_rand(0, 99) < 12) {
                $replyAuthor = $author;
                $replyBody = $fill($works[mt_rand(0, count($works) - 1)], $shop, $slotsForLine());
            } else {
                $replyAuthor = mt_rand(0, 99) < 20 ? (string) array_rand($threadSeen) : $pickAuthor();
                $threadSeen[$replyAuthor] = true;
                $replyBody = $fill($voice['replies'][$kind][mt_rand(0, count($voice['replies'][$kind]) - 1)], $shop, $slotsForLine());
                if (mt_rand(0, 99) < 18) {
                    $extra = $fill($voice['support'][mt_rand(0, count($voice['support']) - 1)], $shop, $slotsForLine());
                    if ($extra !== $replyBody) {
                        $replyBody .= ' '.$extra;
                    }
                }
            }
            $rTs += ($r === 0 ? mt_rand(1, 3) : mt_rand(0, 2)) * 86400;
            if ($rTs > $aTs + 20 * 86400) {
                $rTs = $aTs + 20 * 86400;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $repliesWritten++;
        }
        $out[] = '';
    }

    $text = implode("\n", $out)."\n";
    // Bare domains in the metadata become full URLs, already prefixed ones are left alone.
    $text = preg_replace('~(?<![@/:.a-z0-9-])(cardexmarket\.shop|cardinglegend\.is|cardingpioneers\.com|thepickupdiary\.com)(?![./])~',
        'https://$1', $text) ?? $text;
    file_put_contents($outDir.'/unit-heritage-'.$slug.'.txt', $text);
    $totals['files']++;
    $totals['answers'] += $planCount;
    $totals['replies'] += $repliesWritten;
}

printf("generated files=%d answers=%d replies=%d\n", $totals['files'], $totals['answers'], $totals['replies']);
$warnings = array_values(array_unique($warnings));
foreach (array_slice($warnings, 0, 20) as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}
echo 'warnings: ', count($warnings), PHP_EOL;
