<?php

declare(strict_types=1);

/**
 * Generates the priority-month batch from tools/data/priority-specs.txt.
 *
 * Reader questions with human answers and replies. The reader question is the H1 and is not
 * rewritten; the body adds a short first-person lead, a line of context and a closing line, so a
 * thread reads like somebody actually typed it. Answers mix the question's own subtopic pool, a
 * sibling pool from the same topic and the shared general/support/tip/caveat pools, so a thread
 * stays on subject without repeating itself inside one answer. Authors mix fresh handles with
 * regulars, so a new member's first post sits next to a familiar name.
 *
 * Everything is dated today (this batch is the "this month" set) with replies spread inside the
 * same day. Every answer carries a like floor of 58 to 620; the questions pick up 25 to 399 from
 * tools/backfill-zero-question-likes.php and the replies follow their parents.
 *
 * Output lands in docs/darknet-discussions/unit-priority-<slug>.txt. Deterministic.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-priority-discussions.php [limit]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$shared = require __DIR__.'/data/cyber-voice.php';
$voice = require __DIR__.'/data/cyber2-voice.php';
$specFile = __DIR__.'/data/priority-specs.txt';
$limit = isset($argv[1]) ? (int) $argv[1] : 0;

$topicTopics = [
    'privacy' => 'security,privacy', 'darkweb' => 'security,dark-web', 'scams' => 'security,scams',
    'banking' => 'security,payments', 'crypto' => 'security,crypto', 'ai' => 'security,ai',
    'careers' => 'security,careers', 'webapp' => 'security,web-app', 'mobile' => 'security,mobile',
    'network' => 'security,network', 'malware' => 'security,malware', 'forensics' => 'security,forensics',
    'osint' => 'security,osint', 'cloud' => 'security,cloud', 'identity' => 'security,identity',
    'law' => 'security,law', 'tools' => 'security,tools', 'community' => 'security,community',
    'incident' => 'security,incident',
];

// Opening lines, chosen by the shape of the question rather than by its subject.
$leads = [
    'how' => [
        'The guides all skip the practical part, so I am after the version people actually use.',
        'I can follow the theory, but the sequence is where it falls apart for me.',
        'Two people gave me opposite answers and both sounded confident.',
        'I have read enough to know the words and not enough to be sure of the order.',
        'I want to understand this properly before I start changing things at random.',
        'Every write up assumes a level of experience I do not have yet.',
    ],
    'what' => [
        'The definitions online are either marketing or a wall of jargon.',
        'I keep being told that it depends and nothing after that.',
        'There is a lot written about this and very little that agrees.',
        'I would rather hear this from people who have done it than from a landing page.',
        'The basics are clear enough, it is the middle that gets vague.',
        'I am trying to work out where the consensus ends and opinion begins.',
    ],
    'why' => [
        'The explanation I keep seeing does not match what I have watched happen.',
        'Something about this never added up for me and I want to know what I am missing.',
        'Most answers stop at the symptom and never reach the reason.',
        'I have a few guesses and I would like to test them against experience.',
        'Curiosity plus a couple of bad weeks, really.',
        'The more I read, the less the pieces fit together.',
    ],
    'check' => [
        'I want a straight answer rather than another list of caveats.',
        'This comes up constantly and the replies usually contradict each other.',
        'Somebody told me one thing, a guide told me another, and now I am stuck.',
        'I have been assuming an answer to this and would like it checked.',
        'It is the kind of thing that sounds obvious until you try to be precise.',
        'A plain yes or no first, then the reasoning, would help me a lot.',
    ],
    'era' => [
        'I was there for part of it and I still cannot separate hindsight from hype.',
        'Reading old threads about this is a hobby of mine, and the takes aged badly.',
        'Half the people who lived through it remember it differently.',
        'It is easy to be clever about it now, so I want the contemporary view.',
        'The old forum posts tell a very different story to the retrospectives.',
        'Some of it looks obvious in hindsight and some of it still does not.',
    ],
    'meta' => [
        'Curious how different people would come at this.',
        'This one deserves a thread rather than a one line reply.',
        'I am collecting views before drawing my own conclusion.',
        'There is probably more agreement here than the arguments suggest.',
        'Worth pinning down properly rather than arguing about the edges.',
        'The interesting part is usually in how people answer, not the answer.',
    ],
];

$contexts = [
    'I have done the reading, I just have not had a chance to test any of it yet.',
    'This started as idle curiosity and turned into a few evenings of reading.',
    'I would rather ask here than trust the first search result for it.',
    'Two colleagues disagree about this and neither can point at anything concrete.',
    'It came up at work and I realised I could not explain it properly.',
    'I have a rough instinct about this and want it confirmed or knocked down.',
    'The stakes are small for me personally, so a wrong answer costs little.',
    'I am not after a tutorial, more the shape of the thing.',
    'The short answers I have had so far have all been contradictions.',
    'I would rather learn this now than after something goes wrong.',
    'Some of this is probably obvious to people here, so be blunt.',
    'I am writing up notes on it, so precision helps.',
];

$tails = [
    'Genuine experience is more useful to me here than a summary.',
    'If you have been through it, the detail that mattered is what I am after.',
    'Happy to be corrected, especially if it saves somebody a bad week.',
    'Practical answers welcome. Theory is fine too, but not on its own.',
    'I will take the boring answer over the clever one here.',
    'No rush, and thanks to anyone who takes the time.',
    'Concrete examples beat generalities for me.',
    'Also interested in the mistakes people made along the way.',
    'Curious whether the answer changes with scale or with budget.',
    'If there is a version that costs nothing, even better.',
];

$rows = [];
foreach (file($specFile) ?: [] as $rawLine) {
    $rawLine = trim($rawLine);
    if ($rawLine === '' || $rawLine[0] === '#') {
        continue;
    }
    $rows[] = explode('|', $rawLine, 2);
}
if ($limit > 0) {
    $rows = array_slice($rows, 0, $limit);
}

mt_srand(20261109);
$pick = static fn (array $pool): string => (string) $pool[mt_rand(0, count($pool) - 1)];
$shuffle = static function (array $items): array {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }

    return $items;
};

// Board regulars plus freshly minted names, so new members post next to the regulars.
$prefixes = ['ghost', 'dark', 'cold', 'sock', 'drop', 'card', 'emv', 'night', 'silent', 'iron', 'neo', 'pixel',
    'byte', 'hash', 'null', 'zero', 'prime', 'static', 'proxy', 'node', 'cache', 'quantum', 'shadow', 'signal',
    'vector', 'matrix', 'optic', 'delta', 'atlas', 'orbit', 'cipher', 'token', 'block', 'ledger', 'packet',
    'kernel', 'daemon', 'shell', 'root', 'stack', 'thread', 'socket', 'buffer', 'blind', 'swift', 'lucky', 'mad',
    'deep', 'wild', 'silver', 'copper', 'crimson', 'amber', 'grey', 'north', 'south', 'urban', 'wired', 'fuzzy',
    'clean', 'busy', 'idle', 'fast', 'hard', 'fresh', 'bold', 'quiet', 'wise', 'sharp', 'drift', 'echo', 'lunar',
    'solar', 'rust', 'glitch', 'vinyl', 'cobalt', 'onyx', 'sable'];
$suffixes = ['line', 'king', 'lord', 'master', 'hunter', 'wolf', 'fox', 'hawk', 'raven', 'bear', 'bull', 'shark',
    'owl', 'byte', 'code', 'dev', 'ops', 'man', 'kid', 'pro', 'ninja', 'pilot', 'rider', 'walker', 'keeper',
    'trader', 'dealer', 'broker', 'porter', 'courier', 'agent', 'boss', 'jr', 'x', 'z'];
$handles = [];
foreach ($prefixes as $prefix) {
    foreach ($suffixes as $suffix) {
        $handles[] = $prefix.$suffix;
    }
}
$handles = $shuffle($handles);
$handles = array_slice($handles, 0, 1600);
foreach ($handles as $index => $handle) {
    if ($index % 3 === 0) {
        $handles[$index] = $handle.mt_rand(1, 999);
    }
}
$handles = array_values(array_unique($handles));

$newPrefix = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra', 'quartz',
    'talon', 'vega', 'lyra', 'orion', 'pyx', 'hazel', 'jasper', 'maple', 'nimbus', 'summit', 'willow', 'yarrow',
    'zephyr', 'basalt', 'cinder', 'fjord', 'glacier', 'harbor', 'iris', 'juniper', 'kelp', 'lagoon', 'moss',
    'opal', 'petrel', 'quay', 'reef', 'thistle', 'umbra', 'verdant', 'wisp', 'xenon', 'yonder', 'zircon',
    'aether', 'birch', 'clover', 'eclipse', 'gale'];
$newSuffix = ['byte', 'loop', 'mesh', 'gate', 'port', 'relay', 'spool', 'trace', 'vault', 'wire', 'knot', 'ridge',
    'peak', 'crest', 'drift', 'forge', 'anvil', 'scale', 'shard', 'ledge', 'path', 'trail', 'probe', 'grid',
    'flux', 'core', 'hood', 'stone', 'brook', 'field'];
$newHandles = [];
foreach ($newPrefix as $prefix) {
    foreach ($newSuffix as $suffix) {
        $newHandles[] = $prefix.$suffix;
    }
}
$newHandles = array_values(array_diff($shuffle($newHandles), $handles));
$pickAuthor = static fn (): string => (mt_rand(0, 100) < 34 && $newHandles !== []) ? $pick($newHandles) : $pick($handles);

$anonHandles = ['anon', 'anonymous', 'nobody', 'whoami', 'nullptr', '0xdead', 'a_n_o_n', 'ghost404', 'null_user',
    'redacted', 'incognito', 'unknown_user', 'void', 'masked', 'anon_7f3a', 'x_anon_x', 'no_one', 'nothere',
    'hidden', 'grey_h4t', 'anon1337', 'n0body', 'user_null', 'deleteduser', 'idk_who', 'stranger', 'unnamed',
    'quiet_one', 'see_nothing', 'alias', 'just_lurking'];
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

$metaPrefixes = ['What would you tell a beginner', 'Which real-world example best explains',
    'What common assumption leads', 'How have your views changed'];
$eraPattern = '/\b(?:19|20)\d{2}\b|Blaster|WannaCry|Heartbleed|CrowdStrike|Snowden|Flash|Internet Explorer'
    .'|Facebook|Bitcoin|pandemic|social networks|IRC|Windows XP|email worm|worm outbreak/';
$formOf = static function (string $title) use ($metaPrefixes, $eraPattern): string {
    foreach ($metaPrefixes as $prefix) {
        if (str_starts_with($title, $prefix)) {
            return 'meta';
        }
    }
    if (preg_match($eraPattern, $title) === 1) {
        return 'era';
    }
    $first = rtrim(strtolower(strtok($title, " \t") ?: ''), "?,'");

    return match ($first) {
        'why' => 'why',
        'how' => 'how',
        'what', "what's" => 'what',
        default => 'check',
    };
};

$replyKinds = ['agree', 'agree', 'add', 'add', 'ask', 'ask', 'experience', 'experience', 'correct', 'warn',
    'tiptalk', 'story', 'meta', 'short', 'short'];
$totals = ['files' => 0, 'answers' => 0, 'replies' => 0];
$warnings = [];

// Every question and answer is dated today; replies stay inside the same day.
$qTs = strtotime(date('Y-m-d').' 07:00');
$dayEnd = strtotime(date('Y-m-d').' 23:30');
$todayStamp = date('j F Y');

foreach ($rows as $index => $field) {
    if (count($field) !== 2) {
        $warnings[] = 'spec row '.($index + 1).' is not slug|title';

        continue;
    }
    [$slug, $title] = [trim($field[0]), trim($field[1])];
    if ($title === '' || preg_match('/^prio-(.+)-q\d+[a-z]*$/', $slug, $match) !== 1) {
        $warnings[] = "spec {$slug} is unreadable";

        continue;
    }
    $angle = $match[1];
    if (! isset($voice['topics'][$angle])) {
        $warnings[] = "spec {$slug} uses unknown angle {$angle}";

        continue;
    }

    mt_srand(crc32($slug));

    $topic = (string) ($voice['topicOf'][$angle] ?? 'privacy');
    $topics = $topicTopics[$topic] ?? 'security';

    $form = $formOf($title);
    $body = [$pick($leads[$form])];
    if (mt_rand(0, 100) < 78) {
        $context = $pick($contexts);
        if (! in_array($context, $body, true)) {
            $body[] = $context;
        }
    }
    if (mt_rand(0, 100) < 88) {
        for ($try = 0; $try < 8; $try++) {
            $tail = $pick($tails);
            if (! in_array($tail, $body, true)) {
                $body[] = $tail;
                break;
            }
        }
    }
    $bodyText = implode("\n", $body);
    // The meta description must stay on one line: the parser reads metadata only until the first
    // line that is not `Key: value`, so a wrapped description would swallow Topics/Tags as body.
    $metaText = $wordTrim(preg_replace('/\s+/u', ' ', $bodyText) ?? $bodyText, 156);

    $ownPool = $voice['topics'][$angle];
    $siblingPool = [];
    foreach ($voice['topics'] as $key => $pool) {
        if ($key !== $angle && ($voice['topicOf'][$key] ?? '') === $topic) {
            $siblingPool = array_merge($siblingPool, $pool);
        }
    }
    $otherPool = $shuffle(array_merge($siblingPool, $shared['general'], $shared['support']));
    $ownQueue = $shuffle($ownPool);
    $ownIndex = 0;
    $nextOwn = static function () use (&$ownQueue, &$ownIndex, $ownPool, $shuffle): string {
        if ($ownIndex >= count($ownQueue)) {
            $ownQueue = $shuffle($ownPool);
            $ownIndex = 0;
        }

        return $ownQueue[$ownIndex++];
    };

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
    $out[] = 'QUESTION '.($index + 96000).' — '.rtrim($title, '?');
    $out[] = 'H1: '.$title;
    $out[] = 'Asked: '.$todayStamp;
    $out[] = 'Asked by: '.$nextAuthor();
    $out[] = 'Slug: '.$slug;
    $out[] = 'Meta title: '.$title;
    $out[] = 'Meta description: '.$metaText;
    $out[] = 'Focus keyword: '.str_replace('-', ' ', preg_replace('/-q\d+[a-z]*$/', '', $slug) ?? $slug);
    $out[] = 'Topics: '.$topics;
    $out[] = 'Tags: '.implode(', ', array_values(array_unique(array_filter(array_map('trim',
        explode(',', $topics.', security, cybersecurity, opsec, 2026'))))));
    $out[] = 'Search intent: informational';
    $out[] = 'Schema: QAPage, FAQPage';
    $out[] = 'Source sites: '.$pick($sites);
    $out[] = '';
    $out[] = $bodyText;
    $out[] = '';

    $answerCount = mt_rand(12, 18);
    $aTs = $qTs;
    $repliesWritten = 0;
    for ($answerIndex = 0; $answerIndex < $answerCount; $answerIndex++) {
        $aTs += mt_rand(12, 50) * 60;
        if ($aTs > $dayEnd) {
            $aTs = $dayEnd;
        }
        $author = $nextAuthor();
        $target = $answerIndex === 0 ? mt_rand(7, 9) : mt_rand(6, 9);
        $bodyLines = [];
        $add = static function (string $line) use (&$bodyLines): void {
            if ($line !== '' && ! in_array($line, $bodyLines, true)) {
                $bodyLines[] = $line;
            }
        };
        $add($nextOwn());
        $add($nextOwn());
        $add(mt_rand(0, 100) < 60 ? $nextOwn() : $pick($otherPool));
        $add(mt_rand(0, 1) === 1 ? $pick($shared['support']) : $pick($shared['tip']));
        if (mt_rand(0, 100) < 32) {
            $add($pick($shared['caveat']));
        }
        for ($try = 0; $try < 40 && count($bodyLines) < $target; $try++) {
            $add(mt_rand(0, 2) === 0 ? $pick($shared['tip']) : $pick($otherPool));
        }

        $like = mt_rand(0, 100) < 78 ? mt_rand(58, 330) : mt_rand(331, 620);
        $out[] = 'Answer '.($answerIndex + 1).' — @'.$author.' — ▲ '.$like.' — '.$stamp($aTs);
        foreach ($bodyLines as $bodyLine) {
            $out[] = $bodyLine;
        }
        $out[] = '';

        $replyCount = mt_rand(10, 22);
        $rTs = $aTs + mt_rand(0, 45) * 60;
        $threadSeen = [$author => true];
        for ($r = 0; $r < $replyCount; $r++) {
            $kind = $pick($replyKinds);
            if (mt_rand(0, 100) < 12) {
                $replyAuthor = $author;
                $replyBody = $pick($shared['authorVoice']);
            } else {
                if (mt_rand(0, 100) < 20) {
                    $replyAuthor = (string) array_rand($threadSeen);
                } else {
                    $replyAuthor = mt_rand(0, 100) < 12 ? $pick($anonHandles) : $pickAuthor();
                }
                $threadSeen[$replyAuthor] = true;
                $replyBody = $pick($shared['replies'][$kind] ?? $shared['replies']['agree']);
                if (mt_rand(0, 100) < 18) {
                    $extraLine = $pick(mt_rand(0, 1) === 1 ? $shared['general'] : $shared['support']);
                    if ($extraLine !== $replyBody) {
                        $replyBody .= ' '.$extraLine;
                    }
                }
            }
            $rTs += mt_rand(1, 22) * 60;
            if ($rTs > $dayEnd) {
                $rTs = $dayEnd;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $repliesWritten++;
        }
        $out[] = '';
    }

    file_put_contents($outDir.'/unit-priority-'.$slug.'.txt', implode("\n", $out)."\n");
    $totals['files']++;
    $totals['answers'] += $answerCount;
    $totals['replies'] += $repliesWritten;
}

printf("generated files=%d answers=%d replies=%d\n", $totals['files'], $totals['answers'], $totals['replies']);
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}
