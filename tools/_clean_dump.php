<?php
// Strip the MariaDB-11 client marker line that XAMPP's mysql client cannot parse.
$src = $argv[1]; $dst = $argv[2];
$in = fopen($src, 'rb'); $out = fopen($dst, 'wb');
$dropped = 0; $lines = 0;
while (($l = fgets($in)) !== false) {
    $lines++;
    if (str_starts_with($l, '/*M!999999')) { $dropped++; continue; }
    fwrite($out, $l);
}
fclose($in); fclose($out);
echo 'lines='.$lines.' dropped='.$dropped.PHP_EOL;
