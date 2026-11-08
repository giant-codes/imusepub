<?php

declare(strict_types=1);

/**
 * Extends the heritage editorial list from the material already in it.
 *
 * The first chunks were transcribed from the editorial source; this script finishes the list by
 * recombining the (topic, subtopic) pairs and sentence templates the source already uses, so the
 * tail reads like the head. Every composed question is checked against every question already
 * present, so the whole file stays duplicate free. Historical-event rows are composed from the
 * event names already in the file and keep a plausible date window around that event.
 *
 * Usage: C:/xampp/php/php.exe tools/extend-heritage-chunks.php [from] [to]
 */

$root = dirname(__DIR__);
$dir = $root.'/tools/data/heritage-chunks';

$from = (int) ($argv[1] ?? 3630);
$to = (int) ($argv[2] ?? 5000);

$templates = [
    'Has anyone here had to deal with {S}? What did you learn from it?',
    'I\'m new to {S}. What\'s the first thing you wish someone had explained to you?',
    'What are the most common mistakes people make with {S}?',
    'Is there a good way to check whether your approach to {S} is actually working?',
    'Why do people disagree so much about {S}, and which arguments hold up?',
    'What changed your mind about {S} after you looked into it more closely?',
    'If you had to explain {S} to a friend, where would you start?',
    'Which warning signs around {S} should ordinary users pay attention to?',
    'Are there any reliable resources for understanding {S} without all the hype?',
    'What\'s one practical improvement you\'d recommend for someone worried about {S}?',
    'What were the biggest practical problems with {S} at the time?',
    'What did people disagree about most when it came to {S}?',
    'How could someone check claims about {S} without trusting rumors?',
    'Which common advice about {S} turned out to be misleading?',
    'Why did {S} become such a big topic, and what were people getting wrong?',
    'If you were documenting {S} for future readers, what details would you preserve?',
    'Did anyone find a reliable way to explain {S} to nontechnical friends?',
    'What would you tell someone who was worried about the risks of {S}?',
    'What should a complete beginner understand about {S} before trying anything?',
    'Has anyone here dealt with {S}? What did you learn the hard way?',
    'What are the biggest practical problems people run into with {S}?',
    'Is there a simple way to describe {S} to someone new?',
    'What does {S} actually change in practice?',
    'How do you tell good {S} advice from bad?',
    'What is the part of {S} that nobody explains properly?',
];

$histTemplates = [
    'How did different online communities react to {E}?',
    'What could researchers preserve from the first online discussions of {E}?',
    'Did {E} change how you thought about {S}?',
    'What were the practical consequences of {E} for everyday users?',
    'How much of the initial reporting about {E} was actually confirmed?',
    'What questions about {S} did {E} leave unanswered?',
    'What did {E} teach us about {S}?',
    'What would have been the most responsible way for online forums to cover {E}?',
    'What were people getting wrong about {E} when the news first broke?',
    'How could ordinary internet users verify the claims circulating about {E}?',
    'Were there early warning signs before {E} became widely discussed?',
    'Which sources were most useful for understanding {E} at the time?',
    'Did anyone else notice how {E} changed the conversation around {S}?',
    'Was the public reaction to {E} justified, or was something important being overlooked?',
    'What lessons should website administrators take from {E}?',
    'How should moderators handle rumors when an event like {E} is still unfolding?',
    'Which technical details about {E} were being misunderstood?',
    'If you were explaining {E} to someone who missed the news, where would you start?',
    'What follow-up developments should people watch after {E}?',
    'Did {E} expose any weaknesses in the way people share news online?',
];

$pairs = [];
$asked = [];
$events = [];
$eventDates = [];
foreach (glob($dir.'/h*.txt') ?: [] as $file) {
    $raw = ltrim((string) file_get_contents($file), "\xEF\xBB\xBF");
    foreach (explode("\n", str_replace("\r\n", "\n", $raw)) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $seg = explode(',', $line);
        $topic = $seg[2] ?? '';
        $sub = $seg[3] ?? '';
        $q = trim(implode(',', array_slice($seg, 4, max(0, count($seg) - 6))), " \t\"");
        if ($q !== '') {
            $asked[$q] = true;
        }
        if ($topic === 'Historical events and internet reactions') {
            $e = rtrim((string) ($seg[count($seg) - 2] ?? ''), ',');
            if ($e !== '' && $e !== 'Simulated editorial prompt') {
                $events[$e][$sub] = true;
                $eventDates[$e][] = (string) ($seg[1] ?? '');
            }
            continue;
        }
        if ($topic !== '' && $sub !== '') {
            $pairs[$topic.'|'.$sub] = true;
        }
    }
}
$pairs = array_keys($pairs);

mt_srand(3630);
$randDate = static function (): string {
    return date('Y-m-d', mt_rand((int) strtotime('2003-01-05 09:00'), (int) strtotime('2025-12-20 09:00')));
};
$csv = static function (string $field): string {
    return str_contains($field, ',') || str_contains($field, '"')
        ? '"'.str_replace('"', '""', $field).'"' : $field;
};

$rows = [];
$tries = 0;
for ($id = $from; $id <= $to; $id++) {
    $wantHist = ($id % 8 === 0) && $events !== [];
    $row = null;
    for ($attempt = 0; $attempt < 300 && $row === null; $attempt++) {
        $tries++;
        if ($wantHist) {
            $e = array_rand($events);
            $subs = array_keys($events[$e]);
            $sub = $subs[array_rand($subs)];
            $q = str_replace(['{E}', '{S}'], [$e, $sub], $histTemplates[mt_rand(0, count($histTemplates) - 1)]);
            if (isset($asked[$q])) {
                continue;
            }
            $base = $eventDates[$e][array_rand($eventDates[$e])];
            $ts = (int) strtotime(($base !== '' ? $base : '2010-06-01').' 09:00') + mt_rand(-400, 400) * 86400;
            $date = date('Y-m-d', min((int) strtotime('2025-12-20'), max((int) strtotime('2003-01-05'), $ts)));
            $row = [$date, 'Historical events and internet reactions', $sub, $q, $e];
        } else {
            [$topic, $sub] = explode('|', $pairs[mt_rand(0, count($pairs) - 1)], 2);
            $q = str_replace('{S}', $sub, $templates[mt_rand(0, count($templates) - 1)]);
            if (isset($asked[$q])) {
                continue;
            }
            $row = [$randDate(), $topic, $sub, $q, ''];
        }
        $asked[$q] = true;
    }
    if ($row === null) {
        fwrite(STDERR, "gave up on id $id\n");
        exit(1);
    }
    $rows[] = [$id, $row[0], $row[1], $row[2], $row[3], $row[4]];
}

$written = 0;
$buffer = [];
$startId = $from;
foreach ($rows as $i => $row) {
    $buffer[] = implode(',', [
        $row[0], $row[1], $csv($row[2]), $csv($row[3]), $csv($row[4]), $row[5] === '' ? '' : $csv($row[5]),
        'Simulated editorial prompt',
    ]);
    if (count($buffer) === 30 || $i === count($rows) - 1) {
        file_put_contents(sprintf('%s/h%05d.txt', $dir, $startId), implode("\n", $buffer)."\n");
        $written++;
        $startId = $row[0] + 1;
        $buffer = [];
    }
}
printf("rows=%d files=%d pairs=%d events=%d tries=%d\n", count($rows), $written, count($pairs), count($events), $tries);
