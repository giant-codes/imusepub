<?php

declare(strict_types=1);

/** Dump top-level route segments and the real docroot entries that could shadow them. */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$routes = app('router')->getRoutes();
$segs = [];
foreach ($routes as $r) {
    $uri = trim($r->uri(), '/');
    if ($uri === '') {
        continue;
    }
    $s = explode('/', $uri)[0];
    if (str_contains($s, '{')) {
        continue;
    }
    $segs[$s] = ($segs[$s] ?? 0) + 1;
}
ksort($segs);
file_put_contents($root.'/storage/logs/f_segments.txt', implode("\n", array_keys($segs))."\n");

echo '## top-level route segments ('.count($segs).')'.PHP_EOL;
echo implode(' ', array_keys($segs)).PHP_EOL;

$dirs = [];
foreach (scandir($root) as $e) {
    if ($e === '.' || $e === '..' || $e === '.git') {
        continue;
    }
    if (is_dir($root.'/'.$e)) {
        $dirs[] = $e;
    }
}
sort($dirs);
echo PHP_EOL.'## real directories in the document root ('.count($dirs).')'.PHP_EOL;
echo implode(' ', $dirs).PHP_EOL;

$files = [];
foreach (glob($root.'/public/*') ?: [] as $p) {
    if (is_file($p)) {
        $files[] = basename($p);
    }
}
sort($files);
echo PHP_EOL.'## real files in public/ ('.count($files).')'.PHP_EOL;
echo implode(' ', $files).PHP_EOL;

$intersect = array_values(array_intersect(array_keys($segs), $dirs));
echo PHP_EOL.'## route exists for GET on the bare segment?'.PHP_EOL;
$router = app('router');
foreach (array_keys($segs) as $s) {
    $matched = null;
    foreach ($router->getRoutes() as $r) {
        if (in_array('GET', $r->methods(), true) && trim($r->uri(), '/') === $s) {
            $matched = $r->uri();
            break;
        }
    }
    echo ($matched ? 'EXACT_GET ' : 'parent    ').'/'.$s.PHP_EOL;
}

$pubdirs = [];
foreach (glob($root.'/public/*') ?: [] as $p) {
    if (is_dir($p)) {
        $pubdirs[] = basename($p);
    }
}
sort($pubdirs);
echo '## INTERSECTION public-dir x top-level-route: '.(count(array_intersect($pubdirs, array_keys($segs))) ? implode(' ', array_intersect($pubdirs, array_keys($segs))) : '(none)').PHP_EOL;
echo '## INTERSECTION public-file x top-level-route: '.(count(array_intersect($files, array_keys($segs))) ? implode(' ', array_intersect($files, array_keys($segs))) : '(none)').PHP_EOL;
