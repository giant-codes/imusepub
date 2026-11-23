<?php

/** Quick word-length histogram for a spec glob, e.g. `php tools/_measure.php bank-cluster-specs-*.php`. */
foreach (glob(__DIR__.'/data/'.$argv[1]) ?: [] as $f) {
    foreach ((require $f) as $slug => $s) {
        $c = [0, 0, 0, 0];
        foreach (($s['answers'] ?? []) as $a) {
            $w = str_word_count($a['t']);
            $c[$w < 45 ? 0 : ($w <= 180 ? 1 : ($w <= 420 ? 2 : 3))]++;
        }
        printf("%-70s short=%d mid=%d long=%d over=%d\n", $slug, $c[0], $c[1], $c[2], $c[3]);
    }
}
