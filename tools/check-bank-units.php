<?php

declare(strict_types=1);

/**
 * Validates the bank-cluster unit files before import: parser/gate eligibility, answer and
 * reply counts, meta length, keyword placement, counter ranges and the banned vocabulary.
 *
 * Usage: C:/xampp/php/php.exe tools/check-bank-units.php [glob]
 */

require __DIR__.'/../vendor/autoload.php';

use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;

$root = dirname(__DIR__);
$glob = $argv[1] ?? 'unit-bank-*.txt';
$files = glob($root.'/docs/darknet-discussions/'.$glob) ?: [];
sort($files);

$parser = new ProvisionalTextParser();
$gate = new QuestionUnitEligibility();
$profile = ImportProfile::fromJson((string) file_get_contents($root.'/docs/discussion-import/local-structural-import-profile.json'));

$banned = ['delve', 'landscape', 'robust', 'seamless', 'in today\'s world', 'it\'s worth noting', 'furthermore', 'moreover', 'ultimately', 'testament', 'navigate the complexities'];
$seenSlugs = [];
$problems = 0;
$answersTotal = 0;

foreach ($files as $file) {
    $name = basename($file);
    $bytes = (string) file_get_contents($file);
    $result = $parser->parse($bytes);
    $issues = $result['issues'] ?? [];
    foreach ($result['units'] as $index => $unit) {
        $eligibility = $gate->evaluate($unit, $result, hash('sha256', $name), hash('sha256', $bytes), $index + 1, $profile->hash);
        if ($eligibility['status'] !== 'source_validated') {
            printf("HELD %-60s %s\n", $name, implode(',', $eligibility['reasons']));
            $problems++;
        }
        $meta = '';
        $kw = '';
        foreach ($unit['unknown_metadata'] ?? [] as $field) {
            if (strcasecmp((string) $field['key'], 'Meta description') === 0) {
                $meta = (string) $field['value'];
            }
            if (strcasecmp((string) $field['key'], 'Focus keyword') === 0) {
                $kw = (string) $field['value'];
            }
        }
        $meta = $meta !== '' ? $meta : (string) ($unit['metadata']['Meta description'][0]['raw'] ?? '');
        $slug = (string) ($unit['metadata']['Slug'][0]['raw'] ?? '');
        $seenSlugs[$slug] = ($seenSlugs[$slug] ?? 0) + 1;
        $title = (string) $unit['question_title_source'];

        if ($meta === '') {
            $meta = (string) ($unit['metadata']['Meta description'][0]['raw'] ?? '');
        }
        $len = mb_strlen($meta);
        if ($len < 140 || $len > 158) {
            printf("META   %-60s %d chars\n", $name, $len);
            $problems++;
        }
        if ($kw !== '' && stripos($meta, $kw) === false) {
            printf("META-KW %-60s keyword missing from meta\n", $name);
            $problems++;
        }
        if (mb_strlen($title) > 90) {
            printf("TITLE  %-60s %d chars\n", $name, mb_strlen($title));
            $problems++;
        }
        $answerCount = count($unit['answers']);
        $answersTotal += $answerCount;
        if ($answerCount < 9 || $answerCount > 16) {
            printf("COUNT  %-60s %d answers\n", $name, $answerCount);
            $problems++;
        }
        $kwHits = 0;
        foreach ($unit['answers'] as $ai => $answer) {
            $body = (string) $answer['body'];
            if ($kw !== '') {
                $kwHits += substr_count(strtolower($body), strtolower($kw));
            }
            if (count($answer['replies']) < 1) {
                printf("REPLY  %-60s answer %d has no reply\n", $name, $ai + 1);
                $problems++;
            }
            foreach ($answer['counters'] as $counter) {
                $v = (int) $counter['value_decimal'];
                if ($v < 57 || $v > 400) {
                    printf("LIKE   %-60s answer %d counter %d\n", $name, $ai + 1, $v);
                    $problems++;
                }
            }
        }
        if ($kw !== '' && $kwHits > 3) {
            printf("KWTOT  %-60s keyword %d times in bodies\n", $name, $kwHits);
            $problems++;
        }
        if ($kw !== '' && $answerCount > 0) {
            $firstWords = implode(' ', array_slice(preg_split('/\s+/', (string) $unit['answers'][0]['body']) ?: [], 0, 60));
            if (stripos($firstWords, $kw) === false) {
                printf("KWFIRST %-60s keyword not in first 60 words\n", $name);
                $problems++;
            }
        }
        foreach ($banned as $word) {
            if (stripos($bytes, $word) !== false) {
                printf("BANNED %-60s %s\n", $name, $word);
                $problems++;
            }
        }
        foreach (['E_PREAMBLE_UNASSIGNED', 'E_METADATA_UNKNOWN', 'E_ANSWER_HEADER_AMBIGUOUS', 'E_REPLY_HEADER_UNRESOLVED'] as $code) {
            if (in_array($code, $issues, true)) {
                printf("ISSUE  %-60s %s\n", $name, $code);
                $problems++;
            }
        }
    }
}

foreach ($seenSlugs as $slug => $count) {
    if ($count > 1) {
        printf("DUP    %s x%d\n", $slug, $count);
        $problems++;
    }
}

printf("\nfiles=%d answers=%d problems=%d\n", count($files), $answersTotal, $problems);
