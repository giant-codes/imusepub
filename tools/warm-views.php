<?php
/**
 * Compile every Blade file up front, resolving names exactly as a request does.
 *
 * Why: Laravel writes a compiled view with rename(), and on Windows that rename fails with
 * "Access is denied" if the target is momentarily held. Two requests compiling the same view
 * at the same time therefore race, and the loser 500s. Compiling everything here means no
 * request has to compile anything.
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$blade = $app->make('blade.compiler');
$finder = $app->make('view')->getFinder();
$views = realpath(__DIR__.'/../resources/views');

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS));
$compiled = 0;
$skipped = [];
$failed = [];
$debug = 0;

foreach ($files as $file) {
    if (! str_ends_with($file->getFilename(), '.blade.php')) { continue; }

    $relative = substr($file->getPathname(), strlen($views) + 1);
    $name = preg_replace('/\.blade\.php$/', '', str_replace(['\\', '/'], '.', $relative));

    try {
        $path = $finder->find($name);
    } catch (Throwable $e) {
        $skipped[] = $name;
        continue;
    }

    $target = $blade->getCompiledPath($path);
    $before = file_exists($target);
    try {
        $blade->compile($path);
        if ($debug < 3) {
            echo "DEBUG {$name}\n  path={$path}\n  target={$target}\n  before=".var_export($before, true).' after='.var_export(file_exists($target), true).PHP_EOL;
            $debug++;
        }
        $compiled++;
    } catch (Throwable $e) {
        $failed[] = $name.' :: '.$e->getMessage();
    }
}

echo 'compiled '.$compiled.' templates, skipped '.count($skipped).PHP_EOL;

$recheck = [];
foreach (['pages.about', 'layouts.public', 'quesvi._card', 'quesvi.feed'] as $name) {
    $p = $blade->getCompiledPath($finder->find($name));
    $recheck[] = $name.'='.(file_exists($p) ? 'present' : 'MISSING');
}
echo 'recheck: '.implode(' ', $recheck).PHP_EOL;

if ($failed !== []) {
    echo 'failed '.count($failed).':'.PHP_EOL;
    foreach ($failed as $m) { echo '  '.$m.PHP_EOL; }
    exit(1);
}
