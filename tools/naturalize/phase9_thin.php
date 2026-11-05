<?php

declare(strict_types=1);

/**
 * PHASE 9 (item 7) — every thin thread and thin hub must be 200 + noindex + absent from the sitemap.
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

$BASE = 'http://localhost/darkquora';
$out = $root.'/reports/naturalize/phase9-thin.txt';
$fh = fopen($out, 'wb');
$say = static function (string $l) use ($fh): void { fwrite($fh, $l."\n"); echo $l, PHP_EOL; };

$thinThreads = DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')->where('q.audience', 'public')
    ->whereRaw("CHAR_LENGTH(TRIM(COALESCE(q.body,''))) < 120")
    ->whereNotExists(fn ($x) => $x->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'q.id')->whereNull('a.hidden_at')->whereNotNull('a.published_at'))
    ->pluck('q.slug')->all();
$thinHubs = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
    ->where(fn ($x) => $x->whereNull('m.hidden')->orWhere('m.hidden', false))
    ->whereRaw('(SELECT COUNT(*) FROM question_topics qt JOIN questions q ON q.id = qt.question_id WHERE qt.topic_id = t.id AND q.hidden_at IS NULL AND q.published_at IS NOT NULL AND q.audience = \'public\') < 20')
    ->pluck('t.slug')->all();

$sm = (string) file_get_contents($root.'/public/sitemap-main.xml');
$targets = array_merge(array_map(static fn ($s) => '/'.$s, $thinThreads), array_map(static fn ($s) => '/topics/'.$s, $thinHubs));

$say('# Phase 9 thin set — '.count($thinThreads).' thin threads + '.count($thinHubs).' thin hubs');

$concurrency = 12;
$queue = $targets;
$running = [];
$mh = curl_multi_init();
$bad = ['status' => [], 'robots' => [], 'insitemap' => []];
$okCount = 0;

$fill = static function () use (&$queue, &$running, $mh, $concurrency, $BASE): void {
    while (count($running) < $concurrency && $queue !== []) {
        $path = array_shift($queue);
        $ch = curl_init($BASE.$path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_HTTPHEADER => ['User-Agent: Googlebot/2.1']]);
        curl_multi_add_handle($mh, $ch);
        $running[(int) $ch] = [$path, $ch];
    }
};
$fill();
do {
    do { $st = curl_multi_exec($mh, $active); } while ($st === CURLM_CALL_MULTI_PERFORM);
    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        $key = (int) $ch;
        [$path] = $running[$key] ?? ['?', null];
        $body = (string) curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        unset($running[$key]);

        $robots = preg_match('/<meta name="robots" content="([^"]*)"/', $body, $r) ? $r[1] : '(none)';
        if ($code !== 200) { $bad['status'][] = $path.' => '.$code; }
        if (! str_contains($robots, 'noindex')) { $bad['robots'][] = $path.' => '.$robots; }
        if (str_contains($sm, '/'.ltrim($path, '/').'<')) { $bad['insitemap'][] = $path; }
        if ($code === 200 && str_contains($robots, 'noindex') && ! str_contains($sm, '/'.ltrim($path, '/').'<')) { $okCount++; }
    }
    if ($active || $running !== []) { $fill(); usleep(2000); }
    $fill();
} while ($active > 0 || $running !== []);
curl_multi_close($mh);

$say('all three conditions met: '.$okCount.' / '.count($targets));
foreach (['status' => 'not 200', 'robots' => 'robots not noindex', 'insitemap' => 'present in sitemap'] as $k => $label) {
    $say($label.': '.count($bad[$k]));
    foreach (array_slice($bad[$k], 0, 20) as $f) { $say('   '.$f); }
}
fclose($fh);
