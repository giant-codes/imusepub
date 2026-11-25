<?php

/**
 * Insert every content/plan/*.json block that has not already been inserted on THIS side.
 * Idempotent per block (tracked in realism_state), so it can be re-run and resumed safely.
 *
 *   php artisan tinker bin/plan-insert.php
 */
$files = glob(base_path('content/plan/*.json'));
sort($files);

$inserted = 0;
$blocks = 0;

foreach ($files as $file) {
    $block = basename($file, '.json');
    $key = 'plan_inserted_'.$block;

    if (DB::table('realism_state')->where('state_key', $key)->exists()) {
        continue;
    }

    $items = json_decode((string) file_get_contents($file), true);
    if (! is_array($items) || $items === []) {
        echo 'SKIP empty '.$block.PHP_EOL;

        continue;
    }

    foreach (array_chunk($items, 200) as $chunk) {
        DB::table('scheduled_discussions')->insert(array_map(fn ($it) => [
            'status' => 'scheduled',
            'scheduled_at' => $it['scheduled_at'],
            'payload' => json_encode($it['payload']),
            'created_at' => now(),
            'updated_at' => now(),
        ], $chunk));
    }

    DB::table('realism_state')->updateOrInsert(['state_key' => $key], ['state_value' => count($items), 'updated_at' => now()]);
    $inserted += count($items);
    $blocks++;
    echo 'inserted '.$block.' items='.count($items).PHP_EOL;
}

echo 'blocks='.$blocks.' items='.$inserted.' scheduled_total='.DB::table('scheduled_discussions')->count().PHP_EOL;
