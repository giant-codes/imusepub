<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$svc = $app->make(App\Services\MediaService::class);
$rows = DB::table('answer_comments')->where('body', 'like', '%<%')->get(['id', 'body', 'sanitized_at']);

echo 'rows with markup: '.$rows->count().PHP_EOL;
$wouldChange = 0;
foreach ($rows as $row) {
    $fresh = $svc->sanitizeHtml($row->body);
    $differs = $fresh !== $row->body;
    if ($differs) { $wouldChange++; }
    echo '  id='.$row->id.' stored='.strlen($row->body).'B fresh='.strlen($fresh).'B differs='.var_export($differs, true).PHP_EOL;
    if ($differs) {
        echo '    stored: '.substr($row->body, 0, 160).PHP_EOL;
        echo '    fresh : '.substr($fresh, 0, 160).PHP_EOL;
    }
}
echo PHP_EOL.'would change: '.$wouldChange.PHP_EOL;
