<?php

declare(strict_types=1);

/**
 * De-duplicate discussion_import_files on its own UNIQUE key
 * (source_key, content_sha256), which the last two hub imports violated
 * because the key was added after those rows existed.
 *
 * Keeps the lowest id in each group; repoints discussion_import_records and
 * discussion_import_batch_files at the keeper, dropping a batch_files row only
 * when the repoint would collide with the (batch_id, file_id) primary key.
 * Idempotent. Defaults to dry-run.
 *
 * Usage: php tools/naturalize/phaseD_dedupe_import_files.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$execute = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };

$groups = DB::select(
    'SELECT source_key, content_sha256, COUNT(*) c, GROUP_CONCAT(id ORDER BY id) ids '
    .'FROM discussion_import_files GROUP BY source_key, content_sha256 HAVING c > 1'
);

$say($execute ? 'EXECUTE' : 'DRY');
$say('- duplicate key groups: '.count($groups));
$say('- rows in discussion_import_files: '.DB::table('discussion_import_files')->count());

$rows = 0;
$recRepoint = 0;
$bfRepoint = 0;
$bfDrop = 0;

foreach ($groups as $g) {
    $ids = array_map('intval', explode(',', $g->ids));
    sort($ids);
    $keep = array_shift($ids);
    foreach ($ids as $drop) {
        $rows++;
        $say('  group '.substr($g->source_key, 0, 12).'… keep='.$keep.' drop='.$drop);
        if (! $execute) {
            continue;
        }
        DB::transaction(static function () use ($keep, $drop, &$recRepoint, &$bfRepoint, &$bfDrop): void {
            $recRepoint += DB::table('discussion_import_records')->where('file_id', $drop)->update(['file_id' => $keep]);
            foreach (DB::table('discussion_import_batch_files')->where('file_id', $drop)->get(['batch_id']) as $bf) {
                $exists = DB::table('discussion_import_batch_files')
                    ->where('batch_id', $bf->batch_id)->where('file_id', $keep)->exists();
                if ($exists) {
                    DB::table('discussion_import_batch_files')->where('batch_id', $bf->batch_id)->where('file_id', $drop)->delete();
                    $bfDrop++;
                } else {
                    DB::table('discussion_import_batch_files')->where('batch_id', $bf->batch_id)->where('file_id', $drop)->update(['file_id' => $keep]);
                    $bfRepoint++;
                }
            }
            DB::table('discussion_import_files')->where('id', $drop)->delete();
        });
    }
}

$say('- file rows to delete / deleted: '.$rows);
$say('- records repointed: '.$recRepoint);
$say('- batch_files repointed: '.$bfRepoint.' · batch_files dropped (pk collision): '.$bfDrop);
if ($execute) {
    $left = DB::select('SELECT COUNT(*) c FROM (SELECT source_key, content_sha256 FROM discussion_import_files GROUP BY source_key, content_sha256 HAVING COUNT(*) > 1) d')[0]->c;
    $say('- groups remaining: '.$left);
    $say('- rows now: '.DB::table('discussion_import_files')->count());
}
