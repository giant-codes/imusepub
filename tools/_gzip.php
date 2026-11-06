<?php
// stream-gzip a file (no whole-file buffering)
$src = $argv[1]; $dst = $argv[2];
$in = fopen($src, 'rb');
$out = gzopen($dst, 'wb9');
while (! feof($in)) { gzwrite($out, (string) fread($in, 1048576)); }
fclose($in); gzclose($out);
echo 'in='.filesize($src).' out='.filesize($dst).PHP_EOL;
