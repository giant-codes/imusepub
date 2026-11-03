<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$blade = $app->make('blade.compiler');
$finder = $app->make('view')->getFinder();

foreach (['pages.about', 'quesvi.feed', 'components.matrix-background', 'layouts.public', 'quesvi._card'] as $name) {
    $path = $finder->find($name);
    $compiled = $blade->getCompiledPath($path);
    printf(
        "%s\n  finder=%s\n  compiled=%s\n  exists=%s src_mtime=%s compiled_mtime=%s isExpired=%s\n",
        $name,
        $path,
        $compiled,
        var_export(file_exists($compiled), true),
        file_exists($path) ? date('Y-m-d H:i:s', filemtime($path)) : '-',
        file_exists($compiled) ? date('Y-m-d H:i:s', filemtime($compiled)) : '-',
        $blade->isExpired($path) ? 'YES' : 'no'
    );
}
