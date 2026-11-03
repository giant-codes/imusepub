<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$blade = $app->make('blade.compiler');
$path = $app->make('view')->getFinder()->find('quesvi.feed');
$blade->compile($path);
echo $blade->getCompiledPath($path), PHP_EOL;
