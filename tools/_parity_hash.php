<?php
declare(strict_types=1);
// Authoritative content parity: hashes the full question/answer/comment key sets so the
// local and production databases can be compared byte-for-byte on identity, not just counts.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$_ENV['APP_CONFIG_CACHE'] = $root.'/bootstrap/cache/config.php';
$_SERVER['APP_CONFIG_CACHE'] = $root.'/bootstrap/cache/config.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

DB::statement('SET SESSION group_concat_max_len = 200000000');

function fingerprint(string $expr, string $from, string $order): void
{
    $row = DB::selectOne(
        'SELECT COUNT(*) n, COALESCE(SUM(CRC32('.$expr.')),0) s, COALESCE(BIT_XOR(CRC32('.$expr.')),0) x FROM '.$from
    );
    printf("n=%-8d sum=%-20s xor=%s\n", $row->n, $row->s, $row->x);
}

echo 'questions_key: ';     fingerprint('id', 'questions', 'id');
echo 'questions_slug: ';    fingerprint("CONCAT(id, ':', COALESCE(slug, '-'))", 'questions', 'id');
echo 'questions_title: ';   fingerprint("CONCAT(id, ':', title)", 'questions', 'id');
echo 'answers_key: ';       fingerprint("CONCAT(question_id, ':', id)", 'answers', 'id');
echo 'answers_body: ';      fingerprint("CONCAT(id, ':', COALESCE(body, ''))", 'answers', 'id');
echo 'comments_key: ';      fingerprint("CONCAT(answer_id, ':', id)", 'answer_comments', 'id');
echo 'users_key: ';         fingerprint('id', 'users', 'id');
echo 'users_username: ';   fingerprint("CONCAT(id, ':', COALESCE(username, ''))", 'users', 'id');
echo 'users_email: ';      fingerprint("CONCAT(id, ':', COALESCE(email, ''))", 'users', 'id');

