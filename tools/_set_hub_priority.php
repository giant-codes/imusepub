<?php

declare(strict_types=1);

/** Set questions.hub_priority for one id or an id range.
 *  Usage: php tools/_set_hub_priority.php <question_id> <priority> [end_id] */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$id = (int) ($argv[1] ?? 0);
$priority = (int) ($argv[2] ?? 0);
$end = (int) ($argv[3] ?? $id);
if ($id < 1) {
    fwrite(STDERR, "usage: php tools/_set_hub_priority.php <question_id> <priority> [end_id]\n");
    exit(2);
}
if ($end < $id) {
    $end = $id;
}

$updated = DB::table('questions')->whereBetween('id', [$id, $end])->update(['hub_priority' => $priority]);
echo 'updated ids='.$id.'..'.$end.' rows='.$updated.' hub_priority='.$priority."\n";
