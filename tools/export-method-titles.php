<?php

use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

$topic = DB::table('topics')->where('slug', 'method')->first(['id', 'name', 'slug']);
if (! $topic) {
    fwrite(STDERR, "no `method` topic\n");
    exit(1);
}

$rows = DB::table('questions as q')
    ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
    ->where('qt.topic_id', $topic->id)
    ->whereNull('q.hidden_at')
    ->select('q.id', 'q.title', 'q.published_at', 'q.created_at')
    ->selectSub(
        DB::table('answers as a')->whereColumn('a.question_id', 'q.id')->whereNull('a.hidden_at')->selectRaw('COUNT(*)'),
        'reply_count'
    )
    ->orderBy('q.id')
    ->get();

// ---- CSV ----
$csv = __DIR__.'/../docs/seo-audit/method-titles.csv';
$fh = fopen($csv, 'w');
fputcsv($fh, ['id', 'title', 'reply_count', 'created_at']);
foreach ($rows as $r) {
    fputcsv($fh, [$r->id, $r->title, (int) $r->reply_count, $r->created_at ?? $r->published_at]);
}
fclose($fh);
echo 'csv rows: '.count($rows).' -> docs/seo-audit/method-titles.csv'.PHP_EOL;

// ---- frequency ----
$stop = ['the', 'a', 'an', 'is', 'are', 'was', 'be', 'do', 'does', 'did', 'how', 'what', 'why', 'when', 'which',
    'who', 'you', 'your', 'yours', 'to', 'of', 'in', 'on', 'at', 'by', 'for', 'and', 'or', 'it', 'its', 'my',
    'can', 'should', 'would', 'could', 'if', 'from', 'that', 'this', 'than', 'into', 'not', 'no', 'with',
    'about', 'get', 'got', 'up', 'out', 'down', 'still', 'actually', 'really', 'ever', 'any', 'all', 'most',
    'there', 'here', 'they', 'them', 'their', 'we', 'us', 'our', 'one', 'two', 'use', 'using', 'used'];

$uni = [];
$bi = [];
$unfil = [];
foreach ($rows as $r) {
    $clean = mb_strtolower((string) preg_replace('/[^a-z0-9\s\-\']+/i', ' ', $r->title));
    $words = array_values(array_filter(preg_split('/\s+/', trim($clean)) ?: [], fn ($w) => $w !== ''));
    $unfil[] = $words;
    $kept = [];
    foreach ($words as $w) {
        if (mb_strlen($w) < 3 || in_array($w, $stop, true)) {
            continue;
        }
        $uni[$w] = ($uni[$w] ?? 0) + 1;
        $kept[] = $w;
    }
    for ($i = 0; $i + 1 < count($kept); $i++) {
        $bigram = $kept[$i].' '.$kept[$i + 1];
        $bi[$bigram] = ($bi[$bigram] ?? 0) + 1;
    }
}

arsort($uni);
arsort($bi);
$uniTop = array_slice($uni, 0, 60, true);
$biTop = array_slice($bi, 0, 60, true);

// supporting signal: the other topics these same threads are filed under
$coTopics = DB::table('question_topics as qt')
    ->join('questions as q', 'q.id', '=', 'qt.question_id')
    ->join('question_topics as qt2', 'qt2.question_id', '=', 'q.id')
    ->join('topics as t2', 't2.id', '=', 'qt2.topic_id')
    ->where('qt.topic_id', $topic->id)
    ->where('t2.id', '!=', $topic->id)
    ->whereNull('q.hidden_at')
    ->groupBy('t2.id', 't2.name')
    ->orderByRaw('COUNT(DISTINCT q.id) DESC')
    ->limit(60)
    ->selectRaw('t2.name, COUNT(DISTINCT q.id) AS threads')
    ->pluck('threads', 't2.name')->all();

// write raw material for the cluster doc
$out = __DIR__.'/../docs/seo-audit/_method-terms.txt';
$fh = fopen($out, 'w');
fwrite($fh, "TOP UNIGRAMS (top 300)\n");
$i = 0;
foreach ($uni as $t => $c) { if (++$i > 300) { break; } fwrite($fh, sprintf("%5d  %s\n", $c, $t)); }
fwrite($fh, "\nTOP BIGRAMS (top 60)\n");
foreach ($biTop as $t => $c) { fwrite($fh, sprintf("%5d  %s\n", $c, $t)); }
fwrite($fh, "\nCO-ASSIGNED TOPICS (threads also filed here)\n");
foreach ($coTopics as $name => $count) { fwrite($fh, sprintf("%5d  %s\n", $count, $name)); }
fclose($fh);

echo 'titles: '.count($rows)."\n";
echo "top 25 unigrams:\n";
$i = 0;
foreach ($uniTop as $t => $c) { if (++$i > 25) { break; } printf("  %4d  %s\n", $c, $t); }
echo "top 25 bigrams:\n";
$i = 0;
foreach ($biTop as $t => $c) { if (++$i > 25) { break; } printf("  %4d  %s\n", $c, $t); }
echo "top 20 co-topics:\n";
$i = 0;
foreach ($coTopics as $name => $count) { if (++$i > 20) { break; } printf("  %4d  %s\n", $count, $name); }
