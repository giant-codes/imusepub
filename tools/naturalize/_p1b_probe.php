<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
$src = (string) file_get_contents($root.'/resources/views/quesvi/show.blade.php');
$parts = explode('><', $src);
for ($i = 0; $i <= 22; $i++) {
    if (! isset($parts[$i])) { break; }
    echo '#'.$i.' >>> '.trim($parts[$i]).PHP_EOL.PHP_EOL;
}
