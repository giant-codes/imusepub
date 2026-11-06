<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$controller = $app->make(App\Http\Controllers\QuesviController::class);
foreach ([100, 8168] as $id) {
    $req = Request::create('/q/'.$id, 'GET');
    $app->instance('request', $req);
    try {
        $resp = $controller->show($req, $id);
        echo $id, ' => ', $resp->getStatusCode(), PHP_EOL;
    } catch (Throwable $e) {
        echo $id, ' => EXC ', get_class($e), ' :: ', $e->getMessage(), PHP_EOL;
    }
}
