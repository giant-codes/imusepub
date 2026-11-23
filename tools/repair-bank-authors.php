<?php

declare(strict_types=1);

/**
 * Ensures every author handle used by the bank-cluster unit files has an
 * imported_discussion_authors row whose display_name is actually the handle.
 *
 * Older imports left a handful of shared rows with the key of one handle and the display
 * name of another (most visibly "anon"), so the importer reused the row and the thread showed
 * the wrong author and linked to the wrong account. This repairs the display name in place and
 * creates any missing row. Idempotent.
 *
 * Usage: C:/xampp/php/php.exe tools/repair-bank-authors.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$scope = hash('sha256', 'darknet-discussions');
$handles = [];
foreach (glob($root.'/docs/darknet-discussions/unit-bank-*.txt') ?: [] as $file) {
    if (preg_match_all('/@([a-zA-Z0-9_.]+)/', (string) file_get_contents($file), $m)) {
        foreach ($m[1] as $handle) {
            $handles[$handle] = true;
        }
    }
}
$handles = array_keys($handles);

$renamed = 0;
$created = 0;
foreach ($handles as $handle) {
    $key = hash('sha256', $handle);
    $row = DB::table('imported_discussion_authors')->where('source_scope_hash', $scope)->where('source_author_key', $key)->first(['id', 'display_name']);
    if ($row === null) {
        DB::table('imported_discussion_authors')->insert(['source_scope_hash' => $scope, 'source_author_key' => $key, 'display_name' => $handle, 'created_at' => now()]);
        $created++;
    } elseif ($row->display_name !== $handle) {
        DB::table('imported_discussion_authors')->where('id', $row->id)->update(['display_name' => $handle]);
        $renamed++;
    }
}

printf("handles=%d repaired=%d created=%d\n", count($handles), $renamed, $created);
$missing = 0;
foreach ($handles as $handle) {
    if (! DB::table('users')->where('username', $handle)->exists()) {
        $missing++;
    }
}
printf("handles with no matching user account: %d\n", $missing);
