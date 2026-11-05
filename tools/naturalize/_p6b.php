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

$get = static function (string $path): string {
    $ctx = stream_context_create(['http' => ['timeout' => 60, 'ignore_errors' => true, 'header' => "User-Agent: Googlebot/2.1\r\n"]]);
    return (string) @file_get_contents('http://localhost/darkquora/'.$path, false, $ctx);
};

echo "== historical_source_date across page types ==\n";
$pages = ['', 'topics', 'topics/method', 'about', 'editorial-policy', 'people'];
foreach ($pages as $p) {
    $h = $get($p);
    echo '  /'.$p.' => hits '.substr_count($h, 'historical_source_date').PHP_EOL;
}
$slug = (string) DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->orderBy('id')->value('slug');
echo '  /'.$slug.' => hits '.substr_count($get($slug), 'historical_source_date').PHP_EOL;
$who = (string) DB::table('users')->whereNull('merged_into_user_id')->orderBy('id')->value('username');
echo '  /user/'.$who.' => hits '.substr_count($get('user/'.$who), 'historical_source_date').PHP_EOL;

echo "\n== Person.url strict ==\n";
$h = $get($slug);
preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $h, $mm);
foreach ($mm[1] as $chunk) {
    $ld = json_decode($chunk, true);
    if (! is_array($ld) || ($ld['@type'] ?? '') !== 'QAPage') { continue; }
    $json = json_encode($ld);
    $persons = substr_count($json, '"@type":"Person"');
    $urls = substr_count($json, '"url"');
    echo '  Person nodes '.$persons.' · url keys total '.$urls.' (>= persons means every Person has url)'.PHP_EOL;
    echo '  dateModified present: '.(isset($ld['mainEntity']['dateModified']) ? 'yes' : 'no').PHP_EOL;
}

echo "\n== authored_by_ai emission ==\n";
$id = (int) DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->orderBy('id')->value('id');
DB::table('questions')->where('id', $id)->update(['authored_by_ai' => 1]);
$h2 = $get((string) DB::table('questions')->where('id', $id)->value('slug'));
echo '  digitalSourceType present when flag true: '.(str_contains($h2, 'TrainedAlgorithmicMediaDigitalSource') ? 'yes' : 'NO').PHP_EOL;
DB::table('questions')->where('id', $id)->update(['authored_by_ai' => 0]);
$h3 = $get((string) DB::table('questions')->where('id', $id)->value('slug'));
echo '  absent when false: '.(str_contains($h3, 'digitalSourceType') ? 'NO' : 'yes').PHP_EOL;

echo "\n== sums ==\n";
$q = DB::selectOne('SELECT q.id FROM questions q WHERE q.hidden_at IS NULL AND q.published_at IS NOT NULL AND (SELECT COUNT(*) FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL) BETWEEN 4 AND 8 ORDER BY q.id LIMIT 1');
$a = (int) DB::table('answers')->where('question_id', $q->id)->whereNull('hidden_at')->count();
$c = (int) DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->where('a.question_id', $q->id)->whereNull('c.hidden_at')->whereNull('a.hidden_at')->count();
$h4 = $get((string) DB::table('questions')->where('id', $q->id)->value('slug'));
preg_match_all('/"QAPage"/', $h4, $x);
preg_match('/"answerCount":(\d+)/', $h4, $ma);
preg_match('/"commentCount":(\d+)/', $h4, $mc);
echo '  db visible answers '.$a.' comments '.$c.' => schema answerCount '.($ma[1] ?? '?').' commentCount '.($mc[1] ?? '?').PHP_EOL;
echo '  sum matches db total visible replies: '.(((int) ($ma[1] ?? 0) + (int) ($mc[1] ?? 0)) === $a + $c ? 'yes' : 'NO').PHP_EOL;
