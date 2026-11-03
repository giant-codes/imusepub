<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$blade = $app->make('blade.compiler');
$finder = $app->make('view')->getFinder();

$name = 'pages.about';
$path = $finder->find($name);
echo 'path        = '.$path.PHP_EOL;
echo 'sha1(path)  = '.sha1($path).PHP_EOL;
echo 'compiledPath= '.$blade->getCompiledPath($path).PHP_EOL;
echo 'cachePath   = '.$blade->getCompiledPath('X').PHP_EOL;
$target = $blade->getCompiledPath($path);
echo 'exists before = '.var_export(file_exists($target), true).PHP_EOL;
$blade->compile($path);
echo 'exists after compile() = '.var_export(file_exists($target), true).PHP_EOL;
echo 'files in dir now: '.count(glob(storage_path('framework/views').'/*.php')).PHP_EOL;
$newest = glob(storage_path('framework/views').'/*.php');
echo 'newest file: '.basename(end($newest)).PHP_EOL;
