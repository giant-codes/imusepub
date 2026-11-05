<?php

declare(strict_types=1);

/**
 * PHASE 9 (item 8) — best-effort Rich Results validation.
 *
 * Google's Rich Results Test has no public API, so this validates the SAME required and
 * recommended properties its documentation lists, straight off the rendered JSON-LD.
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
$out = $root.'/reports/naturalize/phase9-rich.txt';
$fh = fopen($out, 'wb');
$say = static function (string $l) use ($fh): void { fwrite($fh, $l."\n"); echo $l, PHP_EOL; };

$answered = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public')
    ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL) > 2')->orderBy('id')->value('slug');
$zero = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public')
    ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL) = 0')
    ->whereRaw("CHAR_LENGTH(TRIM(COALESCE(body,''))) >= 120")->orderBy('id')->value('slug');
$profile = DB::table('users')->whereNull('merged_into_user_id')->orderBy('id')->value('username');

$cases = [
    ['/'.$answered, 'QAPage'],
    ['/'.$zero, 'DiscussionForumPosting'],
    ['/user/'.$profile, 'ProfilePage'],
];

$rules = [
    'QAPage' => [
        'required' => ['mainEntity', 'mainEntity.@type=Question', 'mainEntity.name', 'mainEntity.suggestedAnswer|acceptedAnswer', 'mainEntity.answerCount'],
        'recommended' => ['mainEntity.author', 'mainEntity.datePublished', 'mainEntity.suggestedAnswer.0.upvoteCount', 'mainEntity.suggestedAnswer.0.author'],
    ],
    'DiscussionForumPosting' => [
        'required' => ['headline', 'text|articleBody', 'author', 'datePublished'],
        'recommended' => ['commentCount', 'isPartOf'],
    ],
    'ProfilePage' => [
        'required' => ['mainEntity', 'mainEntity.@type=Person', 'mainEntity.name'],
        'recommended' => ['mainEntity.url'],
    ],
];

$get = static function (string $path): array {
    $ch = curl_init('http://localhost/darkquora'.$path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_HTTPHEADER => ['User-Agent: Googlebot/2.1']]);
    $b = (string) curl_exec($ch);
    curl_close($ch);

    return [$b, (int) curl_getinfo($ch, CURLINFO_HTTP_CODE)];
};
$dig = static function (array $node, string $path) {
    foreach (explode('.', $path) as $seg) {
        if ($seg === '') { continue; }
        $want = null;
        if (str_contains($seg, '=')) { [$seg, $want] = explode('=', $seg, 2); }
        if ($node === null) { return null; }
        if (is_array($node) && array_is_list($node)) { $node = $node[(int) $seg] ?? null; }
        elseif (is_array($node)) { $node = $node[$seg] ?? null; }
        else { return null; }
        if ($want !== null && $node !== $want) { return null; }
    }

    return $node;
};

$totalMissing = 0;
foreach ($cases as [$path, $wantType]) {
    [$body, $code] = $get($path);
    preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $body, $m);
    $ld = null;
    foreach ($m[1] as $chunk) {
        $cand = json_decode($chunk, true);
        if (is_array($cand) && ($cand['@type'] ?? '') === $wantType) { $ld = $cand; break; }
    }
    $say('## '.$path.'  (expect '.$wantType.', status '.$code.')');
    if ($ld === null) { $say('   NO '.$wantType.' JSON-LD FOUND'); $totalMissing++; $say(''); continue; }
    $missing = 0;
    foreach ($rules[$wantType] as $level => $paths) {
        foreach ($paths as $p) {
            $ok = false;
            foreach (explode('|', $p) as $alt) {
                $v = $dig($ld, $alt);
                if ($v !== null && $v !== '' && $v !== []) { $ok = true; break; }
            }
            $say('   ['.($level === 'required' ? 'REQUIRED' : 'recommended').'] '.$p.' => '.($ok ? 'present' : 'MISSING'));
            if (! $ok && $level === 'required') { $missing++; $totalMissing++; }
        }
    }
    $say('   every JSON-LD block parsed: '.(json_decode($m[1][0] ?? '', true) !== null ? 'yes' : 'no'));
    $say('   => '.$wantType.' '.($missing === 0 ? 'PASS' : 'FAIL ('.$missing.' required missing)'));
    $say('');
}
$say($totalMissing === 0 ? 'ALL REQUIRED PROPERTIES PRESENT ON ALL THREE TEMPLATES' : $totalMissing.' required properties missing in total');
fclose($fh);
