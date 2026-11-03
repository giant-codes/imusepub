<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Kernel::class)->bootstrap();

$answerId = 12;

$payloads = [
    'M1-1' => 'M1-1 profit < 5% and margin > 20%',
    'M1-2' => 'M1-2 if a<b then return',
    'M1-3' => 'M1-3 <3 this project',
    'M1-4' => 'M1-4 R&D budget',
    'M1-5' => 'M1-5 literal text <script>alert(1)</script> written as prose',
    'M1-6' => 'M1-6 no brackets at all, 50% off & saved',
];

DB::table('answer_comments')->where('answer_id', $answerId)->where('body', 'like', 'M1-%')->delete();
foreach ($payloads as $marker => $body) {
    $id = DB::table('answer_comments')->insertGetId([
        'answer_id' => $answerId, 'user_id' => null, 'parent_id' => null, 'depth' => 0,
        'body' => $body, 'created_at' => now(),
    ]);
    echo "inserted $marker as id=$id\n";
}
echo 'rows now: '.DB::table('answer_comments')->where('answer_id', $answerId)->count()."\n";
echo 'm1 rows: '.DB::table('answer_comments')->where('answer_id', $answerId)->where('body', 'like', 'M1-%')->count()."\n\n";

// The fixtures are the newest rows, so scan every page and concatenate.
$total = DB::table('answer_comments')->where('answer_id', $answerId)->count();
$pages = max(1, (int) ceil($total / 25));
$body = '';
for ($p = 1; $p <= $pages; $p++) {
    $request = Request::create('http://localhost/darkquora/answers/'.$answerId.'/comments?page='.$p, 'GET');
    $request->server->set('SCRIPT_NAME', '/darkquora/index.php');
    $request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');
    $html = (string) $app->make(Kernel::class)->handle($request)->getContent();
    $body .= substr($html, strpos($html, '<body'));
}

foreach ($payloads as $marker => $original) {
    $stored = (string) DB::table('answer_comments')->where('answer_id', $answerId)->where('body', 'like', $marker.'%')->value('body');
    $at = strpos($body, $marker);
    $rendered = $at === false ? '(NOT FOUND IN PAGE)' : substr($body, $at, 200);
    $rendered = preg_replace('/<\/div>.*$/s', '', $rendered);

    echo "--- $marker\n";
    echo 'IN      : '.$original."\n";
    echo 'STORED  : '.$stored."\n";
    echo 'RENDERED: '.$rendered."\n";
    echo 'lossy   : '.(str_contains($rendered, '&amp;') || str_contains($rendered, '&lt;') || str_contains($rendered, '&gt;') ? 'ENTITIES ADDED' : 'no entities')."\n\n";
}
