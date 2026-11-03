<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\AdminOperationsController;
use App\Http\Controllers\MessagingController;
use App\Models\AdminAccount;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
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

function cleanup(): void
{
    $uids = DB::table('users')->where('username', 'like', 'zzt_%')->pluck('id')->all() ?: [0];
    $cids = DB::table('conversation_participants')->whereIn('user_id', $uids)->pluck('conversation_id')->all() ?: [0];
    $mids = DB::table('private_messages')->whereIn('conversation_id', $cids)->pluck('id')->all() ?: [0];
    DB::table('message_reports')->whereIn('message_id', $mids)->delete();
    DB::table('notifications')->whereIn('user_id', $uids)->delete();
    DB::table('private_messages')->whereIn('conversation_id', $cids)->delete();
    DB::table('conversation_participants')->whereIn('conversation_id', $cids)->delete();
    DB::table('conversations')->whereIn('id', $cids)->delete();
    DB::table('mail_delivery_logs')->where('template', 'like', 'support%')->delete();
    DB::table('users')->whereIn('id', $uids)->delete();
}

function sendAs($user, int $conv, string $body): void
{
    $request = Request::create('/messages/'.$conv, 'POST', ['body' => $body]);
    $request->setUserResolver(fn () => $user);
    app(MessagingController::class)->send($request, $conv);
}

cleanup();

$u1 = DB::table('users')->insertGetId(['username' => 'zzt_user001', 'email' => 'zzt_user001@example.test', 'password' => Hash::make('password123'), 'email_verified_at' => now(), 'created_at' => now()]);
$u2 = DB::table('users')->insertGetId(['username' => 'zzt_user002', 'email' => 'zzt_user002@example.test', 'password' => Hash::make('password123'), 'email_verified_at' => now(), 'created_at' => now()]);
$u1model = App\Models\User::find($u1);

$conv = DB::table('conversations')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
DB::table('conversation_participants')->insert([
    ['conversation_id' => $conv, 'user_id' => $u1, 'last_read_at' => now(), 'created_at' => now()],
    ['conversation_id' => $conv, 'user_id' => $u2, 'last_read_at' => null, 'created_at' => now()],
]);

$captured = [];
app('events')->listen(MessageSending::class, function (MessageSending $event) use (&$captured) {
    $to = $event->message->getTo();
    $captured[] = [
        'to' => $to ? $to[0]->getAddress() : '',
        'subject' => (string) $event->message->getSubject(),
        'body' => (string) ($event->message->getTextBody() ?? ''),
    ];
});
$mailsTo = function (string $needle) use (&$captured) {
    return array_values(array_filter($captured, fn ($m) => $m['to'] === $needle));
};

echo "== 1. member messages another member ==\n";
sendAs($u1model, $conv, 'Hi, are you available for a quick call?');

$adminEmail = (string) DB::table('admin_accounts')->where('active', 1)->value('email');
$state = DB::table('conversations')->where('id', $conv)->first();

ok(count($mailsTo($adminEmail)) === 1, 'admin received exactly one new-conversation email');
ok(count($mailsTo('zzt_user002@example.test')) === 0, 'the messaged member (user002) received no email');
ok(str_contains($mailsTo($adminEmail)[0]['subject'] ?? '', 'zzt_user001'), 'admin subject names the sender');
ok(str_contains($mailsTo($adminEmail)[0]['body'] ?? '', 'Hi, are you available'), 'admin body contains the message');
ok((int) $state->awaiting_user_id === $u1, 'conversation tracks the member awaiting a reply');
ok($state->admin_notified_at !== null, 'admin notification time recorded');
ok(DB::table('notifications')->where('user_id', $u2)->count() === 0, 'no in-app notification for user002');

echo "== 2. second message before the admin replies (no email spam) ==\n";
sendAs($u1model, $conv, 'Just following up.');
ok(count($mailsTo($adminEmail)) === 1, 'admin still has only one email for the pending burst');

echo "== 3. admin replies (delivered as user002) ==\n";
Auth::guard('admin')->setUser(AdminAccount::find(1));
$adminReq = Request::create('/admin/messages/'.$conv.'/reply', 'POST', ['body' => 'Yes, let us talk this afternoon.']);
$adminReq->setUserResolver(fn () => null);
app(AdminOperationsController::class)->reply($adminReq, $conv, app(App\Services\AdminAudit::class));

$state = DB::table('conversations')->where('id', $conv)->first();
$memberMail = $mailsTo('zzt_user001@example.test');

ok(count($memberMail) === 1, 'member received exactly one reply email');
ok(($memberMail[0]['subject'] ?? '') === 'zzt_user002 replied to your message on Dark Quora', 'member subject matches the required wording');
ok(str_contains($memberMail[0]['body'] ?? '', 'Yes, let us talk this afternoon.'), 'member email contains the reply');
ok(str_contains($memberMail[0]['body'] ?? '', 'The Dark Quora Team'), 'member email keeps the professional sign-off');
ok(str_contains($memberMail[0]['body'] ?? '', 'Read the reply:'), 'member email carries the call-to-action label');
ok(count($mailsTo('zzt_user002@example.test')) === 0, 'user002 still received no email');
ok($state->admin_notified_at === null && $state->admin_replied_at !== null, 'admin flag cleared, reply timestamp set');
ok(DB::table('notifications')->where('user_id', $u1)->count() === 1, 'member got one in-app notification');
ok(DB::table('notifications')->where('user_id', $u1)->value('title') === 'zzt_user002 replied to your message', 'notification attributed to user002');

echo "== 4. member has not read it after one hour -> reminder ==\n";
DB::table('conversations')->where('id', $conv)->update(['admin_replied_at' => now()->subHours(2), 'member_reminded_at' => null]);
DB::table('private_messages')->where('conversation_id', $conv)->where('sender_type', 'admin')->update(['created_at' => now()->subHours(2)]);
DB::table('conversation_participants')->where('conversation_id', $conv)->where('user_id', $u1)->update(['last_read_at' => now()->subHours(3)]);
Artisan::call('messages:remind --minutes=60');

$reminders = array_values(array_filter($mailsTo('zzt_user001@example.test'), fn ($m) => str_starts_with($m['subject'], 'Reminder:')));
ok(count($reminders) === 1, 'exactly one reminder email sent');
ok(($reminders[0]['subject'] ?? '') === 'Reminder: zzt_user002 replied to your message on Dark Quora', 'reminder subject mirrors the reply wording');
ok(str_contains($reminders[0]['body'] ?? '', 'not yet read the reply from zzt_user002'), 'reminder body is worded professionally');
ok(DB::table('conversations')->where('id', $conv)->value('member_reminded_at') !== null, 'reminder time recorded');

Artisan::call('messages:remind --minutes=60');
$reminders2 = array_values(array_filter($mailsTo('zzt_user001@example.test'), fn ($m) => str_starts_with($m['subject'], 'Reminder:')));
ok(count($reminders2) === 1, 'no duplicate reminder on the next sweep');

echo "\n--- ADMIN NOTICE ---\n".($mailsTo($adminEmail)[0]['subject'] ?? '')."\n\n".($mailsTo($adminEmail)[0]['body'] ?? '')."\n";
echo "\n--- MEMBER REPLY EMAIL ---\n".($memberMail[0]['subject'] ?? '')."\n\n".($memberMail[0]['body'] ?? '')."\n";
echo "\n--- REMINDER EMAIL ---\n".($reminders[0]['subject'] ?? '')."\n\n".($reminders[0]['body'] ?? '')."\n";

echo "== 5. member opens the conversation -> reminder suppressed ==\n";
DB::table('conversations')->where('id', $conv)->update(['member_reminded_at' => null, 'admin_replied_at' => now()->subHours(3)]);
DB::table('conversation_participants')->where('conversation_id', $conv)->where('user_id', $u1)->update(['last_read_at' => now()]);
$before = count($captured);
Artisan::call('messages:remind --minutes=60');
ok(count($captured) === $before, 'read conversation receives no reminder');

echo "== 6. member writes again -> admin is emailed anew ==\n";
sendAs($u1model, $conv, 'Great, see you then.');
ok(count($mailsTo($adminEmail)) === 2, 'admin emailed again after their reply');
ok(DB::table('conversations')->where('id', $conv)->whereNotNull('admin_notified_at')->exists(), 'conversation is flagged awaiting the admin again');

echo "== 7. member view shows admin replies as user002 ==\n";
app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
$msgs = DB::table('private_messages')->where('conversation_id', $conv)->whereNull('deleted_at')->orderBy('id')->get();
$page = new Illuminate\Pagination\LengthAwarePaginator($msgs, $msgs->count(), 50, 1);
$page->setPath('/messages/'.$conv);
$html = view('messages.show', [
    'conversation' => $conv,
    'participant' => (object) ['muted' => false],
    'other' => (object) ['id' => $u2, 'username' => 'zzt_user002', 'country_code' => 'UG'],
    'page' => $page,
    'lastSeen' => 'Recently',
    'blocked' => false,
    'muted' => false,
])->render();
ok(! str_contains($html, 'Dark Quora Support'), 'no support label leaks to the member');
ok(substr_count($html, 'Z U') >= 1 || str_contains($html, 'zzt_user002'), 'thread is addressed as user002');

cleanup();

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
