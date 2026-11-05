<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo '## Schema facts'.PHP_EOL;
foreach (['questions', 'answers', 'answer_comments'] as $t) {
    $cols = array_map(static fn ($c) => $c->Field, DB::select('SHOW COLUMNS FROM '.$t));
    $hidden = array_values(array_filter($cols, static fn ($c) => str_contains($c, 'hidden') || str_contains($c, 'status')));
    echo '- '.$t.': hidden/status columns = '.(($hidden === []) ? 'NONE' : implode(', ', $hidden)).PHP_EOL;
}
echo '- answers has body_orig: '.(Schema::hasColumn('answers', 'body_orig') ? 'yes' : 'no').PHP_EOL;
echo '- indexes on answers.hidden_at: ';
$idx = array_filter(DB::select('SHOW INDEX FROM answers'), static fn ($i) => $i->Column_name === 'hidden_at');
echo (count($idx) ? 'yes ('.count($idx).')' : 'NO').PHP_EOL;
$idxC = array_filter(DB::select('SHOW INDEX FROM answer_comments'), static fn ($i) => $i->Column_name === 'hidden_at');
echo '- indexes on answer_comments.hidden_at: '.(count($idxC) ? 'yes' : 'NO').PHP_EOL;

echo PHP_EOL.'## Current visibility'.PHP_EOL;
echo '- live questions (published, not hidden): '.DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count().PHP_EOL;
echo '- live answers: '.DB::table('answers')->whereNotNull('published_at')->whereNull('hidden_at')->count().PHP_EOL;
echo '- live comments: '.DB::table('answer_comments')->whereNull('hidden_at')->count().PHP_EOL;
echo '- answers already hidden: '.DB::table('answers')->whereNotNull('hidden_at')->count().PHP_EOL;
