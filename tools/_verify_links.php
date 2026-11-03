<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\MessagingController;
use App\Http\Controllers\QaInteractionController;
use App\Http\Controllers\QuesviController;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
$media = app(MediaService::class);
$link = fn (string $text) => $media->sanitizeHtml($text);

echo "== the reported case: cardexmarket.shop, every format ==\n";
foreach ([
    'https://cardexmarket.shop/' => '<a href="https://cardexmarket.shop/"',
    'https://cardexmarket.shop/listing/9?ref=1' => '<a href="https://cardexmarket.shop/listing/9?ref=1"',
    'http://cardexmarket.shop' => '<a href="http://cardexmarket.shop"',
    'www.cardexmarket.shop' => '<a href="https://www.cardexmarket.shop"',
    'cardexmarket.shop' => '<a href="https://cardexmarket.shop"',
    'shop.cardexmarket.shop/x' => '<a href="https://shop.cardexmarket.shop/x"',
] as $input => $expected) {
    ok(str_contains($link('See '.$input.' now'), $expected), 'linkified: '.$input);
}
ok(str_contains($link('See <a href="https://cardexmarket.shop/">shop</a> now'), 'href="https://cardexmarket.shop/"'), 'existing cardexmarket anchor keeps its href (was stripped to a bare <a>)');

echo "== other formats ==\n";
ok(str_contains($link('Visit https://t.me/someone'), '<a href="https://t.me/someone"'), 'https with no TLD dot');
ok(str_contains($link('Read example.org/path'), '<a href="https://example.org/path"'), 'bare domain with path');
ok(str_contains($link('A [label](https://example.com/x) here'), 'rel="noopener noreferrer">label</a>'), 'markdown link keeps its label');
ok(str_contains($link('mail bob.smith+1@sub.example.co.uk now'), '<a href="mailto:bob.smith+1@sub.example.co.uk"'), 'email becomes a mailto link');
ok(str_contains($link('try minecraft.gg today'), '<a href="https://minecraft.gg"'), 'short TLD still links');

echo "== punctuation and prose are not swallowed ==\n";
$out = $link('Go to cardexmarket.shop, then shop.com.');
ok(str_contains($out, '>cardexmarket.shop</a>,'), 'comma stays outside the link');
ok(str_contains($out, '>shop.com</a>.'), 'full stop stays outside the link');
ok(str_contains($link('See (cardexmarket.shop) here'), '>cardexmarket.shop</a>)'), 'closing bracket stays outside the link');
ok(! str_contains($link('costs 9000.00 today'), '<a'), 'a decimal price is not a link');
ok(! str_contains($link('this, that and e.g. more'), '<a'), 'e.g. is not a link');

echo "== no double linking ==\n";
ok(substr_count($link('Already <a href="https://example.com/x">example.com/x</a> linked'), '<a ') === 1, 'text inside an existing anchor is left alone');
$out = $link('<code>npm install cardexmarket.shop</code> outside cardexmarket.shop');
ok(substr_count($out, '<a ') === 1 && str_contains($out, '<code>npm install cardexmarket.shop</code>'), 'code blocks skipped, surrounding prose linked');
ok(substr_count($link('<pre>see http://x.com</pre>'), '<a ') === 0, 'pre blocks skipped');

echo "== legacy stored shape (anchor with no href) is repaired ==\n";
$legacy = $link('See <a>cardexmarket.shop</a> and <a>https://cardexmarket.shop/x</a> and <a href="javascript:void(0)">t.me/x</a>');
ok(substr_count($legacy, '<a ') === 3, 'all three dead anchors became real links');
ok(str_contains($legacy, 'href="https://cardexmarket.shop"') && str_contains($legacy, 'href="https://cardexmarket.shop/x"'), 'hrefs are restored from the anchor text');
ok(str_contains($legacy, 'href="https://t.me/x"'), 'a javascript: anchor is unwrapped and re-linked');
ok(! str_contains($legacy, '<a>'), 'no bare <a> without href is left behind');

echo "== sanitising still holds ==\n";
$out = $link('Bad <a href="javascript:alert(1)">js</a> and <script>evil()</script><b>bold</b>');
ok(str_contains($out, '<b>bold</b>') && ! str_contains($out, '<script>'), 'script stripped, allowed tags kept');
ok(str_contains($out, 'Bad js and') && ! str_contains($out, 'javascript:'), 'javascript: href dropped, its text kept as prose');

echo "== end to end renders ==\n";
$cleanup = function (): void {
    $uids = DB::table('users')->where('username', 'like', 'zzt_links%')->pluck('id')->all() ?: [0];
    $qids = DB::table('questions')->whereIn('user_id', $uids)->pluck('id')->all() ?: [0];
    $aids = DB::table('answers')->whereIn('question_id', $qids)->pluck('id')->all() ?: [0];
    DB::table('answer_comments')->whereIn('answer_id', $aids)->delete();
    DB::table('answers')->whereIn('question_id', $qids)->delete();
    DB::table('private_messages')->where('body', 'like', '%zztlinks%')->delete();
    DB::table('conversation_participants')->whereIn('user_id', $uids)->delete();
    DB::table('questions')->whereIn('id', $qids)->delete();
    DB::table('users')->whereIn('id', $uids)->delete();
};
$cleanup();

$uid = DB::table('users')->insertGetId(['username' => 'zzt_links_a', 'email' => 'zzt_links_a@example.test', 'password' => Hash::make('x'), 'email_verified_at' => now(), 'created_at' => now()]);
$qid = DB::table('questions')->insertGetId(['user_id' => $uid, 'title' => 'zzt links question', 'body' => 'Extra context with a link: https://cardexmarket.shop/ grab it.', 'audience' => 'public', 'published_at' => now(), 'created_at' => now()]);
$aid = DB::table('answers')->insertGetId(['question_id' => $qid, 'user_id' => $uid, 'body' => 'Answer body pointing at www.cardexmarket.shop and bob@example.com.', 'published_at' => now(), 'created_at' => now()]);
DB::table('answer_comments')->insert(['answer_id' => $aid, 'user_id' => $uid, 'body' => 'Reply with a link: cardexmarket.shop/faq thanks.', 'created_at' => now()]);

$request = Request::create('/q/'.$qid, 'GET');
app()->instance('request', $request);
$thread = app(QuesviController::class)->show($request, $qid, false)->getContent();

ok(str_contains($thread, 'href="https://cardexmarket.shop/"'), 'question body link is clickable on the thread page');
ok(str_contains($thread, 'href="https://www.cardexmarket.shop"'), 'answer link is clickable');
ok(str_contains($thread, 'href="mailto:bob@example.com"'), 'answer email is a mailto link');
ok(! str_contains($thread, 'cardexmarket.shop/faq'), 'replies are loaded on demand, not in the thread HTML');
ok(str_contains($thread, 'rel="noopener noreferrer"'), 'auto links carry rel');
ok(substr_count($thread, 'target="_blank"') >= 3, 'auto links open in a new tab');

$commentsRequest = Request::create('/answers/'.$aid.'/comments', 'GET');
app()->instance('request', $commentsRequest);
$comments = app(QaInteractionController::class)->comments($commentsRequest, $aid)->getContent();
ok(str_contains($comments, 'href="https://cardexmarket.shop/faq"'), 'reply link is clickable in the comments fragment');
ok(str_contains($comments, 'rel="noopener noreferrer"'), 'reply link carries rel');

$pid = DB::table('users')->insertGetId(['username' => 'zzt_links_b', 'email' => 'zzt_links_b@example.test', 'password' => Hash::make('x'), 'email_verified_at' => now(), 'created_at' => now()]);
$conv = DB::table('conversations')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
DB::table('conversation_participants')->insert([
    ['conversation_id' => $conv, 'user_id' => $uid, 'last_read_at' => now(), 'created_at' => now()],
    ['conversation_id' => $conv, 'user_id' => $pid, 'last_read_at' => null, 'created_at' => now()],
]);
DB::table('private_messages')->insert(['conversation_id' => $conv, 'sender_type' => 'user', 'sender_user_id' => $uid, 'body' => 'check zztlinks cardexmarket.shop/store', 'created_at' => now()]);

$viewer = App\Models\User::find($uid);
ok($viewer !== null, 'test member exists for the message render');
// Binding a request fires Laravel's rebinding handler, which replaces any resolver we set
// with one backed by Auth, so sign the member in on the web guard.
Auth::login($viewer);
$msgRequest = Request::create('/messages/'.$conv, 'GET');
app()->instance('request', $msgRequest);
$chat = app(MessagingController::class)->show($msgRequest, $conv)->getContent();
ok(str_contains($chat, 'href="https://cardexmarket.shop/store"'), 'private message bubble linkifies');
ok(str_contains($chat, 'rel="noopener noreferrer"'), 'message link carries rel');

$cleanup();
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);

