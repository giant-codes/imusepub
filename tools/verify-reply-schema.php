<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$kernel->bootstrap();

function rq_fetch(Kernel $kernel, string $path): string
{
    $request = Request::create('http://localhost/darkquora/'.$path, 'GET');
    $request->server->set('SCRIPT_NAME', '/darkquora/index.php');
    $request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');

    return (string) $kernel->handle($request)->getContent();
}

function rq_blocks(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

    return array_map(static fn ($j) => json_decode($j, true), $m[1]);
}

$ids = DB::select("SELECT a.id FROM answers a JOIN questions q ON q.id=a.question_id
    WHERE q.audience='public' AND (SELECT COUNT(*) FROM answer_comments c WHERE c.answer_id=a.id AND c.hidden_at IS NULL) >= 3
    ORDER BY a.id DESC LIMIT 12");

$pass = 0;
$fail = [];
foreach ($ids as $row) {
    $html = rq_fetch($kernel, 'answers/'.$row->id.'/comments');
    $blocks = rq_blocks($html);
    $dfp = null;
    $crumbs = null;
    foreach ($blocks as $b) {
        if (($b['@type'] ?? '') === 'DiscussionForumPosting') { $dfp = $b; }
        if (($b['@type'] ?? '') === 'BreadcrumbList') { $crumbs = $b; }
    }

    $errs = [];
    if ($dfp === null) { $errs[] = 'no DiscussionForumPosting'; }
    if ($crumbs === null) { $errs[] = 'no BreadcrumbList'; }
    if ($dfp !== null) {
        foreach (['author', 'datePublished', 'dateModified', 'text', 'isPartOf'] as $req) {
            if (empty($dfp[$req])) { $errs[] = "DFP missing $req"; }
        }
        if (empty($dfp['author']['name'])) { $errs[] = 'DFP author.name empty'; }
        if (! empty($dfp['author']['name']) && str_starts_with((string) $dfp['author']['name'], '@') && empty($dfp['author']['url'])) {
            $errs[] = 'DFP author url missing';
        }
        foreach (($dfp['comment'] ?? []) as $i => $c) {
            if (($c['@type'] ?? '') !== 'Comment') { $errs[] = "comment[$i] bad type"; }
            foreach (['author', 'datePublished', 'text'] as $req) {
                if (empty($c[$req])) { $errs[] = "comment[$i] missing $req"; }
            }
            if (empty($c['author']['name'])) { $errs[] = "comment[$i] author.name empty"; }
        }
    }
    if ($crumbs !== null) {
        $last = end($crumbs['itemListElement']);
        if (($last['name'] ?? '') !== 'Replies') { $errs[] = 'breadcrumb does not end at Replies'; }
        if (count($crumbs['itemListElement']) < 4) { $errs[] = 'breadcrumb too short'; }
    }
    if (mb_strpos($html, 'id="comment-') === false) { $errs[] = 'no rendered comment anchors'; }

    $size = round(mb_strlen($html) / 1024, 1);
    if ($size > 60) { $errs[] = "page {$size} KB over 60 KB"; }

    if ($errs === []) {
        $pass++;
        echo sprintf("PASS answer/%d  comments=%d  page=%.1f KB\n", $row->id, count($dfp['comment'] ?? []), $size);
    } else {
        $fail[] = $row->id;
        echo sprintf("FAIL answer/%d :: %s\n", $row->id, implode('; ', $errs));
    }
}

echo "\npassed={$pass}/".count($ids).' failed='.count($fail)."\n";
