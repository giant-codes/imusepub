<?php

declare(strict_types=1);

/**
 * Generates the "fullz by country" humanised SEO batch from tools/data/fullz-specs.txt.
 *
 * One discussion per spec, dated at random between 1 January and today (day precision, so every
 * thread is inside the current year without a year in the title). Titles and question bodies are
 * written to read like a reader asking the board to explain fullz for a country or an angle, in the
 * same forum grammar as every other series. Answers carry a like floor of 58 to 264, and roughly a
 * third of the authors are freshly minted handles, so "new members" post next to the regulars.
 * Output lands in docs/darknet-discussions/unit-fullz-<slug>.txt, importable by
 * tools/import-darknet-discussions.php. Deterministic: the same spec always produces the thread.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-fullz-discussions.php [limit]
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
$specFile = __DIR__.'/data/fullz-specs.txt';
$limit = isset($argv[1]) ? (int) $argv[1] : 0;

$lines = [];
foreach (file($specFile) ?: [] as $rawLine) {
    $rawLine = trim($rawLine);
    if ($rawLine === '' || $rawLine[0] === '#') {
        continue;
    }
    $lines[] = $rawLine;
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

// Fresh handles for the "new member" half of the mix. The shared pool above is largely already
// known on the board, so these mint genuinely new imported authors when the units are imported.
$newPrefix = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra',
    'quartz', 'talon', 'vega', 'lyra', 'orion', 'pyx', 'hazel', 'jasper', 'maple', 'nimbus', 'summit',
    'willow', 'yarrow', 'zephyr', 'basalt', 'cinder', 'fjord', 'glacier', 'harbor', 'iris', 'juniper',
    'kelp', 'lagoon', 'moss', 'opal', 'petrel', 'quay', 'reef', 'thistle', 'umbra', 'verdant', 'wisp',
    'xenon', 'yonder', 'zircon', 'aether', 'birch', 'clover', 'eclipse', 'gale'];
$newSuffix = ['byte', 'loop', 'mesh', 'gate', 'port', 'relay', 'spool', 'trace', 'vault', 'wire', 'knot',
    'ridge', 'peak', 'crest', 'drift', 'forge', 'anvil', 'scale', 'shard', 'ledge', 'path', 'trail',
    'probe', 'grid', 'flux', 'core', 'hood', 'stone', 'brook', 'field'];
$newHandles = [];
foreach ($newPrefix as $np) {
    foreach ($newSuffix as $ns) {
        $newHandles[] = $np.$ns;
    }
}
$newHandles = $shuffle($newHandles);
$newHandles = array_values(array_diff(array_slice($newHandles, 0, 420), $handles));

// About a third of authors are minted accounts, so "new members" post alongside the regulars.
$pickAuthor = static function () use (&$handles, &$newHandles, $pick): string {
    return (mt_rand(0, 100) < 35 && $newHandles !== []) ? $pick($newHandles) : $pick($handles);
};

$amounts = ['$25', '$40', '$60', '$80', '$120', '$150', '$200', '$10'];
$hackAmounts = ['$40k', '$90k', '$250k', '$2.4m', '$41m', '$100m', '$190m', '$280m', '$326m', '$534m', '$611m', '$1.5bn'];
$cardingAmounts = ['$150', '$350', '$600', '$900', '$1.2k', '$2.5k', '$6k', '$14k'];
$periods = ['a week', 'two weeks', 'a month', 'ten days', 'three weeks', 'a fortnight'];
$countries = ['US', 'UK', 'Canadian', 'Australian', 'German', 'French', 'Japanese', 'Brazilian', 'Indian', 'Dutch'];
$sites = ['cardingclub.ru', 'cardinglegend.is', 'cardingpioneers.com', 'cardexmarket.shop', 'thepickupdiary.com'];

$day = 86400;
// Activity window: yesterday and today only, all dates at day precision. Recomputed at run
// time so a later regeneration always lands on the current two days.
$todayMid = strtotime('today');
$tTs = $todayMid + 9 * 3600;
$yTs = $tTs;
$winHard = $todayMid + 23 * 3600;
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
    $specDate = null;
    if (count($field) === 8 && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $field[7]))) {
        $specDate = trim((string) $field[7]);
        $field = array_slice($field, 0, 7);
    }
    if (count($field) === 7) {
        $field = array_merge(array_slice($field, 0, 5), [$field[4]], explode(',', $field[5], 2), [$field[6]]);
    }
    if (count($field) === 8) {
        $field = array_merge(array_slice($field, 0, 6), explode(',', $field[6], 2), [$field[7]]);
    }
    if (count($field) === 9) {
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
    $yearText = '';
    $priceText = $pick($forumMode ? ['$120', '$180', '$250', '$350', '$450'] : ['$150', '$200', '$250', '$350', '$450']);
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
            $line['{SHOP}'] = 'https://'.$shopDomain.'/';
            $line['{ALT}'] = 'https://'.$altDomain.'/';
        }
        if ($forumMode) {
            $line['{ANON}'] = $pick($anonHandles);
        }

        return $line;
    };

    // Humanised batch runs 18 to 28 answers per thread.
    $answerCount = mt_rand(18, 28);
    $angleKeys = array_keys($voice['angles']);
    $firstAngle = $cardex ? 'what' : 'define';
    $useShopAngle = $hasShop && ! $cardex && ! $forumMode;
    $reserved = $useShopAngle ? [$firstAngle, 'closing', 'shop'] : [$firstAngle, 'closing'];
    $middle = $shuffle(array_values(array_diff($angleKeys, $reserved)));
    $need = max($answerCount - 2 - ($useShopAngle ? 1 : 0), 1);
    // A long thread revisits angles, the way a real thread circles the same point.
    $middlePool = $middle;
    while (count($middlePool) < $need) {
        $middlePool = array_merge($middlePool, $shuffle(array_values(array_diff($angleKeys, $reserved))));
    }
    $plan = array_merge([$firstAngle], array_slice($middlePool, 0, $need));
    if ($useShopAngle) {
        $plan[] = 'shop';
    }
    $plan[] = 'closing';

    // Spread the batch across 1 January .. today, deterministic per slug, all day precision.
    $yearStart = strtotime('first day of January this year 09:00');
    $spanDays = (int) floor((strtotime('today') - $yearStart) / 86400);
    $offset = $spanDays > 0 ? (crc32('dq-date|'.$slug) % ($spanDays + 1)) : 0;
    $qTs = $yearStart + $offset * 86400;
    $winHard = $qTs + 14 * 3600;

    $used = [];
    $nextAuthor = static function () use (&$used, $pickAuthor, $pick, $forumMode, $anonHandles, $anonChance): string {
        for ($try = 0; $try < 60; $try++) {
            $name = ($forumMode && mt_rand(0, 100) < $anonChance) ? $pick($anonHandles) : $pickAuthor();
            if (! isset($used[$name])) {
                $used[$name] = true;

                return $name;
            }
        }

        return $pickAuthor();
    };

    $out = [];
    $out[] = 'QUESTION '.($specIndex + 80000).' — '.rtrim($title, '?');
    $out[] = 'H1: '.$title;
    $out[] = 'Asked: '.$stamp($qTs);
    $out[] = 'Asked by: '.$nextAuthor();
    $out[] = 'Slug: '.$slug;
    $out[] = 'Meta title: '.$title;
    $out[] = 'Meta description: '.$wordTrim($question, 158);
    $out[] = 'Focus keyword: '.str_replace('-', ' ', $slug);
    $out[] = 'Topics: '.$topics;
    $out[] = 'Tags: '.implode(', ', array_values(array_unique(array_filter(array_map('trim', explode(',', $topics.', fullz, identity, carding, dark web'))))));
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
        // Live spacing is in hours, so a whole thread stays inside the day or two.
        $aTs += mt_rand(1, 8) * 3600;
        $answerCeiling = $winHard - 3 * 3600;
        if ($aTs > $answerCeiling) {
            $aTs = $answerCeiling;
        }
        $author = $nextAuthor();
        if (! $hasShop) {
            $shopText = '';
        } elseif ($cardex || $forumMode) {
            $domain = $cardingMode ? $cc['shop'] : ($cardex ? $cv['shop'] : ($hackMode ? $hv['shop'] : ($cryptoMode ? $kv['shop'] : $dv['shop'])));
            $shopText = 'https://'.$domain.'/';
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

        // Every answer carries a like floor between 58 and 264, so none reads thin.
        $out[] = 'Answer '.($answerIndex + 1).' — @'.$author.' — ▲ '.mt_rand(58, 264).' — '.$stamp($aTs);
        foreach ($bodyLines as $bodyLine) {
            $out[] = $bodyLine;
        }
        $out[] = '';

        $replyCount = mt_rand(24, 37);
        $rTs = $aTs + mt_rand(0, 55) * 60;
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
                    : (($forumMode && mt_rand(0, 100) < $anonChance) ? $pick($anonHandles) : $pickAuthor());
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
            $rTs += mt_rand(0, 45) * 60;
            if ($rTs > $winHard) {
                $rTs = $winHard;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $repliesWritten++;
        }
        $out[] = '';
    }

    $text = implode("\n", $out)."\n";
    // Every shop mention must be the full https URL, including the metadata Source sites line.
    $text = preg_replace('~(?<![./])cardexmarket\.shop(?!/)~', 'https://cardexmarket.shop/', $text);
    file_put_contents($outDir.'/unit-fullz-'.$slug.'.txt', $text);
    $totals['files']++;
    $totals['answers'] += count($plan);
    $totals['replies'] += $repliesWritten;
}

printf("generated files=%d answers=%d replies=%d shop_answer_mentions=%d shop_reply_mentions=%d\n",
    $totals['files'], $totals['answers'], $totals['replies'], $totals['shopAnswers'], $totals['shopReplies']);
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}
