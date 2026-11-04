<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$like = $argv[1] ?? '%';
foreach (DB::table('questions')->where('slug', 'like', $like)->get(['id', 'slug', 'title', 'historical_source_date']) as $r) {
    echo $r->id, ' | ', $r->slug, ' | ', $r->title, ' | ', $r->historical_source_date, PHP_EOL;
}
