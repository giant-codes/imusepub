<?php

/**
 * Re-key import units from filename-based keys to slug-based keys.
 *
 * The generator numbers unit files by spec position, so inserting new spec rows
 * shifts every later filename and therefore every file-derived unit key. Re-keying
 * on the discussion slug makes re-imports idempotent no matter how specs move on disk.
 *
 * Usage: C:/xampp/php/php.exe tools/rekey-import-units.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);

$rows = DB::table('discussion_import_units as u')
    ->join('questions as q', 'q.id', '=', 'u.question_id')
    ->select('u.id', 'u.source_unit_key', 'q.title')
    ->orderBy('u.id')
    ->get();

// Pass 1: park every row on its own temporary 64-char key, so no unique index
// collision can happen while final keys are being assigned.
if (! $dry) {
    foreach ($rows as $row) {
        DB::table('discussion_import_units')->where('id', $row->id)
            ->update(['source_unit_key' => hash('sha256', 'darkquora-tmp|'.$row->id)]);
    }
}

// Pass 2: final keys. The first row for a slug gets the plain slug key (the value the
// importer computes); extra rows with the same slug get a distinct 64-char variant.
$used = [];
$primary = 0;
$aliased = 0;

foreach ($rows as $row) {
    $slug = (string) Str::slug((string) $row->title);
    $key = hash('sha256', 'darkquora-slug|'.$slug);

    if (isset($used[$key])) {
        $key = hash('sha256', 'darkquora-slug-alt|'.$slug.'|'.$row->id);
        $aliased++;
    } else {
        $primary++;
    }

    $used[$key] = true;

    if (! $dry) {
        DB::table('discussion_import_units')->where('id', $row->id)->update(['source_unit_key' => $key]);
    }
}

echo $dry ? "DRY RUN\n" : '';
echo 'units: ', count($rows), ' slug-keyed: ', $primary, ' alias-keyed: ', $aliased, PHP_EOL;
echo 'salt: darkquora-slug|', PHP_EOL;
