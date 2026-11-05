<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$access = app(\App\Services\ContentAccess::class);

$t = DB::table('topics')->where('slug', 'chains')->first();
echo 'topic id='.$t->id.PHP_EOL;

$scoped = $access->scopeQuestions(DB::table('questions as q'), null)
    ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')->where('qt.topic_id', $t->id)->count();
echo 'controller-style scoped count: '.$scoped.PHP_EOL;

$raw = (int) DB::selectOne('SELECT COUNT(*) c FROM question_topics qt JOIN questions q2 ON q2.id = qt.question_id WHERE qt.topic_id = ? AND q2.hidden_at IS NULL AND q2.published_at IS NOT NULL AND q2.audience = \'public\'', [$t->id])->c;
echo 'sitemap-style count: '.$raw.PHP_EOL;

echo 'TAG_MIN: '.\App\Services\SitemapBuilder::TAG_MIN.PHP_EOL;
$inSm = str_contains((string) file_get_contents($root.'/public/sitemap-main.xml'), '/topics/chains<');
echo 'in sitemap: '.($inSm ? 'yes' : 'no').PHP_EOL;
