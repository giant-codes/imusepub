<?php
declare(strict_types=1);
/** PART C — prove every production primary key exists locally. */
$root = dirname(__DIR__, 2);
$prodDir = $root.'/storage/backups/pk_extract/subset';
$localDir = $root.'/storage/backups/pk_local';
$tables = [];
foreach (glob($prodDir.'/*.txt') as $f) { $tables[] = basename($f, '.txt'); }
sort($tables);
$fail = 0;
$totalProdKeys = 0;
foreach ($tables as $t) {
    $lp = $localDir.'/'.$t.'.txt';
    if (! is_file($lp)) { echo sprintf("  %-38s LOCAL FILE MISSING\n", $t); $fail++; continue; }
    $set = [];
    foreach (file($lp, FILE_IGNORE_NEW_LINES) as $k) { $set[$k] = true; }
    $prod = 0; $missing = 0; $examples = [];
    foreach (file($prodDir.'/'.$t.'.txt', FILE_IGNORE_NEW_LINES) as $k) {
        $prod++;
        if (! isset($set[$k])) { $missing++; if (count($examples) < 3) { $examples[] = $k; } }
    }
    $totalProdKeys += $prod;
    $tag = $missing === 0 ? 'OK  ' : 'FAIL';
    echo sprintf("  %-38s prod_keys=%-9d local_keys=%-9d missing=%-6d %s%s\n", $t, $prod, count($set), $missing, $tag, $missing ? ' e.g. '.implode(',', $examples) : '');
    if ($missing > 0) { $fail++; }
}
echo PHP_EOL.'tables checked: '.count($tables).' · prod keys checked: '.number_format($totalProdKeys).' · tables with missing rows: '.$fail.PHP_EOL;
echo $fail === 0 ? 'RESULT: every production row exists locally' : 'RESULT: GAPS REMAIN';
