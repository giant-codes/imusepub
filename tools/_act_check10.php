<?php

declare(strict_types=1);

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

$titles = [
    'Is the $100 HMA Premium Licence Still Worth It in 2016?',
    'The Binance Canada Drop, Does It Still Work in 2016?',
    'The PS5 at $299, Hard to Believe in 2016?',
    'Is SQL Injection Still Worth Learning in 2016 or Is It Dead?',
    'Does Domain Fronting Still Work in 2016 And After?',
    'How Do You Find Cardable Sites in 2026?',
    'Which Non VBV Bins Still Work Best in 2026?',
    'Is Carding Dead in 2026?',
    'Best Antidetect Browser in 2026',
    'Top Cardable Sites for Electronics',
];
foreach ($titles as $t) {
    $key = hash('sha256', 'darkquora-slug|'.Str::slug($t));
    $unit = DB::table('discussion_import_units')->where('source_unit_key', $key)->first();
    $qid = $unit?->question_id;
    $q = $qid ? DB::table('questions')->where('id', $qid)->first() : null;
    printf("%-55s unit=%s qid=%s qtitle=%s\n", Str::limit($t, 54, ''), $unit ? 'yes' : 'no', $qid ?? '-', $q?->title ?? '-');
}
