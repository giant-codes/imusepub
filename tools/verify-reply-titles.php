<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$kernel->bootstrap();

$ids = DB::select("SELECT a.id FROM answers a JOIN questions q ON q.id=a.question_id
    WHERE q.audience='public' AND (SELECT COUNT(*) FROM answer_comments c WHERE c.answer_id=a.id AND c.hidden_at IS NULL) >= 3
    ORDER BY RAND() LIMIT 80");

$with = 0;
$without = 0;
$over = 0;
$genericDropped = 0;
$samples = [];

foreach ($ids as $row) {
    $request = Request::create('http://localhost/darkquora/answers/'.$row->id.'/comments', 'GET');
    $request->server->set('SCRIPT_NAME', '/darkquora/index.php');
    $request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');
    $html = (string) $kernel->handle($request)->getContent();

    preg_match('#<title>([^<]*)</title>#', $html, $m);
    $title = html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $bare = preg_replace('/\s*\| Dark Quora$/', '', $title);
    if (mb_strlen($bare) > 60) { $over++; }

    $question = DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')
        ->where('a.id', $row->id)->value('q.title');
    $answer = DB::table('answers')->where('id', $row->id)->value('body');
    $first = trim((string) preg_split('/(?<=[.!?])\s+/u', trim((string) $answer))[0]);
    $longQuestion = mb_strlen((string) $question) > 55;
    $generic = preg_match('/^(that is how it works|filed under|it depends|your mileage may vary|that is the whole thing|that is the point|simple as that|nothing more to it)/i', $first) === 1;

    if (str_contains($bare, ' — ')) { $with++; } else { $without++; }
    if ($generic && ! $longQuestion) { $genericDropped++; }
    if (count($samples) < 6) { $samples[] = sprintf('len=%-3d generic=%-3s %s', mb_strlen($bare), $generic ? 'YES' : 'no', $bare); }
}

echo 'sampled reply pages      : '.count($ids)."\n";
echo 'titles WITH excerpt      : '.$with."\n";
echo 'titles WITHOUT excerpt   : '.$without."\n";
echo 'bare title over 60 chars : '.$over."\n";
echo "candidates whose excerpt was generic + short question (should be dropped): ".$genericDropped."\n\n";
echo implode("\n", $samples)."\n";
