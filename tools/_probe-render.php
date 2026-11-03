<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$root = dirname(__DIR__);
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);

foreach (['/about', '/', '/user/pioneer', '/people/imported/1'] as $uri) {
    $request = Request::create($uri, 'GET');
    $response = $kernel->handle($request);
    $body = (string) $response->getContent();
    $code = $response->getStatusCode();
    $hasImported = substr_count(strtolower($body), 'imported');
    echo str_pad($uri, 16), ' => ', $code, '  bytes=', strlen($body), '  "imported" hits=', $hasImported, PHP_EOL;
    if ($uri === '/about') {
        echo '  import-disclosure heading present: ', (str_contains($body, 'About the older threads') ? 'yes' : 'no'), PHP_EOL;
        $offset = 0;
        while (($pos = stripos($body, 'imported', $offset)) !== false) {
            echo '  ...', str_replace(["\n", "\r"], ' ', substr($body, max(0, $pos - 45), 90)), '...', PHP_EOL;
            $offset = $pos + 8;
        }
    }
    if ($uri === '/') {
        preg_match('/>\s*\d{1,2} [A-Z][a-z]+ \d{4}\s*</', $body, $m);
        echo '  sample rendered date: ', ($m[0] ?? '(none)'), PHP_EOL;
    }
    if ($uri === '/user/pioneer') {
        preg_match('/Joined [A-Z][a-z]+ \d{4}/', $body, $m);
        echo '  profile joined line: ', ($m[0] ?? '(none)'), PHP_EOL;
    }
}
