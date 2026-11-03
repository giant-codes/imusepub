<?php

use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

function survey(string $table, string $label, int $limit): void
{
    $rows = DB::table($table)->whereNotNull('body')->inRandomOrder()->limit($limit)->pluck('body');
    $withTags = 0;
    $tags = [];
    foreach ($rows as $body) {
        preg_match_all('/<\s*([a-zA-Z][a-zA-Z0-9]*)\b[^>]*>/', (string) $body, $m);
        if ($m[1] !== []) {
            $withTags++;
            foreach ($m[1] as $t) {
                $t = strtolower($t);
                $tags[$t] = ($tags[$t] ?? 0) + 1;
            }
        }
    }
    arsort($tags);
    printf("=== %s (n=%d)\n", $label, $rows->count());
    printf("bodies containing any HTML tag: %d (%.1f%%)\n", $withTags, $rows->count() ? $withTags / $rows->count() * 100 : 0);
    if ($tags === []) {
        echo "tags: none\n";
    } else {
        echo "tag frequency:\n";
        foreach ($tags as $t => $c) {
            printf("  %-14s %d\n", $t, $c);
        }
    }
    echo "\n";
}

survey('answer_comments', 'REPLIES', 500);
survey('answers', 'ANSWERS (control)', 100);
