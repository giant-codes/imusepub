<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$kernel->bootstrap();

$path = $argv[1] ?? '/topics/method';

$queries = [];
DB::listen(function ($q) use (&$queries) {
    $queries[] = ['sql' => $q->sql, 'ms' => $q->time];
});

$request = Request::create('http://localhost/darkquora'.$path, 'GET');
$request->server->set('SCRIPT_NAME', '/darkquora/index.php');
$request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');

$started = microtime(true);
$response = $kernel->handle($request);
$wall = microtime(true) - $started;

$dbMs = array_sum(array_column($queries, 'ms'));
echo "path            : $path\n";
echo "status          : ".$response->getStatusCode()."\n";
echo 'wall            : '.round($wall, 2)."s\n";
echo 'db queries      : '.count($queries)."\n";
echo 'db total        : '.round($dbMs / 1000, 2)."s\n";
echo 'non-db (php)    : '.round($wall - $dbMs / 1000, 2)."s\n\n";

usort($queries, fn ($a, $b) => $b['ms'] <=> $a['ms']);
echo "slowest 5 queries:\n";
foreach (array_slice($queries, 0, 5) as $q) {
    printf("  %7.1f ms  %s\n\n", $q['ms'], preg_replace('/\s+/', ' ', $q['sql']));
}
