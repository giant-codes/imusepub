<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$blade = $app->make('blade.compiler');

$targets = ['0a02dc7ec438077df3a3e77720b0dbe9','0fe0142bdb2f15826df74dbad0b5d23e','284ed828211d93aa4835a7f54908e7a1','3d444e2103fa233d2197fd659707e48f','40d66320691f76a9499edaca7fd163da','5f6d44a70807830e66a92d1de65ea65b','8027ffaaecf621787dc01e2a0f6919dd','87bfff898ade26b430f6f6cc9e83a0e2','9e4608daa8d9319a5e6334b028eb6a69','a721b546d8417017b41d9408f1de0fb2','afd32992743cb2cf6e4d74edbea54a74','bbfcb5c5b07daf572abac5431fab6d4d','e9e7642cdf167f4d685f32fc50b9c15f','f6fad6103e636ccbc5ff79d0e774e322'];

$roots = [base_path('resources/views'), base_path('vendor')];
$expired = [];
$total = 0;
foreach ($roots as $root) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) { continue; }
        $path = $file->getPathname();
        $total++;
        if ($blade->isExpired($path)) {
            $compiled = $blade->getCompiledPath($path);
            $expired[] = $path.'  src_mtime='.date('Y-m-d H:i:s', filemtime($path)).' exists='.var_export(file_exists($compiled), true).' compiled_mtime='.(file_exists($compiled) ? date('Y-m-d H:i:s', filemtime($compiled)) : '-');
        }
    }
}
echo 'scanned '.$total.' blade files, expired='.count($expired).PHP_EOL;
foreach ($expired as $line) { echo '  '.$line.PHP_EOL; }
echo 'sample compiled path: '.$blade->getCompiledPath(base_path('resources/views/components/matrix-background.blade.php')).PHP_EOL;
