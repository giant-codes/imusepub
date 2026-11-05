<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
$BASE = 'http://localhost/darkquora';
$urls = [];
foreach (glob($root.'/public/sitemap-main.xml') as $f) {
    preg_match_all('#<loc>([^<]+)</loc>#', (string) file_get_contents($f), $m);
    foreach ($m[1] as $l) { $p = str_replace('http://localhost/darkquora', '', $l); if (preg_match('#^/[^/]+$#', $p) && ! in_array($p, ['/', '/about', '/topics', '/people', '/guides'], true)) { $urls[$p] = 1; } }
}
$urls = array_keys($urls);
$n = (int) ($argv[1] ?? 300);
$step = max(1, (int) floor(count($urls) / $n));
$targets = [];
for ($i = 0; $i < count($urls); $i += $step) { $targets[] = $urls[$i]; }
echo 'probing '.count($targets).' URLs at concurrency 12'.PHP_EOL;

$mh = curl_multi_init();
$running = [];
$fail = [];
$queue = $targets;
$add = static function () use (&$queue, &$running, $mh, $BASE): void {
    while (count($running) < 12 && $queue !== []) {
        $p = array_shift($queue);
        $ch = curl_init($BASE.$p);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['User-Agent: Googlebot/2.1']]);
        curl_multi_add_handle($mh, $ch);
        $running[(int) $ch] = [$p, $ch];
    }
};
$add();
do {
    do { $st = curl_multi_exec($mh, $active); } while ($st === CURLM_CALL_MULTI_PERFORM);
    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        $k = (int) $ch;
        [$p] = $running[$k] ?? ['?', null];
        $body = (string) curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        unset($running[$k]);
        if ($code !== 200) {
            preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $body, $h);
            $fail[] = $p.' => '.$code.' :: '.trim(strip_tags($h[1] ?? ''));
            echo 'FAIL '.$p.' => '.$code.PHP_EOL;
        }
    }
    if ($active || $running !== []) { $add(); usleep(2000); }
    $add();
} while ($active > 0 || $running !== []);
curl_multi_close($mh);
echo 'failures: '.count($fail).' / '.count($targets).PHP_EOL;
