<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$BASE = 'http://localhost/darkquora/';
$fetch = static function (string $url, ?string $host = null): array {
    $ch = curl_init($url);
    $headers = ['User-Agent: Googlebot/2.1'];
    if ($host) { $headers[] = 'Host: '.$host; }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $headers]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr($raw, 0, $hsize);
    $body = substr($raw, $hsize);
    $loc = '';
    if (preg_match('/^Location:\s*(.+)$/mi', $head, $m)) { $loc = trim($m[1]); }
    return [$code, $loc, $body];
};
$robotsOf = static function (string $html): string {
    return preg_match('/<meta name="robots" content="([^"]*)"/', $html, $m) ? $m[1] : '(none)';
};
$canonOf = static function (string $html): string {
    return preg_match('/<link rel="canonical" href="([^"]*)"/', $html, $m) ? $m[1] : '(none)';
};

echo "== 1. www -> apex, hop count ==\n";
foreach (['', 'topics/method', 'what-is-carding', 'about?x=1&y=2'] as $p) {
    [$code, $loc] = $fetch($BASE.$p, 'www.darkquora.com');
    echo '  /'.$p." => ".$code.' Location: '.$loc.PHP_EOL;
    if ($loc !== '') {
        $target = str_replace('https://darkquora.com', 'http://localhost/darkquora', $loc);
        [$c2, $l2] = $fetch($target);
        echo '     hop 2 against apex host: '.$c2.' (no further redirect)'.($l2 !== '' ? ' -> '.$l2 : '').PHP_EOL;
    }
}

echo "\n== 2. ten random public URLs ==\n";
$slugs = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public')
    ->inRandomOrder()->limit(6)->pluck('slug')->all();
$urls = array_merge(array_map(static fn ($s) => (string) $s, array_merge(['', 'topics', 'about'], $slugs, ['topics/method'])));
$bad = 0;
foreach ($urls as $u) {
    [$code, , $body] = $fetch($BASE.$u);
    $canon = $canonOf($body);
    $robots = $robotsOf($body);
    $selfCanonical = $canon !== '(none)' && rtrim($canon, '/') === rtrim($BASE.$u, '/');
    $apex = ! str_contains($canon, '//www.');
    $blocked = str_contains($robots, 'noindex');
    if ($code !== 200 || ! $selfCanonical || ! $apex || $blocked) { $bad++; }
    echo '  '.str_pad('/'.$u, 42).' '.$code.' canon='.($selfCanonical ? 'self' : $canon).' apex='.($apex ? 'y' : 'n').' robots='.$robots.PHP_EOL;
}
echo '  failures: '.$bad.PHP_EOL;

echo "\n== 3. sitemap sanity (sampled) ==\n";
$locs = [];
foreach (glob($root.'/public/sitemap-*.xml') as $f) {
    if (preg_match_all('#<loc>([^<]+)</loc>#', (string) file_get_contents($f), $m)) {
        foreach ($m[1] as $l) { $locs[] = $l; }
    }
}
$pageLocs = array_values(array_filter($locs, static fn ($l) => ! str_contains($l, 'sitemap-')));
echo '  urls across files: '.count($locs).' · page urls: '.count($pageLocs).PHP_EOL;
$step = max(1, (int) floor(count($pageLocs) / 120));
$checked = 0; $not200 = 0; $noindexed = 0; $nonApex = 0;
for ($i = 0; $i < count($pageLocs); $i += $step) {
    $raw = $pageLocs[$i];
    $path = str_starts_with($raw, 'http') ? (string) parse_url($raw, PHP_URL_PATH) : $raw;
    $path = str_replace('/darkquora', '', $path);
    [$code, , $body] = $fetch($BASE.ltrim($path, '/'));
    $checked++;
    if ($code !== 200) { $not200++; if ($not200 < 6) { echo '  NOT200 '.$code.' '.$path.PHP_EOL; } continue; }
    if (str_contains($robotsOf($body), 'noindex')) { $noindexed++; if ($noindexed < 6) { echo '  NOINDEX '.$path.PHP_EOL; } }
    if (str_contains($canonOf($body), '//www.')) { $nonApex++; }
}
echo '  checked '.$checked.' · not-200 '.$not200.' · noindexed '.$noindexed.' · non-apex canonical '.$nonApex.PHP_EOL;

echo "\n== 4. noindex set matches rule 3 ==\n";
$thin = (int) DB::selectOne("SELECT COUNT(*) c FROM questions q WHERE q.published_at IS NOT NULL AND q.hidden_at IS NULL AND q.audience='public' AND CHAR_LENGTH(TRIM(COALESCE(q.body,''))) < 120 AND NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL)")->c;
$zeroAll = (int) DB::selectOne("SELECT COUNT(*) c FROM questions q WHERE q.published_at IS NOT NULL AND q.hidden_at IS NULL AND q.audience='public' AND NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL)")->c;
$smallTopics = (int) DB::selectOne('SELECT COUNT(*) c FROM topics t LEFT JOIN topic_admin_metadata m ON m.topic_id = t.id WHERE (m.hidden IS NULL OR m.hidden = 0) AND (SELECT COUNT(*) FROM question_topics qt JOIN questions q ON q.id = qt.question_id WHERE qt.topic_id = t.id AND q.hidden_at IS NULL AND q.published_at IS NOT NULL) < 20')->c;
echo '  rule 3a thin threads (0 visible answers AND body < 120): '.$thin.PHP_EOL;
echo '  zero-answer threads kept indexable (body >= 120): '.($zeroAll - $thin).PHP_EOL;
echo '  rule 3b topics under 20 threads: '.$smallTopics.PHP_EOL;
foreach ([['/search?q=bin', true], ['/login', true], ['/signup', true], ['/', false], ['/about', false]] as [$u, $want]) {
    [, , $b] = $fetch($BASE.ltrim($u, '/'));
    $r = $robotsOf($b);
    echo '  '.str_pad($u, 16).' robots='.$r.' expected '.($want ? 'noindex' : 'index').' => '.(str_contains($r, 'noindex') === $want ? 'ok' : 'MISMATCH').PHP_EOL;
}
$qbase = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public');
$s = (clone $qbase)->whereRaw("CHAR_LENGTH(TRIM(COALESCE(body,''))) < 120")
    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'questions.id')->whereNull('a.hidden_at')->whereNotNull('a.published_at'))
    ->limit(3)->pluck('slug')->all();
foreach ($s as $slug) {
    [, , $b] = $fetch($BASE.$slug);
    echo '  thin thread /'.$slug.' robots='.$robotsOf($b).' (expect noindex,follow)'.PHP_EOL;
}
$s2 = (clone $qbase)->whereRaw("CHAR_LENGTH(TRIM(COALESCE(body,''))) >= 120")
    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'questions.id')->whereNull('a.hidden_at')->whereNotNull('a.published_at'))
    ->limit(3)->pluck('slug')->all();
foreach ($s2 as $slug) {
    [, , $b] = $fetch($BASE.$slug);
    echo '  long zero-answer /'.$slug.' robots='.$robotsOf($b).' (expect index)'.PHP_EOL;
}
$sm = (string) @file_get_contents($root.'/public/sitemap-main.xml');
echo '  thin thread present in sitemap: '.(count($s) && str_contains($sm, '/'.$s[0].'<') ? 'YES (wrong)' : 'no (correct)').PHP_EOL;
echo '  long zero-answer in sitemap: '.(count($s2) && str_contains($sm, '/'.$s2[0].'<') ? 'yes (correct)' : 'NO (wrong)').PHP_EOL;

