<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\AdminOperationsController;
use App\Models\AdminAccount;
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

$uids = DB::table('users')->where('username', 'like', 'zzt_%')->pluck('id')->all() ?: [0];
$cids = DB::table('conversation_participants')->whereIn('user_id', $uids)->pluck('conversation_id')->all() ?: [0];
DB::table('notifications')->whereIn('user_id', $uids)->delete();
DB::table('private_messages')->whereIn('conversation_id', $cids)->delete();
DB::table('conversation_participants')->whereIn('conversation_id', $cids)->delete();
DB::table('conversations')->whereIn('id', $cids)->delete();
DB::table('users')->whereIn('id', $uids)->delete();

$u1 = DB::table('users')->insertGetId(['username' => 'zzt_sender01', 'email' => 'zzt_sender01@example.test', 'password' => Hash::make('x'), 'email_verified_at' => now(), 'created_at' => now()]);
$u2 = DB::table('users')->insertGetId(['username' => 'zzt_target02', 'email' => 'zzt_target02@example.test', 'password' => Hash::make('x'), 'email_verified_at' => now(), 'created_at' => now()]);
$conv = DB::table('conversations')->insertGetId(['created_at' => now(), 'updated_at' => now(), 'awaiting_user_id' => $u1, 'admin_notified_at' => now()]);
DB::table('conversation_participants')->insert([
    ['conversation_id' => $conv, 'user_id' => $u1, 'last_read_at' => now(), 'created_at' => now()],
    ['conversation_id' => $conv, 'user_id' => $u2, 'last_read_at' => null, 'created_at' => now()],
]);
DB::table('private_messages')->insert(['conversation_id' => $conv, 'sender_type' => 'user', 'sender_user_id' => $u1, 'body' => 'Hello from the sender.', 'created_at' => now()]);
DB::table('private_messages')->insert(['conversation_id' => $conv, 'sender_type' => 'admin', 'sender_admin_id' => 1, 'body' => 'Reply as the target.', 'created_at' => now()]);

Auth::guard('admin')->setUser(AdminAccount::find(1));
app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
app()->instance('request', Request::create('/admin/messages'));

$controller = app(AdminOperationsController::class);

$row = DB::table('conversations as c')
    ->select('c.id')
    ->selectRaw("COALESCE((SELECT u.username FROM users u WHERE u.id = c.awaiting_user_id),(SELECT u.username FROM private_messages m INNER JOIN users u ON u.id = m.sender_user_id WHERE m.conversation_id = c.id AND m.deleted_at IS NULL AND m.sender_type = 'user' ORDER BY m.id DESC LIMIT 1),'Member') as sender_name")
    ->where('c.id', $conv)->first();
ok($row->sender_name === 'zzt_sender01', 'inbox query resolves the sender username');

$listHtml = $controller->messages(Request::create('/admin/messages'))->render();
ok(str_contains($listHtml, 'zzt_sender01'), 'admin inbox shows the sender name');
ok(! str_contains($listHtml, '↔'), 'admin inbox no longer renders the ↔ exchange pair');
ok(! str_contains($listHtml, 'zzt_target02'), 'the target name is gone from the inbox row');

$showHtml = $controller->showConversation($conv)->render();
ok(str_contains($showHtml, '<h1>zzt_sender01</h1>'), 'admin thread header shows only the sender name');
ok(! str_contains($showHtml, '↔'), 'admin thread header no longer renders the exchange');
ok(str_contains($showHtml, 'Hello from the sender.'), 'thread still lists the messages');
ok(! str_contains($showHtml, 'Dark Quora Support'), 'admin thread no longer prints "Dark Quora Support"');
ok(! str_contains($showHtml, 'dq-support-label'), 'per-message support label div removed from the admin thread');
ok(str_contains($showHtml, 'Reply as zzt_target02'), 'composer states which member the reply goes out as');
ok(str_contains($showHtml, 'Delivered to zzt_sender01.'), 'composer names the actual sender as the recipient (no loop clobber)');
ok(! str_contains($showHtml, 'Delivered to zzt_target02.'), 'composer does not reuse the acting name for the recipient');

// Fallback: a conversation with no awaiting flag still resolves a sender.
DB::table('conversations')->where('id', $conv)->update(['awaiting_user_id' => null]);
$fallback = $controller->showConversation($conv)->render();
ok(str_contains($fallback, '<h1>zzt_sender01</h1>'), 'sender still resolves from the last inbound message');

DB::table('notifications')->whereIn('user_id', [$u1, $u2])->delete();
DB::table('private_messages')->where('conversation_id', $conv)->delete();
DB::table('conversation_participants')->where('conversation_id', $conv)->delete();
DB::table('conversations')->where('id', $conv)->delete();
DB::table('users')->whereIn('id', [$u1, $u2])->delete();

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
