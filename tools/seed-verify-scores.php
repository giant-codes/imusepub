<?php

declare(strict_types=1);

/**
 * Keep questions.verify_score believable: nothing reads "0/10 confirmed", and carding-method
 * threads read like the premium threads they are.
 *
 * The "Confirm recent context" counter on a thread renders this column, so a freshly imported
 * batch otherwise shows 0/10 until somebody clicks. Every thread therefore gets a starting score,
 * and the tool only ever raises one:
 *
 *   - missing or under 6.0       -> 6.0, or 6.5 to 9.5   (nothing sits at or below 5/10)
 *   - carding methods under 8.5  -> 8.5, 9.0 or 9.5     (the method threads lead the scale)
 *   - corroborated (verified_at) -> 10.0
 *
 * A "carding method" is the site's own definition: HubPriority::METHOD / HOW_TO_CARD titles
 * ("how do you card ...", "... carding method", "cc to btc") plus anything whose title says
 * "method", plus every title authored in a carding batch spec file (tools/data/carding*-specs.txt,
 * cardex-specs.txt, fullz-specs.txt).
 *
 * Raise-only, so a reader's +0.5 click is never overwritten, and deterministic per id, so a rerun
 * is a no-op. Chunked by id.
 *
 * Usage: C:/xampp/php/php.exe tools/seed-verify-scores.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use App\Support\HubPriority;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);

if (! Schema::hasColumn('questions', 'verify_score')) {
    fwrite(STDERR, "questions.verify_score is missing, run php artisan migrate first\n");
    exit(1);
}

const GENERAL_FLOOR = 6.0;
const METHOD_FLOOR = 8.5;

/** Mirrors the original distribution: a rare 6.0, otherwise 6.5 to 9.5 in half points. */
$general = static function (int $id): float {
    $h = crc32('vs'.$id) % 100;

    return $h % 10 === 0 ? 6.0 : 6.5 + (($h % 7) * 0.5);
};

/** Method threads sit in the top band, still varied. */
$method = static fn (int $id): float => 8.5 + ((crc32('vsm'.$id) % 3) * 0.5);

/** The site's own definition of a carding-method thread, plus any title that says "method". */
$methodTitles = [];
foreach (['carding-specs', 'carding2-specs', 'carding3-specs', 'cardex-specs', 'cardinghub-specs',
    'cardingsecrets-specs', 'cardingsecrets-remaining-specs', 'fullz-specs'] as $specFile) {
    foreach (file(__DIR__.'/data/'.$specFile.'.txt') ?: [] as $raw) {
        $line = trim($raw);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $methodTitles[explode('|', $line)[1]] = true;
    }
}

$isMethod = static fn (?string $title): bool => HubPriority::forTitle($title) >= HubPriority::METHOD
    || stripos((string) $title, 'method') !== false
    || isset($methodTitles[trim((string) $title)]);

$corroborated = 0;
$generalRaised = 0;
$methodRaised = 0;
$kept = 0;

DB::table('questions')->select('id', 'title', 'verify_score', 'verified_at')->orderBy('id')->chunkById(1000,
    function ($rows) use (&$corroborated, &$generalRaised, &$methodRaised, &$kept, $general, $method, $isMethod, $dry): void {
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $score = $row->verify_score === null ? null : (float) $row->verify_score;

            if ($row->verified_at !== null) {
                if ($score === null || $score < 10.0) {
                    if (! $dry) {
                        DB::table('questions')->where('id', $id)->update(['verify_score' => 10.0]);
                    }
                    $corroborated++;
                } else {
                    $kept++;
                }

                continue;
            }

            $methodThread = $isMethod($row->title);
            $floor = $methodThread ? METHOD_FLOOR : GENERAL_FLOOR;
            if ($score !== null && $score >= $floor) {
                $kept++;

                continue;
            }

            $target = $methodThread ? $method($id) : $general($id);
            if (! $dry) {
                DB::table('questions')->where('id', $id)->update(['verify_score' => $target]);
            }
            if ($methodThread) {
                $methodRaised++;
            } else {
                $generalRaised++;
            }
        }
    }, 'id', 'id');

$stats = DB::table('questions')->selectRaw('MIN(verify_score) lo, MAX(verify_score) hi, ROUND(AVG(verify_score), 2) av,'
    .' SUM(verify_score IS NULL) nulls, SUM(verify_score < ?) under_general, SUM(verify_score < ?) under_method')
    ->setBindings([GENERAL_FLOOR, METHOD_FLOOR])->first();

printf("%s general_raised=%d method_raised=%d corroborated=%d kept=%d | after: min=%s max=%s avg=%s nulls=%s under6=%s under8.5=%s\n",
    $dry ? 'DRY' : 'DONE', $generalRaised, $methodRaised, $corroborated, $kept,
    $stats->lo, $stats->hi, $stats->av, $stats->nulls, $stats->under_general, $stats->under_method);
