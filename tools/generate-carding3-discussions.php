<?php

declare(strict_types=1);

/**
 * Generates the carding3 batch (Series 14) from tools/data/carding3-specs.txt.
 *
 * Reader questions about fullz and binz, answered in the carding veteran register from
 * tools/data/carding-voice.php plus the tools/data/carding2-voice.php and
 * tools/data/carding3-voice.php overlays. A thread's answers stay on its own track (a bin thread
 * never drifts into drop talk), and the scam toned threads open with the vendor pool, so they read
 * like members comparing notes about a seller rather than explaining a mechanism.
 *
 * Most questions are dated 10 November 2026 with a minority on 11 November 2026; entries and
 * replies stay inside the question's own day. Answers carry a like floor of 168 to 2947; questions
 * are floored later by tools/backfill-zero-question-likes.php and replies by
 * tools/backfill-zero-comment-likes.php. Roughly a third of the authors are freshly minted
 * handles, so "new members" post next to the regulars.
 *
 * Output lands in docs/darknet-discussions/unit-cdx3-<slug>.txt. Deterministic.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-carding3-discussions.php [limit]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$gv = require __DIR__.'/data/darknet-discussion-voice.php';
$cc = require __DIR__.'/data/carding-voice.php';
$ov = require __DIR__.'/data/carding2-voice.php';
$ov3 = require __DIR__.'/data/carding3-voice.php';
$specFile = __DIR__.'/data/carding3-specs.txt';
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

mt_srand(20261110);
$pick = static fn (array $pool): string => (string) $pool[mt_rand(0, count($pool) - 1)];
$shuffle = static function (array $items): array {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }

    return $items;
};

// A believable handle pool, shared with the other carding series so the same names reappear.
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
$handles = array_values(array_unique(array_merge($handles, [
    'ghostline', 'nkvd1', 'dropking', 'binwizard', 'sockscity', 'darkmatter', 'coldcash', 'mrsocks', 'platinumbin',
    'zerocool', 'tbond', 'h4ckb0y', 'lexuslfa', 'cashoutpro', 'redpanda', 'northface', 'blackbox9', 'silverkey',
    'bitsnbytes', 'noobslayer17', 'quietstorm', 'dropzone', 'magstripe', 'emvjunior', 'otpman', 'fullzman',
    'vendorfraud', 'escrowlady', 'shopcheck', 'antidetect', 'fingerprint_01', 'avspro', 'avs_king', 'giftcardguru',
    'nonvbvbaby', 'vbvnoob', 'emvwriter', 'x2smartcard', 'jcop_tool', 'atr_changer', 'skimmerking', 'dumpwithpin',
    'pin101', 'msr206', 'hicoreader', 'parcelman', 'boxcar', 'courier77', 'suitealert', 'proxystack', 'blindspot',
])));

// Fresh handles, so the "new member" half of the mix mints genuinely new authors on import.
$newPrefix = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra', 'quartz',
    'talon', 'vega', 'lyra', 'orion', 'pyx', 'hazel', 'jasper', 'maple', 'nimbus', 'summit', 'willow', 'yarrow',
    'zephyr', 'basalt', 'cinder', 'fjord', 'glacier', 'harbor', 'iris', 'juniper', 'kelp', 'lagoon', 'moss',
    'opal', 'petrel', 'quay', 'reef', 'thistle', 'umbra', 'verdant', 'wisp', 'xenon', 'yonder', 'zircon',
    'aether', 'birch', 'clover', 'eclipse', 'gale'];
$newSuffix = ['byte', 'loop', 'mesh', 'gate', 'port', 'relay', 'spool', 'trace', 'vault', 'wire', 'knot', 'ridge',
    'peak', 'crest', 'drift', 'forge', 'anvil', 'scale', 'shard', 'ledge', 'path', 'trail', 'probe', 'grid',
    'flux', 'core', 'hood', 'stone', 'brook', 'field'];
$newHandles = [];
foreach ($newPrefix as $np) {
    foreach ($newSuffix as $ns) {
        $newHandles[] = $np.$ns;
    }
}
$newHandles = array_values(array_diff($shuffle($newHandles), $handles));

$pickAuthor = static fn (): string => (mt_rand(0, 100) < 35 && $newHandles !== []) ? $pick($newHandles) : $pick($handles);

$anonHandles = ['anon', 'anonymous', 'nobody', 'whoami', 'nullptr', '0xdead', 'a_n_o_n', 'ghost404', 'null_user',
    'redacted', 'incognito', 'unknown_user', 'void', 'masked', 'anon_7f3a', 'x_anon_x', 'no_one', 'nothere',
    'hidden', 'grey_h4t', 'anon1337', 'n0body', 'user_null', 'deleteduser', 'idk_who', 'stranger', 'unnamed',
    'quiet_one', 'see_nothing', 'alias', 'just_lurking'];

// The original poster coming back into their own thread, the way a real board works.
$authorVoice = [
    'Back on my own thread, ran it again and got the same result.',
    'Small update after a week, followed the advice and it held up.',
    'OP here, second test matched the first so I am calling it.',
    'Adding to my own question, the cheapest route worked as described.',
    'Came back to say thanks, this saved me a wasted batch.',
    'Different merchant, same outcome, so the notes were right.',
    'OP, took the small-batch advice and it paid for itself.',
    'Update, the spare part was the problem all along.',
    'Following my own thread, the dated notes made the difference.',
    'OP again, the second source sorted it.',
];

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

// The voice: the generic pools, then the carding pool, then this batch's overlay. Angles and the
// reply kinds are merged per key rather than wholesale, so nothing from carding-voice is lost.
$voice = $gv;
$voice['angles'] = array_merge($cc['angles'], $ov['angles'], $ov3['angles']);
$voice['support'] = array_merge($cc['support'], $ov['support'], $ov3['support']);
$voice['tip'] = array_merge($cc['tip'], $ov['tip'], $ov3['tip']);
$voice['caveat'] = array_merge($cc['caveat'], $ov['caveat'], $ov3['caveat']);
$voice['replies'] = array_merge($cc['replies'], $ov['replies'], $ov3['replies']);
$voice['shop'] = $cc['shop'];
$voice['altShop'] = $cc['altShop'];

// Per track: which angles an answer may draw on, and which angles open the thread. A scam toned
// thread adds the vendor pools and opens there.
$trackAngles = [
    'fullz' => ['fullzq3', 'fullzq', 'fullz', 'log', 'money', 'bank', 'drop', 'checkz', 'tools'],
    'bin' => ['binz3', 'binz', 'bin', 'level', 'decline', 'test', 'site', 'checkz', 'tools'],
];
$trackFirst = [
    'fullz' => ['fullzq3', 'fullzq'],
    'bin' => ['binz3', 'binz'],
];
$scamAngles = ['scamz3', 'scamz', 'vendorz', 'checkz'];
$scamFirst = ['scamz3', 'scamz', 'vendorz'];

$replyKinds = ['pro', 'pro', 'answer', 'answer', 'ask', 'ask', 'correct', 'tools', 'price', 'warn',
    'add', 'meta', 'short', 'short'];
$replyKindsScam = ['scamz3', 'scamz', 'vouchz3', 'disputez3', 'disputez', 'ask', 'ask', 'warn', 'correct',
    'pro', 'add', 'meta', 'short', 'short'];

$sites = ['cardexmarket.shop', 'cardexmarket.shop', 'wet-desert.com', 'cardingclub.ru', 'cardinglegend.is'];
$amounts = ['$150', '$350', '$600', '$900', '$1.2k', '$2.5k', '$6k', '$14k'];
$periods = ['a week', 'two weeks', 'a month', 'ten days', 'three weeks', 'a fortnight'];
$countries = ['US', 'UK', 'Canadian', 'Australian', 'German', 'French', 'Dutch', 'Japanese'];

// Per thread: most entries land on 10 November 2026, a minority on 11 November 2026. Answers and
// replies stay inside the question's own day.
$dayFor = static function (string $slug): string {
    return (crc32('day|'.$slug) % 100) < 15 ? '2026-11-11' : '2026-11-10';
};

$totals = ['files' => 0, 'answers' => 0, 'replies' => 0, 'shopAnswers' => 0, 'shopReplies' => 0, 'scam' => 0];
$warnings = [];

foreach ($lines as $specIndex => $spec) {
    $field = explode('|', $spec);
    if (count($field) !== 8) {
        $warnings[] = 'spec row '.($specIndex + 1).' has '.count($field).' fields';

        continue;
    }
    [$slug, $title, $question, $topics, $product, $subject, $xyField, $mode] = $field;
    if ($slug === '' || $title === '' || $question === '' || strtolower(trim($mode)) !== 'g') {
        $warnings[] = "spec {$slug} is incomplete or not mode g";

        continue;
    }
    if (preg_match('/^cdx3-(fullz|bin)-(van|scam)-q\d+[a-z]*$/', $slug, $m) !== 1) {
        $warnings[] = "spec {$slug} has no readable track or tone";

        continue;
    }
    $track = $m[1];
    $isScam = $m[2] === 'scam';

    mt_srand(crc32($slug));

    $dayStr = $dayFor($slug);
    $qBase = strtotime($dayStr.' 06:40');
    $dayEnd = strtotime($dayStr.' 23:40');
    $todayStamp = date('j F Y', $qBase);

    if ($isScam) {
        $totals['scam']++;
    }
    $anglePool = array_merge($trackAngles[$track], $isScam ? $scamAngles : []);
    $firstPool = $isScam ? $scamFirst : $trackFirst[$track];
    $replyKindsNow = $isScam ? $replyKindsScam : $replyKinds;

    $xy = explode(',', $xyField, 2);
    $slots = ['{P}' => $product, '{T}' => $subject, '{X}' => $xy[0], '{Y}' => $xy[1] ?? $xy[0]];
    $shop = 'https://'.$voice['shop'].'/';
    $alt = 'https://'.$voice['altShop'].'/';
    $priceText = $pick(['$120', '$180', '$250', '$350', '$450']);
    $extraSlots = ['{SHOP}' => $shop, '{ALT}' => $alt, '{PRICE}' => $priceText];
    $slotLine = static function () use ($amounts, $periods, $countries, $anonHandles, $pick, $extraSlots): array {
        return $extraSlots + [
            '{AMT}' => $pick($amounts), '{DAYS}' => $pick($periods), '{CTRY}' => $pick($countries),
            '{ANON}' => $pick($anonHandles),
        ];
    };
    $fill = static function (string $template, array $extra = []) use ($slots): string {
        $out = strtr($template, $extra + $slots);
        $out = preg_replace('/\s{2,}/', ' ', $out) ?? $out;
        $out = trim(str_replace([' ,', ' .'], [',', '.'], $out));
        $out = preg_replace_callback('/(^|[.!?]\s+)(\p{Ll})/u',
            static fn (array $mm): string => $mm[1].mb_strtoupper($mm[2], 'UTF-8'), $out) ?? $out;
        if (preg_match('/^(?:QUESTION\b|Answer[ \t]+[0-9]+\b)/i', $out) === 1) {
            $out = mb_strtolower(mb_substr($out, 0, 1), 'UTF-8').mb_substr($out, 1);
        }

        return $out;
    };

    $qTs = $qBase + mt_rand(0, 95) * 60;
    $used = [];
    $nextAuthor = static function () use (&$used, $pickAuthor, $pick, $anonHandles): string {
        for ($try = 0; $try < 60; $try++) {
            $name = mt_rand(0, 100) < 10 ? $pick($anonHandles) : $pickAuthor();
            if (! isset($used[$name])) {
                $used[$name] = true;

                return $name;
            }
        }

        return $pickAuthor();
    };

    $out = [];
    $out[] = 'QUESTION '.($specIndex + 98000).' — '.rtrim($title, '?');
    $out[] = 'H1: '.$title;
    $out[] = 'Asked: '.$todayStamp;
    $out[] = 'Asked by: '.$nextAuthor();
    $out[] = 'Slug: '.$slug;
    $out[] = 'Meta title: '.$title;
    $out[] = 'Meta description: '.$wordTrim(preg_replace('/\s+/u', ' ', $question) ?? $question, 158);
    $out[] = 'Focus keyword: '.str_replace('-', ' ', preg_replace('/-q\d+[a-z]*$/', '', $slug) ?? $slug);
    $out[] = 'Topics: '.$topics;
    $out[] = 'Tags: '.implode(', ', array_values(array_unique(array_filter(array_map('trim',
        explode(',', $topics.', carding, non vbv, bins, fullz, clone, 2026'))))));
    $out[] = 'Search intent: informational';
    $out[] = 'Schema: QAPage, FAQPage';
    $out[] = 'Source sites: '.$pick($sites);
    $out[] = '';
    $out[] = $question;
    $out[] = '';

    $answerCount = mt_rand(16, 24);
    $aTs = $qTs;
    $angleQueue = [];
    $angleIndex = 0;
    $nextAngle = static function () use (&$angleQueue, &$angleIndex, $anglePool, $shuffle): string {
        if ($angleIndex >= count($angleQueue)) {
            $angleQueue = $shuffle($anglePool);
            $angleIndex = 0;
        }

        return $angleQueue[$angleIndex++];
    };

    for ($answerIndex = 0; $answerIndex < $answerCount; $answerIndex++) {
        $aTs += mt_rand(9, 38) * 60;
        if ($aTs > $dayEnd) {
            $aTs = $dayEnd;
        }
        $author = $nextAuthor();
        $angle = $answerIndex === 0 ? $pick($firstPool) : $nextAngle();
        $target = $answerIndex === 0 ? mt_rand(6, 9) : mt_rand(5, 8);
        $bodyLines = [];
        $add = static function (string $line) use (&$bodyLines): void {
            if ($line !== '' && ! in_array($line, $bodyLines, true)) {
                $bodyLines[] = $line;
            }
        };
        if ($answerIndex === 0) {
            $defs = $shuffle($voice['angles'][$angle]);
            $add($fill($defs[0], $slotLine()));
            $add($fill($defs[1] ?? $defs[0], $slotLine()));
        } else {
            $add($fill($pick($voice['angles'][$angle]), $slotLine()));
        }
        $add($fill(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']), $slotLine()));
        if (mt_rand(0, 100) < 40) {
            $add($fill($pick($voice['caveat']), $slotLine()));
        }
        for ($try = 0; $try < 30 && count($bodyLines) < $target; $try++) {
            $add($fill(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']), $slotLine()));
        }
        $flat = implode(' ', $bodyLines);
        if (stripos($flat, $voice['shop']) !== false || stripos($flat, $voice['altShop']) !== false) {
            $totals['shopAnswers']++;
        }

        $like = $answerIndex === 0 ? mt_rand(900, 2947) : mt_rand(168, 2400);
        $out[] = 'Answer '.($answerIndex + 1).' — @'.$author.' — ▲ '.$like.' — '.$stamp($aTs);
        foreach ($bodyLines as $bodyLine) {
            $out[] = $bodyLine;
        }
        $out[] = '';
        $replyCount = mt_rand(14, 26);
        $replyCnt = 0;
        $rTs = $aTs + mt_rand(0, 40) * 60;
        $threadSeen = [$author => true];
        $threadBodies = [];
        for ($r = 0; $r < $replyCount; $r++) {
            $kind = $pick($replyKindsNow);
            if (mt_rand(0, 100) < 12) {
                $replyAuthor = $author;
                $replyBody = $fill($pick($authorVoice), $slotLine());
            } else {
                if (mt_rand(0, 100) < 22) {
                    $replyAuthor = (string) array_rand($threadSeen);
                } else {
                    $replyAuthor = mt_rand(0, 100) < 12 ? $pick($anonHandles) : $pickAuthor();
                }
                $threadSeen[$replyAuthor] = true;
                $replyBody = '';
                for ($try = 0; $try < 5; $try++) {
                    $replyBody = $fill($pick($voice['replies'][$kind] ?? $voice['replies']['add']), $slotLine());
                    if (! isset($threadBodies[$replyBody])) {
                        break;
                    }
                }
                $threadBodies[$replyBody] = true;
                if (mt_rand(0, 100) < 18) {
                    $extraLine = $fill($pick($voice['support']), $slotLine());
                    if ($extraLine !== $replyBody) {
                        $replyBody .= ' '.$extraLine;
                    }
                }
            }
            if (stripos($replyBody, $voice['shop']) !== false || stripos($replyBody, $voice['altShop']) !== false) {
                $totals['shopReplies']++;
            }
            $rTs += mt_rand(0, 35) * 60;
            if ($rTs > $dayEnd) {
                $rTs = $dayEnd;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $replyCnt++;
        }
        $totals['replies'] += $replyCnt;
        $out[] = '';
    }

    $text = implode("\n", $out)."\n";
    // Every shop mention becomes the full https URL, including the metadata Source sites line.
    $text = preg_replace('~(?<![./])cardexmarket\.shop(?!/)~', 'https://cardexmarket.shop/', $text) ?? $text;
    $text = preg_replace('~(?<![./])wet-desert\.com(?!/)~', 'https://wet-desert.com/', $text) ?? $text;
    file_put_contents($outDir.'/unit-'.$slug.'.txt', $text);
    $totals['files']++;
    $totals['answers'] += $answerCount;
}

printf("generated files=%d answers=%d replies=%d scam_threads=%d shop_answer_mentions=%d shop_reply_mentions=%d\n",
    $totals['files'], $totals['answers'], $totals['replies'], $totals['scam'], $totals['shopAnswers'], $totals['shopReplies']);
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}



