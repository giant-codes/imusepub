<?php

declare(strict_types=1);

/**
 * Generates the second humanised cyber batch from tools/data/cyber2-specs.txt.
 *
 * Reader questions with human answers and replies, written from the per subtopic pools in
 * tools/data/cyber2-voice.php plus the shared pools in tools/data/cyber-voice.php. Answers
 * mix the own subtopic pool, a sibling pool from the same topic and the general pool, so a
 * thread stays on subject without repeating itself. Authors mix fresh handles with regulars.
 *
 * Date plan: 210 threads in October of the current year, 250 in November (at least 65 of them
 * dated today), 290 spread across January to September, and 200 back across 2013 to 2025.
 * Every answer carries a like floor of 168 to 2947.
 *
 * Output lands in docs/darknet-discussions/unit-cyber2-<slug>.txt. Deterministic.
 *
 * Usage: C:/xampp/php/php.exe tools/generate-cyber2-discussions.php [limit]
 */

$root = dirname(__DIR__);
$outDir = $root.'/docs/darknet-discussions';
$shared = require __DIR__.'/data/cyber-voice.php';
$voice = require __DIR__.'/data/cyber2-voice.php';
$specFile = __DIR__.'/data/cyber2-specs.txt';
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

$bodies = [
    1 => [
        'Every guide turns {T} into a lecture. What is the simple version that actually works?',
        'Every article overcomplicates this. Can someone give me the short version for {T}?',
        'The guides read like manuals. What is the plain version of {T} for a normal person?',
    ],
    2 => [
        'It only clicked for me after a real story, not a definition. What example would you use for {T}?',
        'A concrete case taught me more than any article did. What {T} example lands with you?',
        'Definitions go in one ear. What real world {T} example actually made it stick?',
    ],
    3 => [
        'The same claims get copied around every year. Which {T} myths are actually wrong?',
        'Old advice keeps recycling online. Which {T} myths should we retire?',
        'There is a lot of folklore about this. Which {T} myths do you see repeated most?',
    ],
    4 => [
        'There is a lot of confident advice out there. What would you check before trusting a {T} guide?',
        'Plenty of guides are written to sell something. What makes a {T} source worth trusting?',
        'How do you decide whether a {T} tool or guide is any good before relying on it?',
    ],
    5 => [
        'Without jargon and without fearmongering, how do you explain the {T} risk to an ordinary person?',
        'How do you make {T} land with a friend who does not think about this at all?',
        'What is your plain language way of explaining the {T} risk to someone non technical?',
    ],
    6 => [
        'Every source contradicts the last one. What actually matters most with {T}?',
        'The advice on {T} is all over the place. What genuinely moves the needle?',
        'There is too much conflicting {T} advice. What should a person actually focus on?',
    ],
    7 => [
        'So much of the material is written to sell something. Where do you actually learn {T} properly?',
        'Where do you go to learn {T} without wading through sponsored nonsense?',
        'What source taught you {T} honestly, without the marketing?',
    ],
    8 => [
        'At what point does {T} stop being background noise and start being a real concern?',
        'When does {T} actually matter for an ordinary person rather than being theoretical?',
        'What has to happen before {T} becomes a genuine concern rather than a vague worry?',
    ],
    9 => [
        'New people make the same errors. What should a beginner avoid doing with {T}?',
        'What are the rookie moves that quietly cause problems with {T}?',
        'If someone is new to {T}, what should they steer clear of first?',
    ],
    10 => [
        'How do you tell a real {T} expert from someone who has just read a lot?',
        'What would you ask an expert about {T} to work out if they know their stuff?',
        'Before trusting advice on {T}, what questions separate the expert from the confident?',
    ],
    11 => [
        'It is usually the small line nobody picks up on. What {T} detail gets missed?',
        'There is always one overlooked detail. What is it with {T}?',
        'What part of {T} does everyone skip over, and why does it matter?',
    ],
    12 => [
        'Plenty of this advice is confidently wrong. What makes you doubt a {T} claim?',
        'What signs tell you a claim about {T} is not credible?',
        'How do you spot a shaky {T} claim early on?',
    ],
    13 => [
        'Most people approach this differently a few years in. How has your view of {T} changed?',
        'What changed your mind about {T} over the years?',
        'How did your understanding of {T} shift once you had more experience?',
    ],
    14 => [
        'What belongs on a short {T} checklist that a normal person would actually follow?',
        'If you had to write five {T} checklist items, what would they be?',
        'What would a beginner friendly {T} checklist contain?',
    ],
    15 => [
        'There is a point where careful turns into obsession. Where is the {T} line for you?',
        'Where do sensible {T} habits end and overthinking begin?',
        'How do you stay cautious about {T} without becoming obsessive?',
    ],
    16 => [
        'The gap between a beginner and an experienced person is bigger than people admit. What changes with {T}?',
        'What do experienced people do differently with {T} that beginners never think about?',
        'How does the experienced approach to {T} differ from the beginner version?',
    ],
    17 => [
        'The hard lessons are the useful ones. What do you wish you had known about {T} first?',
        'What is the one practical {T} lesson you learned the hard way?',
        'Looking back, what {T} lesson do you wish someone had told you early?',
    ],
    18 => [
        'A few widely held beliefs quietly cause trouble. Which {T} assumptions burn people most?',
        'Which common assumption about {T} causes the most trouble?',
        'What {T} assumption do people rely on that ends up hurting them?',
    ],
    19 => [
        'There is no single right answer, so what would actually decide it when comparing two {T} approaches?',
        'If you were weighing two ways to do {T}, what would tip the decision?',
        'What factors would you look at first when comparing two {T} approaches?',
    ],
    20 => [
        'So much of it is written for engineers. Where did {T} finally start making sense to you?',
        'What resource made {T} click without drowning you in jargon?',
        'How did you learn {T} without getting lost in technical writing?',
    ],
    21 => [
        'I am starting from scratch and want to do this properly. What order would you take {T} in?',
        'Where would you start today if you were learning {T} properly?',
        'If you were a beginner again, what would your first steps in {T} be?',
    ],
    22 => [
        'Everyone has a theory and they contradict each other. What do people get most wrong about {T}?',
        'What is the biggest misunderstanding about {T}?',
        'What do people consistently get wrong about {T}?',
    ],
    23 => [
        'Something usually has to go wrong first. What made you change your {T} approach?',
        'Has a bad experience changed how you handle {T}? What triggered it?',
        'What pushed you to rethink your {T} habits?',
    ],
    24 => [
        'The early signals are easy to miss. What {T} warning signs make you stop and look twice?',
        'Which {T} warning signs would make you take notice?',
        'What signals in {T} tell you something is off?',
    ],
    25 => [
        'Not everyone wants a subscription or new kit. What is the cheapest sensible {T} setup?',
        'What does a low cost, sensible approach to {T} look like?',
        'How would an ordinary person do {T} cheaply but properly?',
    ],
];

$rows = [];
foreach (file($specFile) ?: [] as $rawLine) {
    $rawLine = trim($rawLine);
    if ($rawLine === '' || $rawLine[0] === '#') {
        continue;
    }
    $rows[] = explode('|', $rawLine);
}
if ($limit > 0) {
    $rows = array_slice($rows, 0, $limit);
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

// Shared board handles plus freshly minted names, so new members post next to the regulars.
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
$handles = array_slice($handles, 0, 1500);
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
$pickAuthor = static fn (): string => (mt_rand(0, 100) < 36 && $newHandles !== []) ? $pick($newHandles) : $pick($handles);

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

$replyKinds = ['agree', 'agree', 'add', 'add', 'ask', 'ask', 'experience', 'experience', 'correct', 'warn',
    'tiptalk', 'story', 'meta', 'short', 'short'];
$totals = ['files' => 0, 'answers' => 0, 'replies' => 0];
$warnings = [];

// Date buckets: 210 October, 250 November (65 of them today), 290 Jan to Sep, 200 older.
$year = (int) date('Y');
$month = (int) date('n');
$octYear = $month >= 10 ? $year : $year - 1;
$novYear = $month >= 11 ? $year : $year - 1;
$maxNovDay = $month === 11 ? (int) date('j') : 30;
$buckets = array_merge(array_fill(0, 210, 'oct'), array_fill(0, 250, 'nov'),
    array_fill(0, 290, 'early'), array_fill(0, 200, 'old'));
$buckets = $shuffle($buckets);
$todayStamp = date('j F Y');
$novSeen = 0;

foreach ($rows as $index => $field) {
    if (count($field) !== 4) {
        $warnings[] = 'spec row '.($index + 1).' has '.count($field).' fields';

        continue;
    }
    [$slug, $title, $pattern, $angle] = $field;
    if ($slug === '' || $title === '' || ! isset($bodies[(int) $pattern])) {
        $warnings[] = "spec {$slug} is incomplete";

        continue;
    }

    mt_srand(crc32($slug));

    $topic = (string) ($voice['topicOf'][$angle] ?? 'privacy');
    $topics = $topicTopics[$topic] ?? 'security';
    $subtopicPhrase = str_replace('-', ' ', $angle);
    $variants = $bodies[(int) $pattern];
    $body = strtr($variants[$index % 3] ?? $variants[0], ['{T}' => $subtopicPhrase]);

    $ownPool = $voice['topics'][$angle] ?? $shared['general'];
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

    $bucket = $buckets[$index] ?? 'early';
    if ($bucket === 'oct') {
        $qTs = strtotime(sprintf('%04d-10-%02d 09:00', $octYear, mt_rand(1, 31)));
    } elseif ($bucket === 'nov') {
        $novSeen++;
        $day = $novSeen <= 65 ? (int) date('j') : mt_rand(1, $maxNovDay);
        $qTs = strtotime(sprintf('%04d-11-%02d 09:00', $novYear, $day));
    } elseif ($bucket === 'old') {
        $qTs = strtotime(sprintf('%04d-%02d-%02d 09:00', mt_rand(2013, 2025), mt_rand(1, 12), mt_rand(1, 28)));
    } else {
        $qTs = strtotime(sprintf('%04d-%02d-%02d 09:00', $year, mt_rand(1, 9), mt_rand(1, 28)));
    }
    $winHard = $qTs + 22 * 3600;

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
    $out[] = 'QUESTION '.($index + 95000).' — '.rtrim($title, '?');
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
        $add(mt_rand(0, 1) === 1 ? $pick($shared['support']) : $pick($shared['tip']));
        if (mt_rand(0, 100) < 35) {
            $add($pick($shared['caveat']));
        }
        for ($try = 0; $try < 30 && count($bodyLines) < $target; $try++) {
            $add(mt_rand(0, 1) === 1 ? $pick($shared['support']) : $pick($shared['tip']));
        }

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
            $rTs += mt_rand(0, 40) * 60;
            if ($rTs > $winHard) {
                $rTs = $winHard;
            }
            $out[] = '@'.$replyAuthor.' — '.$replyBody.' — '.$stamp($rTs);
            $repliesWritten++;
        }
        $out[] = '';
    }

    file_put_contents($outDir.'/unit-cyber2-'.$slug.'.txt', implode("\n", $out)."\n");
    $totals['files']++;
    $totals['answers'] += $answerCount;
    $totals['replies'] += $repliesWritten;
}

printf("generated files=%d answers=%d replies=%d\n", $totals['files'], $totals['answers'], $totals['replies']);
foreach ($warnings as $warning) {
    echo 'WARN ', $warning, PHP_EOL;
}

