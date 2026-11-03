<?php

declare(strict_types=1);

/**
 * Generates natural dark web discussion unit files from the authored specs.
 *
 * Output lands in docs/darknet-discussions/unit-NNN-<slug>.txt in the project's own
 * recognized import grammar, so tools/import-darknet-discussions.php can insert it.
 * Deterministic: the same spec always produces the same thread.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-darknet-discussions.php [limit]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$gv = require __DIR__.'/data/darknet-discussion-voice.php';
$cv = require __DIR__.'/data/cardex-voice.php';
$hv = require __DIR__.'/data/hacking-voice.php';
$kv = require __DIR__.'/data/crypto-voice.php';
$dv = require __DIR__.'/data/darknet-voice.php';
$cc = require __DIR__.'/data/carding-voice.php';
$voice = $gv;
$specFile = __DIR__.'/data/darknet-discussion-specs.txt';
$limit = isset($argv[1]) ? (int) $argv[1] : 0;

$cardexSpecFile = __DIR__.'/data/cardex-specs.txt';
$hackSpecFile = __DIR__.'/data/hacking-specs.txt';
$cryptoSpecFile = __DIR__.'/data/crypto-specs.txt';
$nextSpecFile = __DIR__.'/data/next-specs.txt';
$cardingSpecFile = __DIR__.'/data/carding-specs.txt';
$seoSpecFile = __DIR__.'/data/carding-seo-specs.txt';
$lines = [];
foreach ([$specFile, $cardexSpecFile, $hackSpecFile, $cryptoSpecFile, $nextSpecFile, $cardingSpecFile, $seoSpecFile] as $specPath) {
    foreach (file($specPath) ?: [] as $rawLine) {
        $rawLine = trim($rawLine);
        if ($rawLine === '' || $rawLine[0] === '#') {
            continue;
        }
        $lines[] = $rawLine;
    }
}
if ($limit > 0) {
    $lines = array_slice($lines, 0, $limit);
}

mt_srand(20152016);
$pick = static fn (array $pool): string => (string) $pool[mt_rand(0, count($pool) - 1)];
$shuffle = static function (array $items): array {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }

    return $items;
};

// A believable handle pool, built once and shared across the whole series.
$prefixes = ['ghost', 'dark', 'cold', 'bin', 'sock', 'drop', 'card', 'emv', 'crypto', 'night', 'silent', 'iron',
    'neo', 'pixel', 'byte', 'hash', 'null', 'zero', 'prime', 'static', 'proxy', 'node', 'cache', 'quantum',
    'shadow', 'signal', 'vector', 'matrix', 'optic', 'delta', 'atlas', 'orbit', 'cipher', 'token', 'block',
    'ledger', 'packet', 'kernel', 'daemon', 'shell', 'root', 'stack', 'thread', 'socket', 'buffer', 'blind',
    'swift', 'lucky', 'mad', 'deep', 'wild', 'silver', 'copper', 'crimson', 'amber', 'grey', 'north', 'south',
    'urban', 'wired', 'fuzzy', 'clean', 'busy', 'idle', 'fast', 'hard', 'fresh', 'bold', 'quiet', 'wise',
    'sharp', 'drift', 'echo', 'lunar', 'solar', 'rust', 'glitch', 'vinyl', 'cobalt', 'onyx', 'sable'];
$suffixes = ['line', 'king', 'lord', 'master', 'hunter', 'wolf', 'fox', 'hawk', 'raven', 'bear', 'bull', 'shark',
    'owl', 'byte', 'code', 'dev', 'ops', 'man', 'kid', 'pro', 'ninja', 'pilot', 'rider', 'walker', 'keeper',
    'trader', 'dealer', 'broker', 'banker', 'porter', 'courier', 'agent', 'boss', 'jr', 'x', 'z'];
$handles = [];
foreach ($prefixes as $p) {
    foreach ($suffixes as $s) {
        $handles[] = $p.$s;
    }
}
$handles = $shuffle(array_values(array_unique($handles)));
$handles = array_slice($handles, 0, 1600);
foreach ($handles as $i => $handle) {
    if ($i % 3 === 0) {
        $handles[$i] = $handle.mt_rand(1, 999);
    }
}
// The handles already used by the hand written first discussion stay in the community.
$handles = array_values(array_unique(array_merge($handles, [
    'ghostline', 'nkvd1', 'dropking', 'binwizard', 'sockscity', 'darkmatter', 'coldcash', 'mrsocks', 'platinumbin',
    'zerocool', 'tbond', 'h4ckb0y', 'lexuslfa', 'cashoutpro', 'redpanda', 'northface', 'blackbox9', 'silverkey',
    'bitsnbytes', 'noobslayer17', 'quietstorm', 'dropzone', 'magstripe', 'emvjunior', 'otpman', 'fullzman',
    'vendorfraud', 'escrowlady', 'shopcheck', 'antidetect', 'fingerprint_01', 'avspro', 'avs_king', 'giftcardguru',
    'paypalplug', 'wu_sender', 'mgstation', 'venmoqueen', 'zellezone', 'swifter', 'amexgold', 'discoverme',
    'wellsguy', 'chaseboss', 'citifin', 'hsbc_dubai', 'barclays_uk', 'simfarm', 'cryptowallet', 'kycbypass',
    'proxystack', 'blindspot', 'ghostdrop', 'parcelman', 'boxcar', 'courier77', 'suitealert', 'hicoreader',
    'msr206', 'emvwriter', 'x2smartcard', 'jcop_tool', 'atr_changer', 'skimmerking', 'dumpwithpin', 'pin101',
    'nonvbvbaby', 'vbvnoob', 'cashapp_ke', 'revolut_uk', 'dnsleak', 'webrtcleak', 'cachebust', 'ratelimiter',
])));

$amounts = ['$25', '$40', '$60', '$80', '$120', '$150', '$200', '$10'];
$hackAmounts = ['$40k', '$90k', '$250k', '$2.4m', '$41m', '$100m', '$190m', '$280m', '$326m', '$534m', '$611m', '$1.5bn'];
$cardingAmounts = ['$150', '$350', '$600', '$900', '$1.2k', '$2.5k', '$6k', '$14k'];
$periods = ['a week', 'two weeks', 'a month', 'ten days', 'three weeks', 'a fortnight'];
$countries = ['US', 'UK', 'Canadian', 'Australian', 'German', 'French', 'Japanese', 'Brazilian', 'Indian', 'Dutch'];
$sites = ['cardingclub.ru', 'cardinglegend.is', 'cardingpioneers.com', 'cardexmarket.shop', 'thepickupdiary.com'];

$day = 86400;
$qStart = strtotime('2015-01-05 09:00');
$qEnd = strtotime('2016-05-31 09:00');
$hardEnd = strtotime('2016-12-28 18:00');
$hackStart = strtotime('2016-02-01 09:00');
$hackHardEnd = strtotime('2026-10-24 18:00');
$anonHandles = ['anon', 'anonymous', 'nobody', 'whoami', 'nullptr', '0xdead', 'a_n_o_n', 'ghost404',
    'null_user', 'redacted', 'incognito', 'unknown_user', 'void', 'masked', 'anon_7f3a', 'x_anon_x',
    'no_one', 'nothere', 'hidden', 'grey_h4t', 'anon1337', 'n0body', 'user_null', 'deleteduser',
    'root', 'toor', 'idk_who', 'stranger', 'unnamed', 'anon_ke', 'xx_anon_xx', 'quiet_one',
    'seen_nothing', 'alias', 'handle_99', 'anon_z', 'just_lurking', 'offgrid', 'sudo_me', 'anon_004'];
$stamp = static fn (int $ts): string => date('j F Y', $ts);

$authorVoice = [
    'Yes, that is exactly what I meant, thanks for clarifying.',
    'Correct, and the second attempt is where it usually breaks.',
    'Good question, I keep separate profiles for exactly that reason.',
    'That matches my own sheet, thanks for adding it.',
    'Not quite what I meant, but you are right on the amount point.',
    'Agreed, and I would add the date caveat on top of it.',
    'I tested that part twice and it held both times.',
    'Fair correction, I will adjust my notes.',
    'The other variable matters more than the one you changed.',
    'Right, and it gets worse on cross border orders.',
];

$replyKindsGeneric = ['agree', 'agree', 'agree', 'add', 'add', 'add', 'ask', 'ask', 'ask', 'short', 'short',
    'experience', 'correct', 'meta', 'shop'];
$replyKindsCardex = ['vouch', 'vouch', 'copped', 'copped', 'ask', 'ask', 'warn', 'price', 'price',
    'alt', 'alt', 'review', 'review', 'meta', 'short', 'short', 'short'];
$replyKindsHack = ['pro', 'pro', 'pro', 'answer', 'ask', 'ask', 'correct', 'war', 'tool', 'tool',
    'warn', 'opsec', 'meta', 'short', 'short'];
$replyKindsCrypto = ['pro', 'pro', 'answer', 'answer', 'ask', 'ask', 'correct', 'degen', 'gm', 'tool',
    'tool', 'warn', 'scam', 'opsec', 'meta', 'short', 'short'];
$replyKindsDark = ['pro', 'pro', 'answer', 'answer', 'ask', 'ask', 'correct', 'vibe', 'vibe', 'tool',
    'tool', 'warn', 'opsec', 'meta', 'meta', 'short', 'short'];
$replyKindsCarding = ['pro', 'pro', 'veteran', 'answer', 'answer', 'ask', 'ask', 'correct', 'tools', 'tools',
    'price', 'warn', 'log', 'drop', 'shop', 'meta', 'add', 'short', 'short'];
$replyKinds = $replyKindsGeneric;

$totals = ['files' => 0, 'answers' => 0, 'replies' => 0, 'shopAnswers' => 0, 'shopReplies' => 0];
$warnings = [];

foreach ($lines as $specIndex => $spec) {
    $field = explode('|', $spec);
    if (count($field) === 7) {
        $field = array_merge(array_slice($field, 0, 5), [$field[4]], explode(',', $field[5], 2), [$field[6]]);
    }
    if (count($field) === 8) {
        $field = array_merge(array_slice($field, 0, 6), explode(',', $field[6], 2), [$field[7]]);
    }
    if (count($field) === 9) {
        // Cardex rows carry a trailing real price field.
        $field = array_merge(array_slice($field, 0, 6), explode(',', $field[6], 2), [$field[7]], [$field[8]]);
    }
    $priceField = '';
    if (count($field) === 10) {
        $priceField = trim((string) $field[9]);
        $field = array_slice($field, 0, 9);
    }
    if (count($field) !== 9) {
        $warnings[] = 'spec row '.($specIndex + 2).' has '.count($field).' fields';
        continue;
    }
    [$slug, $title, $question, $topics, $product, $subject, $termX, $termY, $shopFlag] = $field;
    if ($slug === '' || $title === '' || $question === '') {
        $warnings[] = "spec {$slug} is incomplete";
        continue;
    }

    $mode = strtolower(trim($shopFlag));
    $cardex = $mode === 'c';
    $hackMode = $mode === 'h';
    $cryptoMode = $mode === 'k';
    $darkMode = $mode === 'd';
    $cardingMode = $mode === 'g';
    $forumMode = $hackMode || $cryptoMode || $darkMode || $cardingMode;
    $anonChance = $cardingMode ? 25 : 40;
    mt_srand(crc32($slug));
    $hasShop = in_array($mode, ['y', 'c', 'h', 'k', 'd', 'g'], true) && $product !== '';
    $voice = $cardingMode ? array_merge($gv, $cc)
        : ($darkMode ? array_merge($gv, $dv)
            : ($cryptoMode ? array_merge($gv, $kv)
                : ($cardex ? array_merge($gv, $cv) : ($hackMode ? array_merge($gv, $hv) : $gv))));
    $replyKinds = $cardingMode ? $replyKindsCarding
        : ($darkMode ? $replyKindsDark
            : ($cryptoMode ? $replyKindsCrypto
                : ($cardex ? $replyKindsCardex : ($hackMode ? $replyKindsHack : $replyKindsGeneric))));
    $yearText = $forumMode && preg_match('/^\d{4}$/', $priceField) === 1 ? $priceField : '';
    $priceText = ($priceField !== '' && $yearText === '') ? $priceField
        : $pick($forumMode ? ['$120', '$180', '$250', '$350', '$450'] : ['$150', '$200', '$250', '$350', '$450']);
    $slots = ['{P}' => $product, '{T}' => $subject, '{X}' => $termX, '{Y}' => $termY];

    $fill = static function (string $template, string $shop, array $extra = []) use ($slots): string {
        $out = strtr($template, $extra + $slots + ['{SHOP}' => $shop]);
        $out = preg_replace('/\s{2,}/', ' ', $out) ?? $out;
        $out = trim(str_replace([' ,', ' .'], [',', '.'], $out));
        // Sentence case, so a lower case subject never follows a full stop.
        $out = preg_replace_callback('/(^|[.!?]\s+)(\p{Ll})/u',
            static fn (array $m): string => $m[1].mb_strtoupper($m[2], 'UTF-8'), $out) ?? $out;
        // The importer reserves lines starting with QUESTION or Answer <n> as boundaries.
        if (preg_match('/^(?:QUESTION\b|Answer[ \t]+[0-9]+\b)/i', $out) === 1) {
            $out = mb_strtolower(mb_substr($out, 0, 1), 'UTF-8').mb_substr($out, 1);
        }

        return $out;
    };
    $wordTrim = static function (string $text, int $limit): string {
        $text = trim($text);
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $cut = mb_substr($text, 0, $limit);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space ? mb_substr($cut, 0, $space) : $cut, ' ,;:.');
    };
    $slotsForLine = static function () use ($amounts, $hackAmounts, $cardingAmounts, $periods, $countries, $pick, $cardex, $hackMode, $cryptoMode, $darkMode, $cardingMode, $forumMode, $cv, $hv, $kv, $dv, $cc, $priceText, $yearText, $anonHandles): array {
        $line = ['{AMT}' => $pick($cardingMode ? $cardingAmounts : ($forumMode ? $hackAmounts : $amounts)), '{DAYS}' => $pick($periods), '{CTRY}' => $pick($countries), '{PRICE}' => $priceText, '{YEAR}' => $yearText];
        if ($cardex || $forumMode) {
            $shopDomain = $cardingMode ? $cc['shop'] : ($cardex ? $cv['shop'] : ($hackMode ? $hv['shop'] : ($cryptoMode ? $kv['shop'] : $dv['shop'])));
            $altDomain = $cardingMode ? $cc['altShop'] : ($cardex ? $cv['altShop'] : ($hackMode ? $hv['altShop'] : ($cryptoMode ? $kv['altShop'] : $dv['altShop'])));
            $line['{SHOP}'] = mt_rand(0, 1) === 1 ? 'https://'.$shopDomain.'/' : $shopDomain;
            $line['{ALT}'] = mt_rand(0, 1) === 1 ? 'https://'.$altDomain.'/' : $altDomain;
        }
        if ($forumMode) {
            $line['{ANON}'] = $pick($anonHandles);
        }

        return $line;
    };

    $answerCount = mt_rand(13, 26);
    $angleKeys = array_keys($voice['angles']);
    $firstAngle = $cardex ? 'what' : 'define';
    $useShopAngle = $hasShop && ! $cardex && ! $forumMode;
    $reserved = $useShopAngle ? [$firstAngle, 'closing', 'shop'] : [$firstAngle, 'closing'];
    $middle = $shuffle(array_values(array_diff($angleKeys, $reserved)));
    $need = max($answerCount - 2 - ($useShopAngle ? 1 : 0), 1);
    $plan = array_merge([$firstAngle], array_slice($middle, 0, $need));
    if ($useShopAngle) {
        $plan[] = 'shop';
    }
    $plan[] = 'closing';

    if ($cardingMode) {
        // A long running board: the carding series spans a decade of forum history.
        $winStart = strtotime('2015-01-05 09:00');
        $winEnd = strtotime('2024-11-20 09:00');
        $qCeiling = min($winEnd, $winEnd - 25 * $day - $answerCount * 11 * $day);
        $qTs = mt_rand($winStart, max($winStart + $day, $qCeiling));
        $winHard = strtotime('2025-09-30 18:00');
    } elseif ($forumMode) {
        $winStart = $hackStart;
        $winEnd = $hackHardEnd;
        if ($yearText !== '') {
            $winStart = max(strtotime(((int) $yearText + 1).'-02-01 09:00'), $hackStart);
            $winEnd = min(strtotime(((int) $yearText + 3).'-10-01 09:00'), $hackHardEnd);
        } elseif (mt_rand(0, 100) < 45) {
            $winStart = strtotime('2025-01-05 09:00');
            $winEnd = strtotime('2026-10-20 09:00');
        } else {
            $winEnd = strtotime('2024-12-20 09:00');
        }
        $qCeiling = min($winEnd, $hackHardEnd - 25 * $day - $answerCount * 11 * $day);
        $qTs = mt_rand($winStart, max($winStart + $day, $qCeiling));
        $winHard = $hackHardEnd;
    } else {
        $qTs = mt_rand($qStart, min($qEnd, $hardEnd - 25 * $day - $answerCount * 11 * $day));
        $winHard = $hardEnd;
    }
    $used = [];
    $nextAuthor = static function () use (&$handles, &$used, $pick, $forumMode, $anonHandles, $anonChance): string {
        for ($try = 0; $try < 40; $try++) {
            $name = ($forumMode && mt_rand(0, 100) < $anonChance) ? $pick($anonHandles) : $pick($handles);
            if (! isset($used[$name])) {
                $used[$name] = true;

                return $name;
            }
        }

        return $pick($handles);
    };

    $out = [];
    $out[] = 'QUESTION '.($specIndex + 9002).' — '.rtrim($title, '?');
    $out[] = 'H1: '.$title;
    $out[] = 'Asked: '.$stamp($qTs);
    $out[] = 'Asked by: '.$nextAuthor();
    $out[] = 'Slug: '.$slug;
    $out[] = 'Meta title: '.$title;
    $out[] = 'Meta description: '.$wordTrim($question, 158);
    $out[] = 'Focus keyword: '.str_replace('-', ' ', $slug);
    $out[] = 'Topics: '.$topics;
    $out[] = 'Tags: '.implode(', ', array_values(array_unique(array_filter(array_map('trim', explode(',', $topics.', carding, dark web'))))));
    $out[] = 'Search intent: informational';
    $out[] = 'Schema: QAPage, FAQPage';
    $out[] = 'Source sites: '.$sites[mt_rand(0, count($sites) - 1)];
    $out[] = '';
    $out[] = $question;
    $out[] = '';

    $aTs = $qTs;
    $rTs = $qTs;
    $repliesWritten = 0;
    foreach ($plan as $answerIndex => $angle) {
        $aTs += mt_rand(2, 16) * $day;
        if ($aTs > $winHard - 25 * $day) {
            $aTs = $winHard - 25 * $day;
        }
        $author = $nextAuthor();
        if (! $hasShop) {
            $shopText = '';
        } elseif ($cardex || $forumMode) {
            $domain = $cardingMode ? $cc['shop'] : ($cardex ? $cv['shop'] : ($hackMode ? $hv['shop'] : ($cryptoMode ? $kv['shop'] : $dv['shop'])));
            $shopText = mt_rand(0, 1) === 1 ? 'https://'.$domain.'/' : $domain;
        } else {
            $shopText = mt_rand(0, 1) === 1 ? 'https://'.$pick($gv['shops']).'/' : $pick($gv['shops']);
        }

        $target = $answerIndex === 0 ? mt_rand(5, 7) : mt_rand(3, 6);
        $bodyLines = [];
        $addLine = static function (string $line) use (&$bodyLines): void {
            if ($line !== '' && ! in_array($line, $bodyLines, true)) {
                $bodyLines[] = $line;
            }
        };
        if ($answerIndex === 0) {
            $definitions = $shuffle($voice['angles'][$firstAngle]);
            $addLine($fill($definitions[0], $shopText, $slotsForLine()));
            $addLine($fill($definitions[1] ?? $definitions[0], $shopText, $slotsForLine()));
        } else {
            $addLine($fill($pick($voice['angles'][$angle]), $shopText, $slotsForLine()));
        }
        $addLine($fill($pick($voice['support']), $shopText, $slotsForLine()));
        $addLine($fill(mt_rand(0, 1) === 1 ? $pick($voice['caveat']) : $pick($voice['tip']), $shopText, $slotsForLine()));
        for ($try = 0; $try < 30 && count($bodyLines) < $target; $try++) {
            $addLine($fill(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']), $shopText, $slotsForLine()));
        }
        $flatBody = implode(' ', $bodyLines);
        if ($hasShop && (stripos($flatBody, $cv['shop']) !== false || stripos($flatBody, $cv['altShop']) !== false)) {
            $totals['shopAnswers']++;
        }

        $out[] = 'Answer '.($answerIndex + 1).' — @'.$author.' — ▲ '.(($answerIndex === 0) ? mt_rand(14, 58) : mt_rand(1, 44)).' — '.$stamp($aTs);
        foreach ($bodyLines as $bodyLine) {
            $out[] = $bodyLine;
        }
        $out[] = '';

        $replyCount = mt_rand(24, 37);
        $rTs = $aTs + mt_rand(1, 3) * $day;
        $threadSeen = [$author => true];
        for ($r = 0; $r < $replyCount; $r++) {
            $kind = $pick($replyKinds);
            if ($kind === 'shop' && ! $hasShop) {
                $kind = 'add';
            }
            $replyShop = $shopText;

            if (mt_rand(0, 100) < 12) {
                $replyAuthor = $author;
                $replyBody = $fill($pick($authorVoice), $replyShop, $slotsForLine());
            } else {
                $replyAuthor = mt_rand(0, 100) < 22 ? (string) array_rand($threadSeen)
                    : (($forumMode && mt_rand(0, 100) < $anonChance) ? $pick($anonHandles) : $pick($handles));
                $threadSeen[$replyAuthor] = true;
                $replyBody = $fill($pick($voice['replies'][$kind]), $replyShop, $slotsForLine());
                if (mt_rand(0, 100) < 20) {
                    $extraLine = $fill($pick($voice['support']), $replyShop, $slotsForLine());
                    if ($extraLine !== $replyBody) {
                        $replyBody .= ' '.$extraLine;
                    }
                }
            }

            if ($hasShop && (stripos($replyBody, $cv['shop']) !== false || stripos($replyBody, $cv['altShop']) !== false)) {
                $totals['shopReplies']++;
            }
            $rTs += mt_rand(0, 3) * $day;
            if ($rTs > $winHard) {
                $rTs = $winHard;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $repliesWritten++;
        }
        $out[] = '';
    }

    file_put_contents($outDir.'/'.sprintf('unit-%03d-%s.txt', $specIndex + 2, $slug), implode("\n", $out)."\n");
    $totals['files']++;
    $totals['answers'] += count($plan);
    $totals['replies'] += $repliesWritten;
}

printf("generated files=%d answers=%d replies=%d shop_answer_mentions=%d shop_reply_mentions=%d\n",
    $totals['files'], $totals['answers'], $totals['replies'], $totals['shopAnswers'], $totals['shopReplies']);
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}

