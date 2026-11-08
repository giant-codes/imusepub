<?php

declare(strict_types=1);

/**
 * Generates the humanised cyber security batch from tools/data/cyber-specs.txt.
 *
 * Reader questions, human answers and human replies, written from the subtopic pools in
 * tools/data/cyber-voice.php so every thread stays on its own subject. Authors mix freshly
 * minted handles with the regulars, dates run 2013 to 2026 with most of the batch inside the
 * current year, and every answer carries a like floor of 168 to 2947. Output lands in
 * docs/darknet-discussions/unit-cyber-<slug>.txt, importable by import-darknet-discussions.php.
 * Deterministic: the same spec always produces the same thread.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-cyber-discussions.php [limit]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$voice = require __DIR__.'/data/cyber-voice.php';
$specFile = __DIR__.'/data/cyber-specs.txt';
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

mt_srand(20262026);
$pick = static fn (array $pool): string => (string) $pool[mt_rand(0, count($pool) - 1)];
$shuffle = static function (array $items): array {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }

    return $items;
};

// Shared board handles, the same pool every other series uses so the same names recur.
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
$handles = array_slice($handles, 0, 1400);
foreach ($handles as $i => $handle) {
    if ($i % 3 === 0) {
        $handles[$i] = $handle.mt_rand(1, 999);
    }
}
$handles = array_values(array_unique(array_merge($handles, [
    'ghostline', 'dropking', 'binwizard', 'sockscity', 'darkmatter', 'coldcash', 'mrsocks', 'platinumbin',
    'zerocool', 'tbond', 'cashoutpro', 'redpanda', 'silverkey', 'bitsnbytes', 'quietstorm', 'dropzone',
    'magstripe', 'otpman', 'avspro', 'fingerprint_01', 'privacyfirst', 'wificheck', 'proxyhat', 'dnsleak',
    'webrtcleak', 'cachebust', 'ratelimiter', 'auditline', 'patchmuch', 'coldboot', 'plaintext', 'saltround',
    'argonfan', 'keyring', 'vaultkeeper', 'offlinesky', 'guestnet', 'twoboxes', 'restoretest', 'secondkey',
])));

// Freshly minted handles, so genuinely new members ask next to the regulars.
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
$newHandles = array_values(array_diff($shuffle($newHandles), $handles));

// Roughly a third of authors are new accounts, and the question is often posted by one.
$pickAuthor = static fn (): string => (mt_rand(0, 100) < 36 && $newHandles !== []) ? $pick($newHandles) : $pick($handles);

$anonHandles = ['anon', 'anonymous', 'nobody', 'whoami', 'nullptr', '0xdead', 'a_n_o_n', 'ghost404',
    'null_user', 'redacted', 'incognito', 'unknown_user', 'void', 'masked', 'anon_7f3a', 'x_anon_x',
    'no_one', 'nothere', 'hidden', 'grey_h4t', 'anon1337', 'n0body', 'user_null', 'deleteduser',
    'root', 'toor', 'idk_who', 'stranger', 'unnamed', 'quiet_one', 'seen_nothing', 'alias', 'just_lurking'];
$sites = ['cardingclub.ru', 'cardinglegend.is', 'cardingpioneers.com', 'cardexmarket.shop', 'thepickupdiary.com'];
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

$replyKinds = ['agree', 'agree', 'add', 'add', 'ask', 'ask', 'experience', 'experience', 'correct', 'warn',
    'tiptalk', 'story', 'meta', 'short', 'short'];
$totals = ['files' => 0, 'answers' => 0, 'replies' => 0];
$warnings = [];

$yearStart = strtotime('first day of January this year 09:00');
$spanDays = max(0, (int) floor((strtotime('today') - $yearStart) / 86400));

foreach ($lines as $specIndex => $spec) {
    $field = explode('|', $spec);
    if (count($field) !== 6) {
        $warnings[] = 'spec row '.($specIndex + 2).' has '.count($field).' fields';

        continue;
    }
    [$slug, $title, $body, $topics, $angle, $terms] = $field;
    if ($slug === '' || $title === '' || $body === '') {
        $warnings[] = "spec {$slug} is incomplete";

        continue;
    }
    $terms = explode(',', $terms, 2);
    $termX = trim($terms[0]);
    $termY = trim($terms[1] ?? $terms[0]);

    mt_srand(crc32($slug));

    // Own subtopic pool first, then the other cyber pools, then the shared general lines.
    $ownPool = $voice['topics'][$angle] ?? $voice['general'];
    $otherPool = [];
    foreach ($voice['topics'] as $key => $pool) {
        if ($key !== $angle) {
            $otherPool = array_merge($otherPool, $pool);
        }
    }
    $otherPool = $shuffle(array_merge($otherPool, $voice['general']));
    $ownQueue = $shuffle($ownPool);
    $ownIndex = 0;
    $nextOwn = static function () use (&$ownQueue, &$ownIndex, $ownPool, $shuffle): string {
        if ($ownIndex >= count($ownQueue)) {
            $ownQueue = $shuffle($ownPool);
            $ownIndex = 0;
        }

        return $ownQueue[$ownIndex++];
    };

    // Mostly 2026, then a spread back to 2013 so the board looks lived in.
    $roll = mt_rand(1, 100);
    if ($roll <= 78) {
        $qTs = $yearStart + mt_rand(0, $spanDays) * 86400;
    } elseif ($roll <= 90) {
        $qTs = strtotime(sprintf('%04d-%02d-%02d 09:00', mt_rand(2016, 2025), mt_rand(1, 12), mt_rand(1, 28)));
    } else {
        $qTs = strtotime(sprintf('%04d-%02d-%02d 09:00', mt_rand(2013, 2015), mt_rand(1, 12), mt_rand(1, 28)));
    }
    $winHard = $qTs + 20 * 3600;

    $used = [];
    $nextAuthor = static function () use (&$used, $pickAuthor, $pick, $anonHandles): string {
        for ($try = 0; $try < 60; $try++) {
            $name = (mt_rand(0, 100) < 12) ? $pick($anonHandles) : $pickAuthor();
            if (! isset($used[$name])) {
                $used[$name] = true;

                return $name;
            }
        }

        return $pickAuthor();
    };

    $out = [];
    $out[] = 'QUESTION '.($specIndex + 90000).' — '.rtrim($title, '?');
    $out[] = 'H1: '.$title;
    $out[] = 'Asked: '.$stamp($qTs);
    $out[] = 'Asked by: '.$nextAuthor();
    $out[] = 'Slug: '.$slug;
    $out[] = 'Meta title: '.$title;
    $out[] = 'Meta description: '.$wordTrim($body, 158);
    $out[] = 'Focus keyword: '.str_replace('-', ' ', $slug);
    $out[] = 'Topics: '.$topics;
    $out[] = 'Tags: '.implode(', ', array_values(array_unique(array_filter(array_map('trim',
        explode(',', $topics.', security, cybersecurity, opsec, beginners'))))));
    $out[] = 'Search intent: informational';
    $out[] = 'Schema: QAPage, FAQPage';
    $out[] = 'Source sites: '.$pick($sites);
    $out[] = '';
    $out[] = $body;
    $out[] = '';

    $answerCount = mt_rand(14, 24);
    $aTs = $qTs;
    $repliesWritten = 0;
    for ($answerIndex = 0; $answerIndex < $answerCount; $answerIndex++) {
        $aTs += mt_rand(1, 7) * 3600;
        if ($aTs > $winHard - 2 * 3600) {
            $aTs = $winHard - 2 * 3600;
        }
        $author = $nextAuthor();
        $target = $answerIndex === 0 ? mt_rand(5, 7) : mt_rand(3, 6);
        $bodyLines = [];
        $add = static function (string $line) use (&$bodyLines): void {
            if ($line !== '' && ! in_array($line, $bodyLines, true)) {
                $bodyLines[] = $line;
            }
        };
        $add($nextOwn());
        $add(mt_rand(0, 100) < 55 ? $nextOwn() : $pick($otherPool));
        $add(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']));
        if (mt_rand(0, 100) < 30) {
            $add($nextOwn());
        }
        if (mt_rand(0, 100) < 55) {
            $add($pick($voice['caveat']));
        }
        for ($try = 0; $try < 30 && count($bodyLines) < $target; $try++) {
            $add(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']));
        }

        // Likes skew low with a long tail, so the range is used but stays believable.
        $like = mt_rand(0, 100) < 80 ? mt_rand(168, 900) : mt_rand(901, 2947);
        $out[] = 'Answer '.($answerIndex + 1).' — @'.$author.' — ▲ '.$like.' — '.$stamp($aTs);
        foreach ($bodyLines as $bodyLine) {
            $out[] = $bodyLine;
        }
        $out[] = '';

        $replyCount = mt_rand(10, 28);
        $rTs = $aTs + mt_rand(0, 50) * 60;
        $threadSeen = [$author => true];
        for ($r = 0; $r < $replyCount; $r++) {
            $kind = $pick($replyKinds);
            if (mt_rand(0, 100) < 12) {
                $replyAuthor = $author;
                $replyBody = $pick($voice['authorVoice']);
            } else {
                if (mt_rand(0, 100) < 20) {
                    $replyAuthor = (string) array_rand($threadSeen);
                } else {
                    $replyAuthor = mt_rand(0, 100) < 12 ? $pick($anonHandles) : $pickAuthor();
                }
                $threadSeen[$replyAuthor] = true;
                $replyBody = $pick($voice['replies'][$kind] ?? $voice['replies']['agree']);
                if (mt_rand(0, 100) < 18) {
                    $extraLine = $pick(mt_rand(0, 1) === 1 ? $voice['general'] : $voice['support']);
                    if ($extraLine !== $replyBody) {
                        $replyBody .= ' '.$extraLine;
                    }
                }
            }
            $rTs += mt_rand(0, 40) * 60;
            if ($rTs > $winHard) {
                $rTs = $winHard;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $repliesWritten++;
        }
        $out[] = '';
    }

    $text = implode("\n", $out)."\n";
    file_put_contents($outDir.'/unit-cyber-'.$slug.'.txt', $text);
    $totals['files']++;
    $totals['answers'] += $answerCount;
    $totals['replies'] += $repliesWritten;
}

printf("generated files=%d answers=%d replies=%d\n", $totals['files'], $totals['answers'], $totals['replies']);
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}


