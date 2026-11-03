<?php

declare(strict_types=1);

/**
 * Print the shape of each voice pool file, so a new pool can mirror it.
 *
 * Usage: C:/xampp/php/php.exe tools/inspect-voice.php [voice-file ...]
 */

$files = array_slice($argv, 1);
if ($files === []) {
    $files = ['darknet-voice', 'hacking-voice', 'crypto-voice', 'cardex-voice', 'darknet-discussion-voice'];
}

foreach ($files as $file) {
    $path = __DIR__.'/data/'.$file.'.php';
    if (! is_file($path)) {
        echo $file, ": missing\n";
        continue;
    }

    $voice = require $path;
    echo $file, ' top=', implode(',', array_keys($voice)),
        ' angles=', count($voice['angles'] ?? []),
        ' replies=', count($voice['replies'] ?? []),
        ' support=', count($voice['support'] ?? []),
        ' tip=', count($voice['tip'] ?? []),
        ' caveat=', count($voice['caveat'] ?? []), PHP_EOL;
    echo '  angle keys: ', implode(', ', array_keys($voice['angles'] ?? [])), PHP_EOL;
    echo '  reply keys: ', implode(', ', array_keys($voice['replies'] ?? [])), PHP_EOL;

    $variants = 0;
    foreach (($voice['angles'] ?? []) as $lines) {
        $variants += count($lines);
    }
    foreach (['support', 'tip', 'caveat'] as $key) {
        $variants += count($voice[$key] ?? []);
    }
    foreach (($voice['replies'] ?? []) as $lines) {
        $variants += count($lines);
    }
    echo '  total authored lines: ', $variants, PHP_EOL, PHP_EOL;
}
