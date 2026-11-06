<?php

declare(strict_types=1);

// Throwaway introspection for the activity series work.

$base = __DIR__.'/data/';
foreach (['carding-voice', 'darknet-discussion-voice', 'hacking-voice', 'crypto-voice', 'darknet-voice', 'cardex-voice'] as $name) {
    $v = require $base.$name.'.php';
    echo $name, ' angles=', count($v['angles'] ?? []), ' replyKinds=', count($v['replies'] ?? []), PHP_EOL;
}

$c = require $base.'carding-voice.php';
echo 'carding angle keys: ', implode(', ', array_keys($c['angles'])), PHP_EOL;
echo 'carding reply kinds: ', implode(', ', array_keys($c['replies'])), PHP_EOL;
echo 'gv reply kinds: ', implode(', ', array_keys((require $base.'darknet-discussion-voice.php')['replies'])), PHP_EOL;
