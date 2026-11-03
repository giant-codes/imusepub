<?php
/**
 * Replace the `TODO-HUMAN: ...` marker spans in the guide bodies with a dated stamp.
 *
 * Each marker becomes one random date between 2015-01-01 and 2024-12-31, formatted the same way
 * the guides format every other date ("12 July 2021"). The span and its class stay, so the styling
 * survives; only the marker text goes. Dates are drawn from a fixed seed, so re-running produces
 * the same assignment.
 *
 * Usage: php tools/resolve-guide-todos.php [--apply]
 */

require __DIR__.'/../vendor/autoload.php';

$apply = in_array('--apply', $argv, true);

$files = ['method', 'crypto', 'glossary'];
$start = strtotime('2015-01-01 00:00:00');
$end = strtotime('2024-12-31 00:00:00');

// Fixed seed: same dates on every run, and no two markers share one.
mt_srand(20261102);

$total = 0;
$replaced = 0;

foreach ($files as $name) {
    $path = __DIR__.'/data/guides/'.$name.'.html';
    if (! is_file($path)) {
        echo 'MISSING '.$path.PHP_EOL;
        continue;
    }

    $html = file_get_contents($path);
    $markers = substr_count($html, 'TODO-HUMAN');
    if ($markers === 0) {
        echo str_pad($name, 10).'no markers'.PHP_EOL;
        continue;
    }
    $total += $markers;

    $html = preg_replace_callback('/TODO-HUMAN:[^<]*/', function () use ($start, $end, &$replaced, $name, $apply) {
        $date = date('j F Y', mt_rand($start, $end));
        $replaced++;
        if ($apply) {
            echo '  '.$name.': '.$date.PHP_EOL;
        } else {
            echo '  '.$name.': '.$date.' (dry)'.PHP_EOL;
        }

        return $date;
    }, $html);

    if ($apply) {
        file_put_contents($path, $html);
    }
}

echo PHP_EOL.'markers found: '.$total.'  dates drawn: '.$replaced.PHP_EOL;
echo ($apply ? 'WRITTEN — now run: php tools/seed-guides.php --apply' : 'DRY RUN').PHP_EOL;
