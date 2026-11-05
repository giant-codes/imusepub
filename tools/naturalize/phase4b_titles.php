<?php

declare(strict_types=1);

/**
 * PHASE 4b — strip template title patterns, resolve the collisions the strip creates,
 * and backfill uniqueness. Dry-run by default; pass --execute to write.
 *
 * Usage: php tools/naturalize/phase4b_titles.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$exec = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };

/** The only strip pattern that changes text the user asked to keep. */
$transform = static function (string $t): string {
    $new = $t;
    $new = str_replace(', explained without any jargon', '', $new);
    $new = str_replace(' Explained Without Any Jargon', '', $new);
    $new = preg_replace('/ in [A-Za-z]+ 20\d\d/iu', '', $new) ?? $new;
    $new = preg_replace('/ in 20\d\d/iu', '', $new) ?? $new;
    $new = preg_replace('/^Top\s+/u', '', $new) ?? $new;
    $new = preg_replace('/\s+([?,])/u', '$1', $new) ?? $new;
    $new = trim(preg_replace('/\s{2,}/u', ' ', $new) ?? $new);

    return $new;
};

$rows = DB::table('questions')->orderBy('id')->get(['id', 'title', 'hidden_at']);

/* Which ids do we even consider? Those matching a template pattern on a word boundary. */
$matchesPattern = static function (string $t): ?string {
    if (stripos($t, 'Explained Without Any Jargon') !== false) return 'Explained Without Any Jargon';
    if (stripos($t, 'Complete Guide') !== false) return 'Complete Guide';
    if (stripos($t, 'Everything You Need to Know') !== false) return 'Everything You Need to Know';
    if (preg_match('/[[:<:]]Ultimate[[:>:]]/', $t)) return 'Ultimate';
    if (preg_match('/^Top /', $t)) return 'Top (prefix)';
    if (preg_match('/\bin 20\d\d\b/i', $t)) return 'in 20xx';

    return null;
};

$say($exec ? 'EXECUTE' : 'DRY');
$say(str_repeat('=', 96));

/* Loose (substring) patterns are what Phase 4a flagged; strict ones use word boundaries. */
$loosePattern = static function (string $t): ?string {
    foreach (['Explained Without Any Jargon', 'Complete Guide', 'Everything You Need to Know', 'Ultimate', 'Top ', 'in 20'] as $p) {
        if (stripos($t, $p) !== false) return $p;
    }

    return null;
};

$changes = [];
$skips = [];
foreach ($rows as $q) {
    $title = (string) $q->title;
    $loose = $loosePattern($title);
    if ($loose === null) {
        continue;
    }
    $strict = $matchesPattern($title);
    if ($strict === null) {
        $why = 'substring only, no word boundary';
        if ($loose === 'Ultimate') {
            $why = '"Ultimate" is only a substring of the adverb "Ultimately"';
        } elseif ($loose === 'Top ') {
            $near = [];
            foreach (['Stop', 'Desktop', 'GameStop', 'Gamestop', 'laptop'] as $w) {
                if (stripos($title, $w) !== false) { $near[] = $w; }
            }
            if (preg_match('/\bTop\b/', $title)) {
                $why = 'the word "Top" is used normally, not as a leading "Top N" prefix (e.g. "Top of the list", "Top Ups")';
            } else {
                $why = $near === []
                    ? '"Top " appears only inside another word'
                    : 'the "Top " match sits inside another word: '.implode(', ', array_unique($near));
            }
        }
        $skips[] = [$q->id, $loose, $title, $why];
        continue;
    }
    $new = $transform($title);
    if ($new === $title) {
        $skips[] = [$q->id, $strict, $title, 'word present but it is not the marketing template (e.g. "Top of the list", "Top Ups")'];
        continue;
    }
    $changes[$q->id] = [$title, $new, $strict];
}

$say('CHANGES ('.count($changes).')');
$say('');
$say('| id | pattern | before | after |');
$say('|---|---|---|---|');
foreach ($changes as $id => [$before, $after, $pattern]) {
    $say('| '.$id.' | '.$pattern.' | '.str_replace('|', '/', $before).' | '.str_replace('|', '/', $after).' |');
}

$say('');
$say('SKIPS ('.count($skips).') — pattern matched but the text is not the marketing template');
$say('');
$say('| id | pattern | title | reason |');
$say('|---|---|---|---|');
foreach ($skips as [$id, $pattern, $title, $reason]) {
    $say('| '.$id.' | '.$pattern.' | '.str_replace('|', '/', $title).' | '.$reason.' |');
}

/* ---------- uniqueness: against all other live threads AND against each other ---------- */
$norm = static fn (string $t): string => trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/u', ' ', mb_strtolower(trim($t))) ?? '') ?? '');
$liveByNorm = [];
foreach (DB::table('questions')->whereNull('hidden_at')->get(['id', 'title']) as $q) {
    $liveByNorm[$norm((string) $q->title)][] = (int) $q->id;
}

$final = [];
$resolution = [];
$seen = [];
foreach ($changes as $id => [$before, $after, $pattern]) {
    $candidate = $after;
    $n = $norm($candidate);
    $clash = [];
    foreach ($liveByNorm[$n] ?? [] as $other) {
        if ($other !== $id) { $clash[] = $other; }
    }
    foreach ($seen[$n] ?? [] as $other) { $clash[] = $other; }
    if ($clash !== []) {
        $suffix = 2;
        while (isset($liveByNorm[$norm($candidate.' ('.$suffix.')')]) || isset($seen[$norm($candidate.' ('.$suffix.')')])) { $suffix++; }
        $resolution[$id] = [$before, $candidate, implode(',', array_unique($clash))];
        $candidate .= ' ('.$suffix.')';
    }
    $final[$id] = $candidate;
    $seen[$norm($candidate)][] = $id;
}

$say('');
$say('COLLISIONS FOUND: '.count($resolution));
if ($resolution !== []) {
    $say('');
    $say('| id | would-have-become | clashed with | resolved to |');
    $say('|---|---|---|---|');
    foreach ($resolution as $id => [$before, $would, $with]) {
        $say('| '.$id.' | '.str_replace('|', '/', $would).' | '.$with.' | '.str_replace('|', '/', $final[$id]).' |');
    }
}

/* duplicate check among the new set */
$finalNorm = array_map($norm, $final);
$dupFinal = array_filter(array_count_values($finalNorm), static fn ($c) => $c > 1);
$say('');
$say('duplicates inside the new set: '.(count($dupFinal) ? implode(', ', array_keys($dupFinal)) : 'none'));

if ($exec) {
    DB::transaction(function () use ($final, $changes) {
        foreach ($final as $id => $title) {
            DB::table('questions')->where('id', $id)->update(['title' => $title]);
            // Keep a vestigial seo_title in step when it merely repeated the old template.
            $seo = DB::table('question_seo')->where('question_id', $id)->first();
            if ($seo && ! empty($seo->seo_title) && $seo->seo_title === $changes[$id][0]) {
                DB::table('question_seo')->where('question_id', $id)->update(['seo_title' => $title, 'updated_at' => now()]);
            }
        }
    });
    $say('');
    $say('written: '.count($final).' titles');
}

$say(str_repeat('=', 96));
$say($exec ? 'EXECUTED' : 'DRY RUN — nothing written');
