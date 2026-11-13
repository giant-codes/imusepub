<?php
// Profiles a real HTTP request through the full middleware stack and lists the slowest queries.
$root = dirname(__DIR__);
$path = $argv[1] ?? '/topics';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

use Illuminate\Support\Facades\DB;

$queries = [];
DB::listen(static function ($q) use (&$queries): void {
    $queries[] = [$q->time, preg_replace('/\s+/', ' ', (string) $q->sql)];
});

$request = Illuminate\Http\Request::create($path, 'GET');
$start = microtime(true);
$response = $kernel->handle($request);
$total = microtime(true) - $start;

printf("%s -> %d in %.1fs, %d queries, %.1f MB\n", $path, $response->getStatusCode(), $total, count($queries), strlen($response->getContent()) / 1048576);
usort($queries, static fn ($a, $b) => $b[0] <=> $a[0]);
$sum = 0;
foreach ($queries as [$ms, $sql]) {
    $sum += $ms;
}
printf("total query time: %.1fs\n", $sum / 1000);
echo "\nquery patterns:\n";
$byPattern = [];
foreach ($queries as [$ms, $sql]) {
    $key = substr(preg_replace('/\d+/', 'N', $sql), 0, 120);
    $byPattern[$key] = ($byPattern[$key] ?? 0) + 1;
}
arsort($byPattern);
foreach (array_slice($byPattern, 0, 8, true) as $pattern => $count) {
    printf("  %5d x  %s\n", $count, $pattern);
}
