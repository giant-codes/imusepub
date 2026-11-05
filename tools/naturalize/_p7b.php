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

foreach ([119830, 7014, 119190] as $id) {
    $a = DB::table('answers')->find($id);
    $q = $a ? DB::table('questions')->find($a->question_id) : null;
    echo $id.' exists='.($a ? 1 : 0);
    if ($a) {
        echo ' hidden='.var_export($a->hidden_at, true).' pub='.var_export($a->published_at, true).' qid='.$a->question_id;
        echo ' q_audience='.($q->audience ?? '-').' q_hidden='.var_export($q->hidden_at ?? null, true).' q_pub='.var_export($q->published_at ?? null, true);
        $c = (int) DB::table('answer_comments')->where('answer_id', $id)->whereNull('hidden_at')->count();
        echo ' visible_comments='.$c;
        echo ' in_scope='.(app(\App\Services\ContentAccess::class)->canAnswer($a, null) ? 'yes' : 'NO');
    }
    echo PHP_EOL;
}
$b = app(\App\Services\SitemapBuilder::class);
echo 'replyCount='.$b->replyCount().PHP_EOL;
echo 'chunkCount='.$b->replyChunkCount().PHP_EOL;
echo 'has 119830: '.($b->replyPageEligible(119830) ? 'yes' : 'no').PHP_EOL;
echo 'has 7014: '.($b->replyPageEligible(7014) ? 'yes' : 'no').PHP_EOL;
