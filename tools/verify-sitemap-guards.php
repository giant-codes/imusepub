<?php

use App\Services\SitemapBuilder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$kernel->bootstrap();

$builder = $app->make(SitemapBuilder::class);

function sg_fetch(Kernel $kernel, string $path): string
{
    $request = Request::create('http://localhost/darkquora/'.$path, 'GET');
    $request->server->set('SCRIPT_NAME', '/darkquora/index.php');
    $request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');

    return (string) $kernel->handle($request)->getContent();
}

// ---- fixture 1: throwaway answer with 2 replies in a scratch topic ----
$topicSlug = 'reply-page-fixtures';
$qSlug = 'reply-page-fixtures-question';

$oldQ = DB::table('questions')->where('slug', $qSlug)->pluck('id')->all();
$oldA = $oldQ === [] ? [] : DB::table('answers')->whereIn('question_id', $oldQ)->pluck('id')->all();
if ($oldA !== []) { DB::table('answer_comments')->whereIn('answer_id', $oldA)->delete(); }
if ($oldQ !== []) { DB::table('answers')->whereIn('question_id', $oldQ)->delete(); DB::table('question_topics')->whereIn('question_id', $oldQ)->delete(); DB::table('questions')->whereIn('id', $oldQ)->delete(); }

DB::table('topics')->updateOrInsert(['slug' => $topicSlug], ['name' => 'ZZ Scratch Thin']);
$topicId = (int) DB::table('topics')->where('slug', $topicSlug)->value('id');
$userId = DB::table('users')->orderBy('id')->value('id');

$qId = DB::table('questions')->insertGetId([
    'title' => 'ZZ Scratch Thin Question', 'body' => 'Throwaway question for the reply-page guards.',
    'slug' => $qSlug, 'user_id' => $userId, 'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
]);
DB::table('question_topics')->insert(['question_id' => $qId, 'topic_id' => $topicId]);

$thinId = DB::table('answers')->insertGetId(['question_id' => $qId, 'user_id' => $userId, 'body' => 'A throwaway answer carrying exactly two replies.', 'published_at' => now(), 'created_at' => now()]);
$fatId = DB::table('answers')->insertGetId(['question_id' => $qId, 'user_id' => $userId, 'body' => 'A second answer carrying thirty-three replies.', 'published_at' => now(), 'created_at' => now()]);

foreach (['thin', 'fat'] as $which) {
    $n = $which === 'thin' ? 2 : 33;
    for ($i = 1; $i <= $n; $i++) {
        DB::table('answer_comments')->insert(['answer_id' => $which === 'thin' ? $thinId : $fatId, 'user_id' => $userId, 'body' => 'Reply number '.$i.' on the '.$which.' fixture.', 'created_at' => now()]);
    }
}

$threadUrl = app_url($qSlug);
$thinCanonical = '';
$html = sg_fetch($kernel, 'answers/'.$thinId.'/comments');
preg_match('/rel="canonical" href="([^"]+)"/', $html, $m);
$thinCanonical = $m[1] ?? '';
$fatHtml = sg_fetch($kernel, 'answers/'.$fatId.'/comments');
preg_match('/rel="canonical" href="([^"]+)"/', $fatHtml, $m2);
$fatCanonical = $m2[1] ?? '';

echo "FIXTURE 1 — 2 replies, scratch topic\n";
echo '  reply page status      : '.(str_contains($html, '<h1') ? '200 rendered' : 'FAILED')."\n";
echo '  canonical              : '.$thinCanonical."\n";
echo '  points at thread       : '.($thinCanonical === $threadUrl ? 'YES' : 'NO')."\n";
echo '  sitemap eligible (<32) : '.($builder->replyPageEligible($thinId) ? 'yes' : 'no')."\n";
echo '  robots                 : '.(preg_match('/<meta name="robots" content="([^"]*)"/', $html, $r) ? $r[1] : '?')."\n\n";

echo "FIXTURE 1b — 33 replies, same scratch topic\n";
echo '  canonical              : '.$fatCanonical."\n";
echo '  self canonical         : '.($fatCanonical === app_url('answers/'.$fatId.'/comments') ? 'YES' : 'NO')."\n";
echo '  sitemap eligible (>=32): '.($builder->replyPageEligible($fatId) ? 'yes' : 'no')."\n\n";

// ---- fixture 2: hidden topic drops out of the sitemap ----
echo "FIXTURE 2 — hidden topic\n";
$topicUrl = app_url('topics/'.$topicSlug);
$before = str_contains($builder->main(), $topicUrl);
echo '  in sitemap-main before : '.($before ? 'YES' : 'no')."\n";
DB::table('topic_admin_metadata')->updateOrInsert(['topic_id' => $topicId], ['hidden' => 1, 'updated_at' => now()]);
$after = str_contains($builder->main(), $topicUrl);
echo '  in sitemap-main hidden : '.($after ? 'yes' : 'NO')."\n";
DB::table('topic_admin_metadata')->updateOrInsert(['topic_id' => $topicId], ['hidden' => 0, 'updated_at' => now()]);
$restored = str_contains($builder->main(), $topicUrl);
echo '  in sitemap-main after  : '.($restored ? 'YES' : 'no')."\n";
echo '  main() loc count       : '.substr_count($builder->main(), '<loc>')."\n";
