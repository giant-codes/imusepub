<?php

declare(strict_types=1);

/**
 * PHASE 5b (step 6) — truncate 15% of surviving answers to 20-80 chars at a sentence
 * boundary. Original body kept in answers.body_orig (reversible).
 *
 * Usage: php tools/naturalize/phase5b_text.php [--execute]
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

$rows = DB::table('answers')->whereNull('hidden_at')->whereNotNull('published_at')
    ->whereRaw('CHAR_LENGTH(body) > 80')->orderBy('id')->select('id', 'body')->cursor();

$planned = [];
$skipped = 0;
$sample = [];
foreach ($rows as $a) {
    $id = (int) $a->id;
    if (($id * 7919) % 100 >= 15) { continue; }   // deterministic 15% draw
    $body = trim((string) $a->body);
    // first sentence boundary inside 20..80
    $cut = 0;
    if (preg_match('/^(.{20,80}?[.!?])(\s|$)/u', $body, $m)) {
        $cut = strlen($m[1]);
    } else {
        $window = substr($body, 0, 80);
        $sp = strrpos($window, ' ');
        if ($sp !== false && $sp >= 20) { $cut = $sp; }
    }
    if ($cut < 20) { $skipped++; continue; }
    $short = rtrim(substr($body, 0, $cut));
    $short = rtrim($short, ",;:-");          // do not leave "want,."
    if (! preg_match('/[.!?]$/u', $short)) { $short .= '.'; }
    if (strlen($short) > 80) { continue; }
    $planned[$id] = $short;
    if (count($sample) < 6) { $sample[] = [$id, $body, $short]; }
}

$say($exec ? 'EXECUTE' : 'DRY');
$say('- candidates >80 chars: scanned · truncating '.number_format(count($planned)).' answers ('.$skipped.' skipped, no boundary in window)');
$say('');
foreach ($sample as [$id, $before, $after]) {
    $say('| '.$id.' | '.str_replace('|', '/', mb_substr($before, 0, 90)).'… | '.$after.' |');
}
if (! $exec) {
    $say('');
    $say('DRY RUN — nothing written');
    exit(0);
}
foreach (array_chunk($planned, 2000, true) as $chunk) {
    foreach ($chunk as $id => $short) {
        DB::table('answers')->where('id', $id)->whereNull('body_orig')->update(['body_orig' => DB::raw('body')]);
        DB::table('answers')->where('id', $id)->update(['body' => $short]);
    }
}
$say('');
$say('truncated: '.number_format(count($planned)));
