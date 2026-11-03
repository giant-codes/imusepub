<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__);
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (['2003-04-11', '22 April 2015', '5 December 2015', '2016', '', 'garbage'] as $d) {
    echo str_pad($d, 18), ' => ', var_export(historical_date_label($d), true), PHP_EOL;
}
